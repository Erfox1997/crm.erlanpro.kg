<?php

namespace App\Services\Instagram;

use App\Enums\IntegrationProvider;
use App\Models\CompanyIntegration;
use App\Models\MessengerConversation;
use App\Models\MessengerMessage;
use App\Services\Messenger\ChatDistributionService;
use App\Services\Meta\ConversationReplyWindow;
use App\Services\Meta\MetaAttachmentService;
use App\Services\Meta\MetaMessagingSupport;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class InstagramMessengerService
{
    public function __construct(
        private MetaAttachmentService $metaAttachments,
        private ChatDistributionService $chatDistribution,
    ) {}

    public function graphVersion(): string
    {
        return (string) config('services.meta.graph_version', 'v21.0');
    }

    public function integrationForCompany(int $companyId): ?CompanyIntegration
    {
        return $this->integrationsForCompany($companyId)->first();
    }

    /**
     * @return \Illuminate\Support\Collection<int, CompanyIntegration>
     */
    public function integrationsForCompany(int $companyId)
    {
        return CompanyIntegration::query()
            ->where('company_id', $companyId)
            ->where('provider', IntegrationProvider::Instagram->value)
            ->whereNotNull('api_token')
            ->orderBy('id')
            ->get();
    }

    public function integrationForConversation(?MessengerConversation $conversation, int $companyId): ?CompanyIntegration
    {
        if ($conversation?->company_integration_id) {
            $integration = CompanyIntegration::query()
                ->whereKey($conversation->company_integration_id)
                ->where('company_id', $companyId)
                ->where('provider', IntegrationProvider::Instagram->value)
                ->whereNotNull('api_token')
                ->first();

            if ($integration) {
                return $integration;
            }
        }

        return $this->integrationForCompany($companyId);
    }

    public function oauthRedirectUri(): string
    {
        $configured = config('services.meta.oauth_redirect_uri');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return route('integrations.instagram.callback', absolute: true);
    }

    public function oauthProvider(): string
    {
        $provider = (string) config('services.meta.oauth_provider', 'facebook');

        return $provider === 'instagram' ? 'instagram' : 'facebook';
    }

    public function oauthAuthorizationUrl(string $state): string
    {
        $instagramLogin = $this->oauthProvider() === 'instagram';

        $appId = self::normalizeAppId((string) (
            $instagramLogin
                ? (config('services.instagram.login_app_id') ?: config('services.instagram.app_id'))
                : config('services.instagram.app_id')
        ));

        if ($appId === '') {
            throw new \RuntimeException(__('INSTAGRAM_APP_ID не задан в .env'));
        }

        if (! preg_match('/^\d{10,20}$/', $appId)) {
            throw new \RuntimeException(__('INSTAGRAM_APP_ID должен быть числовым ID приложения из Meta → Настройки → Основное → ID приложения.'));
        }

        $query = http_build_query([
            'client_id' => $appId,
            'redirect_uri' => $this->oauthRedirectUri(),
            'scope' => (string) ($instagramLogin
                ? config('services.meta.oauth_scopes_instagram_login')
                : config('services.meta.oauth_scopes')),
            'response_type' => 'code',
            'state' => $state,
        ]);

        if ($instagramLogin) {
            return 'https://www.instagram.com/oauth/authorize?'.$query;
        }

        // OAuth dialog must be unversioned; /v21.0/dialog/oauth returns PLATFORM_INVALID_APP_ID.
        return 'https://www.facebook.com/dialog/oauth?'.$query;
    }

    public function exchangeCodeForLongLivedUserToken(string $code): string
    {
        if ($this->oauthProvider() === 'instagram') {
            return $this->exchangeInstagramCodeForLongLivedUserToken($code);
        }

        return $this->exchangeFacebookCodeForLongLivedUserToken($code);
    }

    public function exchangeFacebookCodeForLongLivedUserToken(string $code): string
    {
        $shortLivedToken = $this->requestFacebookAccessToken([
            'client_id' => config('services.instagram.app_id'),
            'client_secret' => config('services.instagram.app_secret'),
            'redirect_uri' => $this->oauthRedirectUri(),
            'code' => $code,
        ]);

        return $this->requestFacebookAccessToken([
            'grant_type' => 'fb_exchange_token',
            'client_id' => config('services.instagram.app_id'),
            'client_secret' => config('services.instagram.app_secret'),
            'fb_exchange_token' => $shortLivedToken,
        ]);
    }

    public function exchangeInstagramCodeForLongLivedUserToken(string $code): string
    {
        $code = preg_replace('/#_.*$/', '', $code) ?? $code;

        $response = Http::asForm()
            ->timeout(30)
            ->post('https://api.instagram.com/oauth/access_token', [
                'client_id' => config('services.instagram.login_app_id') ?: config('services.instagram.app_id'),
                'client_secret' => config('services.instagram.login_app_secret') ?: config('services.instagram.app_secret'),
                'grant_type' => 'authorization_code',
                'redirect_uri' => $this->oauthRedirectUri(),
                'code' => $code,
            ]);

        $response->throw();

        $shortLivedToken = (string) ($response->json('access_token') ?? '');
        if ($shortLivedToken === '') {
            throw new \RuntimeException(__('Meta не вернула short-lived access token.'));
        }

        return $this->exchangeForLongLivedToken($shortLivedToken);
    }

    public function exchangeForLongLivedToken(string $shortLivedToken): string
    {
        $response = Http::acceptJson()
            ->timeout(30)
            ->get('https://graph.instagram.com/access_token', [
                'grant_type' => 'ig_exchange_token',
                'client_secret' => config('services.instagram.login_app_secret') ?: config('services.instagram.app_secret'),
                'access_token' => $shortLivedToken,
            ]);

        $response->throw();

        $token = (string) ($response->json('access_token') ?? '');
        if ($token === '') {
            throw new \RuntimeException(__('Meta не вернула long-lived access token.'));
        }

        return $token;
    }

    /**
     * @return array{api_token: string, metadata: array<string, mixed>}
     */
    public function connectAccountFromManualToken(string $accessToken): array
    {
        $accessToken = self::normalizeAccessToken($accessToken);

        if (str_starts_with($accessToken, 'EAA')) {
            try {
                $response = $this->client($accessToken, 'facebook_login')->get(
                    $this->url('me', 'facebook_login'),
                    ['fields' => 'id,name,instagram_business_account{id,username,name}'],
                );
                $response->throw();
                $data = $response->json();
                $igAccount = $data['instagram_business_account'] ?? [];

                if (is_array($igAccount) && ($igAccount['id'] ?? null)) {
                    return [
                        'api_token' => $accessToken,
                        'metadata' => [
                            'instagram_user_id' => (string) $igAccount['id'],
                            'username' => $igAccount['username'] ?? null,
                            'name' => $igAccount['name'] ?? null,
                            'page_id' => (string) ($data['id'] ?? ''),
                            'page_name' => $data['name'] ?? null,
                            'auth_mode' => 'facebook_login',
                            'connected_via' => 'manual',
                        ],
                    ];
                }
            } catch (\Throwable) {
                // Fall through to user-token resolution below.
            }

            try {
                $account = $this->resolveInstagramPageAccount($accessToken);

                return [
                    'api_token' => $account['access_token'],
                    'metadata' => [
                        'instagram_user_id' => $account['instagram_user_id'],
                        'username' => $account['username'],
                        'name' => $account['name'],
                        'page_id' => $account['page_id'],
                        'page_name' => $account['page_name'],
                        'auth_mode' => 'facebook_login',
                        'connected_via' => 'manual',
                    ],
                ];
            } catch (\Throwable) {
                // Fall through to Instagram Login token validation.
            }
        }

        $profile = $this->fetchProfile($accessToken);

        return [
            'api_token' => $accessToken,
            'metadata' => [
                'instagram_user_id' => $profile['id'],
                'username' => $profile['username'],
                'name' => $profile['name'],
                'auth_mode' => 'instagram_login',
                'connected_via' => 'manual',
            ],
        ];
    }

    public function connectAccountFromOAuth(string $userAccessToken): array
    {
        if ($this->oauthProvider() === 'instagram') {
            $account = $this->resolveInstagramLoginAccount($userAccessToken);

            return [
                'api_token' => $account['access_token'],
                'metadata' => [
                    'instagram_user_id' => $account['instagram_user_id'],
                    'username' => $account['username'],
                    'name' => $account['name'],
                    'auth_mode' => 'instagram_login',
                    'connected_via' => 'oauth',
                ],
            ];
        }

        $account = $this->resolveInstagramPageAccount($userAccessToken);

        return [
            'api_token' => $account['access_token'],
            'metadata' => [
                'instagram_user_id' => $account['instagram_user_id'],
                'username' => $account['username'],
                'name' => $account['name'],
                'page_id' => $account['page_id'],
                'page_name' => $account['page_name'],
                'auth_mode' => 'facebook_login',
                'connected_via' => 'oauth',
            ],
        ];
    }

    /**
     * @return array{
     *     access_token: string,
     *     instagram_user_id: string,
     *     username: ?string,
     *     name: ?string
     * }
     */
    public function resolveInstagramLoginAccount(string $accessToken, ?string $userId = null): array
    {
        $profile = $this->fetchInstagramLoginProfile($accessToken);

        return [
            'access_token' => $accessToken,
            'instagram_user_id' => $userId ?: $profile['id'],
            'username' => $profile['username'],
            'name' => $profile['name'],
        ];
    }

    /**
     * @return array{id: string, username: ?string, name: ?string}
     */
    public function fetchInstagramLoginProfile(string $accessToken): array
    {
        $response = $this->client($accessToken, 'instagram_login')->get(
            $this->url('me', 'instagram_login'),
            ['fields' => 'user_id,username,name'],
        );

        $response->throw();

        $data = $response->json();

        return [
            'id' => (string) ($data['user_id'] ?? $data['id'] ?? ''),
            'username' => $data['username'] ?? null,
            'name' => $data['name'] ?? null,
        ];
    }

    /**
     * @return array{
     *     page_id: string,
     *     page_name: ?string,
     *     access_token: string,
     *     instagram_user_id: string,
     *     username: ?string,
     *     name: ?string
     * }
     */
    public function resolveInstagramPageAccount(string $userAccessToken): array
    {
        $response = $this->client($userAccessToken, 'facebook_login')->get($this->url('me/accounts', 'facebook_login'), [
            'fields' => 'id,name,access_token,instagram_business_account{id,username,name}',
        ]);

        $response->throw();

        foreach ($response->json('data', []) as $page) {
            $igAccount = $page['instagram_business_account'] ?? null;

            if (! is_array($igAccount) || empty($igAccount['id'])) {
                continue;
            }

            $pageToken = (string) ($page['access_token'] ?? '');
            if ($pageToken === '') {
                continue;
            }

            return [
                'page_id' => (string) $page['id'],
                'page_name' => $page['name'] ?? null,
                'access_token' => $pageToken,
                'instagram_user_id' => (string) $igAccount['id'],
                'username' => $igAccount['username'] ?? null,
                'name' => $igAccount['name'] ?? null,
            ];
        }

        throw new \RuntimeException(
            __('Не найден Instagram Business/Creator аккаунт, привязанный к странице Facebook. Подключите erlanpro.kg к странице в Meta Business Suite.'),
        );
    }

    /**
     * @param  array<string, string|null>  $params
     */
    protected function requestFacebookAccessToken(array $params): string
    {
        $response = Http::acceptJson()
            ->timeout(30)
            ->get($this->url('oauth/access_token', 'facebook_login'), array_filter($params));

        $response->throw();

        $token = (string) ($response->json('access_token') ?? '');
        if ($token === '') {
            throw new \RuntimeException(__('Meta не вернула access token.'));
        }

        return $token;
    }

    public static function normalizeAppId(string $appId): string
    {
        return trim($appId, " \t\n\r\0\x0B\"'");
    }

    public static function normalizeAccessToken(string $token): string
    {
        $token = trim($token);
        $token = preg_replace('/\s+/', '', $token) ?? $token;

        if (str_starts_with(strtolower($token), 'bearer')) {
            $token = trim(substr($token, 6));
        }

        return trim($token, " \t\n\r\0\x0B\"'");
    }

    /**
     * @return array{id: string, username: ?string, name: ?string}
     */
    public function fetchProfile(string $accessToken): array
    {
        $accessToken = self::normalizeAccessToken($accessToken);

        if ($accessToken === '' || strlen($accessToken) < 20) {
            throw new \InvalidArgumentException(__('Маркер доступа пустой или слишком короткий. Скопируйте полную строку из Meta for Developers.'));
        }

        try {
            return $this->fetchInstagramLoginProfile($accessToken);
        } catch (\Throwable) {
            // Fallback for page tokens from Facebook Login.
        }

        $response = $this->client($accessToken, 'facebook_login')->get($this->url('me', 'facebook_login'), [
            'fields' => 'id,username,name,instagram_business_account{id,username,name}',
        ]);

        $response->throw();

        $data = $response->json();
        $igAccount = $data['instagram_business_account'] ?? null;

        if (is_array($igAccount) && ($igAccount['id'] ?? null)) {
            return [
                'id' => (string) $igAccount['id'],
                'username' => $igAccount['username'] ?? null,
                'name' => $igAccount['name'] ?? null,
            ];
        }

        return [
            'id' => (string) ($data['id'] ?? ''),
            'username' => $data['username'] ?? null,
            'name' => $data['name'] ?? null,
        ];
    }

    public function refreshIntegrationMetadata(CompanyIntegration $integration): CompanyIntegration
    {
        $authMode = $this->authMode($integration);

        if ($authMode === 'facebook_login') {
            $response = $this->client((string) $integration->api_token, 'facebook_login')->get(
                $this->url('me', 'facebook_login'),
                ['fields' => 'id,name,instagram_business_account{id,username,name}'],
            );
            $response->throw();
            $data = $response->json();
            $igAccount = $data['instagram_business_account'] ?? [];

            $metadata = $integration->metadata ?? [];
            $metadata['page_id'] = (string) ($data['id'] ?? $metadata['page_id'] ?? '');
            $metadata['page_name'] = $data['name'] ?? $metadata['page_name'] ?? null;
            $metadata['instagram_user_id'] = (string) ($igAccount['id'] ?? $metadata['instagram_user_id'] ?? '');
            $metadata['username'] = $igAccount['username'] ?? $metadata['username'] ?? null;
            $metadata['name'] = $igAccount['name'] ?? $metadata['name'] ?? null;
        } else {
            $profile = $this->fetchProfile((string) $integration->api_token);
            $metadata = $integration->metadata ?? [];
            $metadata['instagram_user_id'] = $profile['id'];
            $metadata['username'] = $profile['username'];
            $metadata['name'] = $profile['name'];
        }

        $integration->update([
            'metadata' => $metadata,
            'external_account_id' => CompanyIntegration::resolveExternalAccountId(
                IntegrationProvider::Instagram->value,
                $metadata,
            ),
        ]);

        return $integration->fresh();
    }

    /**
     * @return array{synced: int, errors: list<string>}
     */
    public function syncConversations(
        CompanyIntegration $integration,
        int $days = 1,
        ?int $maxConversations = null,
        ?int $hours = null,
        array $priorityExternalIds = [],
    ): array {
        if (! ($integration->metadata['instagram_user_id'] ?? null)) {
            $integration = $this->refreshIntegrationMetadata($integration);
        }

        $igUserId = (string) ($integration->metadata['instagram_user_id'] ?? '');
        if ($igUserId === '') {
            return ['synced' => 0, 'errors' => [__('Не удалось определить ID аккаунта Instagram.')]];
        }

        $since = $hours !== null
            ? $this->syncSinceFromHours($hours)
            : $this->syncSinceFromDays($days);
        $errors = [];
        $synced = 0;

        try {
            $authMode = $this->authMode($integration);
            $query = [
                'fields' => 'id,updated_time,participants',
                'limit' => 100,
                'platform' => 'instagram',
                'since' => $since->timestamp,
            ];

            if ($authMode === 'facebook_login') {
                $pageId = (string) ($integration->metadata['page_id'] ?? '');
                if ($pageId === '') {
                    return ['synced' => 0, 'errors' => [__('Не задан page_id Facebook для Instagram.')]];
                }

                $conversationsPath = "{$pageId}/conversations";
            } else {
                $conversationsPath = "{$igUserId}/conversations";
            }

            $conversations = $this->fetchConversationPages(
                $this->client($integration->api_token, $authMode),
                $this->url($conversationsPath, $authMode),
                $query,
                $maxConversations,
            );

            if ($priorityExternalIds !== []) {
                $conversations = $this->orderConversationsForSync($conversations, $priorityExternalIds);
            }

            foreach ($conversations as $item) {
                if ($maxConversations !== null && $synced >= $maxConversations) {
                    break;
                }

                if (! $this->isConversationWithinSyncWindow($item, $since)) {
                    continue;
                }

                try {
                    $this->syncConversation($integration, $igUserId, $item, $since);
                    $synced++;
                } catch (\Throwable $e) {
                    $errors[] = $e->getMessage();
                }
            }
        } catch (RequestException $e) {
            $errors[] = $this->formatApiError($e);
        }

        return ['synced' => $synced, 'errors' => $errors];
    }

    /**
     * Meta can return an empty page together with paging.next, so every available
     * page must be followed until conversations are found or the safety limit is reached.
     *
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    protected function fetchConversationPages(
        PendingRequest $client,
        string $url,
        array $query,
        ?int $maxConversations = null,
    ): array {
        $conversations = [];
        $nextUrl = $url;
        $nextQuery = $query;

        for ($page = 0; $page < 20 && $nextUrl !== ''; $page++) {
            $response = $client->get($nextUrl, $nextQuery);
            $response->throw();

            $items = $response->json('data', []);
            if (is_array($items)) {
                foreach ($items as $item) {
                    if (is_array($item)) {
                        $conversations[] = $item;
                    }
                }
            }

            if ($maxConversations !== null && count($conversations) >= $maxConversations) {
                break;
            }

            $nextUrl = (string) ($response->json('paging.next') ?? '');
            $nextQuery = [];
        }

        return $conversations;
    }

    public function syncSinceFromDays(int $days): Carbon
    {
        return Carbon::now()->subDays(max(1, $days));
    }

    public function syncSinceFromHours(int $hours): Carbon
    {
        return Carbon::now()->subHours(max(1, $hours));
    }

    /**
     * @param  list<array<string, mixed>>  $conversations
     * @param  list<string>  $priorityExternalIds
     * @return list<array<string, mixed>>
     */
    public function orderConversationsForSync(array $conversations, array $priorityExternalIds): array
    {
        $priority = array_flip($priorityExternalIds);

        usort($conversations, function (array $a, array $b) use ($priority): int {
            $aId = (string) ($a['id'] ?? '');
            $bId = (string) ($b['id'] ?? '');
            $aPriority = isset($priority[$aId]) ? 0 : 1;
            $bPriority = isset($priority[$bId]) ? 0 : 1;

            if ($aPriority !== $bPriority) {
                return $aPriority <=> $bPriority;
            }

            return strcmp((string) ($b['updated_time'] ?? ''), (string) ($a['updated_time'] ?? ''));
        });

        return $conversations;
    }

    /**
     * @param  array<string, mixed>  $conversationData
     */
    public function isConversationWithinSyncWindow(array $conversationData, Carbon $since): bool
    {
        if (! isset($conversationData['updated_time'])) {
            return true;
        }

        return Carbon::parse($conversationData['updated_time'])->greaterThanOrEqualTo($since);
    }

    /**
     * @param  array<string, mixed>  $messageData
     */
    public function isMessageWithinSyncWindow(array $messageData, Carbon $since): bool
    {
        if (! isset($messageData['created_time'])) {
            return true;
        }

        return Carbon::parse($messageData['created_time'])->greaterThanOrEqualTo($since);
    }

    public function recentMessagesFields(): string
    {
        return 'messages.limit(30){message,from,created_time,id,'.MetaAttachmentService::ATTACHMENT_FIELDS.'}';
    }

    /**
     * @param  array<string, mixed>  $conversationData
     */
    protected function syncConversation(
        CompanyIntegration $integration,
        string $igUserId,
        array $conversationData,
        ?Carbon $since = null,
    ): void {
        $participant = $this->resolveParticipant($conversationData, $igUserId);
        if (! $participant) {
            return;
        }

        $conversation = MessengerConversation::query()->updateOrCreate(
            [
                'company_id' => $integration->company_id,
                'channel' => IntegrationProvider::Instagram->value,
                'company_integration_id' => $integration->id,
                'participant_id' => $participant['id'],
            ],
            [
                'external_id' => isset($conversationData['id']) ? (string) $conversationData['id'] : null,
                'participant_name' => $participant['name'],
                'participant_username' => $participant['username'],
            ],
        );

        $this->chatDistribution->assignIfNew($conversation);

        $externalId = (string) ($conversationData['id'] ?? '');
        if ($externalId === '') {
            return;
        }

        $authMode = $this->authMode($integration);
        $messageFields = $authMode === 'instagram_login'
            ? 'messages.limit(30){id,created_time,from,to,message,'.MetaAttachmentService::ATTACHMENT_FIELDS.'}'
            : $this->recentMessagesFields();

        $messagesResponse = $this->client($integration->api_token, $authMode)->get(
            $this->url($externalId, $authMode),
            ['fields' => $messageFields],
        );

        $messagesResponse->throw();

        $messageItems = $messagesResponse->json('messages.data', []);

        foreach ($messageItems as $messageData) {
            if ($since && ! $this->isMessageWithinSyncWindow($messageData, $since)) {
                continue;
            }

            $this->storeMessageFromApi($integration, $conversation, $igUserId, $messageData);
        }

        $last = $conversation->messages()->orderByDesc('sent_at')->orderByDesc('id')->first();
        if ($last?->sent_at) {
            $conversation->update(['last_message_at' => $last->sent_at]);
        }
    }

    /**
     * @param  array<string, mixed>  $conversationData
     * @return array{id: string, name: ?string, username: ?string}|null
     */
    protected function resolveParticipant(array $conversationData, string $igUserId): ?array
    {
        $participants = $conversationData['participants']['data'] ?? [];

        foreach ($participants as $p) {
            $id = (string) ($p['id'] ?? '');
            if ($id !== '' && $id !== $igUserId) {
                return [
                    'id' => $id,
                    'name' => $p['name'] ?? $p['username'] ?? null,
                    'username' => $p['username'] ?? null,
                ];
            }
        }

        return null;
    }

    protected function fillParticipantProfileIfMissing(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
    ): void {
        $needsName = blank($conversation->participant_name);
        $needsUsername = blank($conversation->participant_username);

        if (! $needsName && ! $needsUsername) {
            return;
        }

        $profile = $this->fetchParticipantProfile(
            $integration,
            (string) $conversation->participant_id,
        );

        if ($profile === null) {
            return;
        }

        $updates = [];

        if ($needsName && filled($profile['name'] ?? null)) {
            $updates['participant_name'] = $profile['name'];
        } elseif ($needsName && filled($profile['username'] ?? null)) {
            $updates['participant_name'] = $profile['username'];
        }

        if ($needsUsername && filled($profile['username'] ?? null)) {
            $updates['participant_username'] = $profile['username'];
        }

        if ($updates === []) {
            return;
        }

        $conversation->update($updates);
    }

    /**
     * @return array{name: ?string, username: ?string}|null
     */
    protected function fetchParticipantProfile(
        CompanyIntegration $integration,
        string $participantId,
    ): ?array {
        if ($participantId === '' || blank($integration->api_token)) {
            return null;
        }

        try {
            $authMode = $this->authMode($integration);
            $response = $this->client((string) $integration->api_token, $authMode)->get(
                $this->url($participantId, $authMode),
                ['fields' => 'name,username'],
            );

            if ($response->failed()) {
                Log::info('Instagram participant profile fetch failed', [
                    'participant_id' => $participantId,
                    'status' => $response->status(),
                    'body' => $response->json(),
                ]);

                return null;
            }

            return [
                'name' => isset($response['name']) ? (string) $response['name'] : null,
                'username' => isset($response['username']) ? (string) $response['username'] : null,
            ];
        } catch (\Throwable $e) {
            Log::info('Instagram participant profile fetch error', [
                'participant_id' => $participantId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $messageData
     */
    public function storeMessageFromApi(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $igUserId,
        array $messageData,
    ): ?MessengerMessage {
        $externalId = isset($messageData['id']) ? (string) $messageData['id'] : null;
        $attachments = $this->resolveAttachmentsForMessage($integration, $messageData, true);
        $body = (string) ($messageData['message'] ?? '');

        if ($externalId) {
            $existing = MessengerMessage::query()
                ->where('messenger_conversation_id', $conversation->id)
                ->where('external_id', $externalId)
                ->first();

            if ($existing) {
                $updates = [];

                if ($body !== '' && trim((string) $existing->body) === '') {
                    $updates['body'] = $body;
                }

                if (! $this->attachmentsHavePlayableMedia($existing->normalizedAttachments())) {
                    $resolved = $this->attachmentsHavePlayableMedia($attachments)
                        ? $attachments
                        : ($externalId ? $this->fetchMessageAttachmentsFromApi($integration, $externalId, true) : []);

                    if ($resolved !== []) {
                        $updates['attachments'] = $resolved;
                    }
                } elseif ($existing->direction === 'inbound') {
                    $fresh = $this->fetchMessageAttachmentsFromApi($integration, $externalId, true);
                    if ($fresh !== []) {
                        $updates['attachments'] = $fresh;
                    }
                }

                if ($updates !== []) {
                    $existing->update($updates);
                    $existing->refresh();

                    if ($existing->direction === 'inbound' && $existing->normalizedAttachments() !== []) {
                        $cachedAttachments = $this->prefetchInboundAttachments(
                            $integration,
                            $existing,
                            $existing->normalizedAttachments(),
                        );
                        $existing->update(['attachments' => $cachedAttachments]);
                    }
                }

                return null;
            }
        }

        $fromId = (string) ($messageData['from']['id'] ?? '');
        $fromUsername = (string) ($messageData['from']['username'] ?? '');
        $ownUsername = (string) ($integration->metadata['username'] ?? '');
        $isOutbound = $fromId === $igUserId
            || ($ownUsername !== '' && strcasecmp($fromUsername, $ownUsername) === 0);
        $direction = $isOutbound ? 'outbound' : 'inbound';
        $sentAt = isset($messageData['created_time'])
            ? Carbon::parse($messageData['created_time'])
            : now();

        if ($conversation->skipsRestoredMessage($sentAt)) {
            return null;
        }

        $message = MessengerMessage::query()->create([
            'company_id' => $integration->company_id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => $direction,
            'external_id' => $externalId,
            'body' => $body,
            'attachments' => $attachments !== [] ? $attachments : null,
            'status' => $direction === 'outbound' ? 'sent' : 'received',
            'sent_at' => $sentAt,
        ]);

        if ($direction === 'inbound' && $attachments !== []) {
            $cachedAttachments = $this->prefetchInboundAttachments($integration, $message, $attachments);
            $message->update(['attachments' => $cachedAttachments]);
        }

        if ($sentAt->greaterThan($conversation->last_message_at ?? $sentAt->copy()->subYear())) {
            $conversation->update(['last_message_at' => $sentAt]);
        }

        return $message;
    }

    public function sendMessage(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $text,
    ): MessengerMessage {
        $igUserId = (string) ($integration->metadata['instagram_user_id'] ?? '');
        if ($igUserId === '') {
            $integration = $this->refreshIntegrationMetadata($integration);
            $igUserId = (string) ($integration->metadata['instagram_user_id'] ?? '');
        }

        if ($igUserId === '') {
            throw new \RuntimeException(__('Instagram не настроен: нет ID аккаунта.'));
        }

        $authMode = $this->authMode($integration);
        $pageId = (string) ($integration->metadata['page_id'] ?? '');
        $messaging = ConversationReplyWindow::instagramSendFields($conversation);

        if ($authMode === 'facebook_login') {
            if ($pageId === '') {
                throw new \RuntimeException(__('Instagram не настроен: нет page_id Facebook.'));
            }

            $response = MetaMessagingSupport::client($integration->api_token)->post(
                MetaMessagingSupport::graphUrl("{$pageId}/messages", 'instagram'),
                [
                    'recipient' => ['id' => $conversation->participant_id],
                    'message' => ['text' => $text],
                    ...$messaging,
                ],
            );
        } else {
            $response = $this->client($integration->api_token, $authMode)->post(
                $this->url("{$igUserId}/messages", $authMode),
                [
                    'recipient' => ['id' => $conversation->participant_id],
                    'message' => ['text' => $text],
                    ...$messaging,
                ],
            );
        }

        $response->throw();

        $messageId = (string) ($response->json('message_id') ?? $response->json('id') ?? '');

        return MessengerMessage::query()->create([
            'company_id' => $integration->company_id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => 'outbound',
            'external_id' => $messageId !== '' ? $messageId : null,
            'body' => $text,
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }

    public function sendAudioMessage(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $filePath,
        string $originalName,
        ?string $mimeType = null,
    ): MessengerMessage {
        $igUserId = (string) ($integration->metadata['instagram_user_id'] ?? '');
        if ($igUserId === '') {
            $integration = $this->refreshIntegrationMetadata($integration);
            $igUserId = (string) ($integration->metadata['instagram_user_id'] ?? '');
        }

        if ($igUserId === '') {
            throw new \RuntimeException(__('Instagram не настроен: нет ID аккаунта.'));
        }

        $authMode = $this->authMode($integration);
        $pageId = (string) ($integration->metadata['page_id'] ?? '');

        if ($authMode === 'facebook_login') {
            if ($pageId === '') {
                throw new \RuntimeException(__('Instagram не настроен: нет page_id Facebook.'));
            }

            $messagesEntityId = $pageId;
            $uploadEntityId = $pageId;
            $instagramPlatform = true;
        } else {
            $messagesEntityId = $igUserId;
            $uploadEntityId = null;
            $instagramPlatform = false;
        }

        $result = $this->metaAttachments->sendAudio(
            $integration,
            $filePath,
            $originalName,
            $mimeType,
            $authMode,
            $conversation->participant_id,
            $messagesEntityId,
            $uploadEntityId,
            $instagramPlatform,
            ConversationReplyWindow::instagramSendFields($conversation),
        );

        $storedPath = $this->metaAttachments->storeSentAudioCopy(
            $integration->company_id,
            $result['prepared_path'],
            $result['prepared_name'],
        );

        return MessengerMessage::query()->create([
            'company_id' => $integration->company_id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => 'outbound',
            'external_id' => $result['message_id'] !== '' ? $result['message_id'] : null,
            'body' => '',
            'attachments' => [[
                'type' => 'audio',
                'url' => '',
                'name' => $result['prepared_name'],
                'mime_type' => $result['prepared_mime'],
                'storage_path' => $storedPath,
            ]],
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }

    public function sendImageMessage(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $filePath,
        string $originalName,
        ?string $mimeType = null,
        ?string $caption = null,
    ): MessengerMessage {
        $igUserId = (string) ($integration->metadata['instagram_user_id'] ?? '');
        if ($igUserId === '') {
            $integration = $this->refreshIntegrationMetadata($integration);
            $igUserId = (string) ($integration->metadata['instagram_user_id'] ?? '');
        }

        if ($igUserId === '') {
            throw new \RuntimeException(__('Instagram не настроен: нет ID аккаунта.'));
        }

        $authMode = $this->authMode($integration);
        $pageId = (string) ($integration->metadata['page_id'] ?? '');

        if ($authMode === 'facebook_login') {
            if ($pageId === '') {
                throw new \RuntimeException(__('Instagram не настроен: нет page_id Facebook.'));
            }

            $messagesEntityId = $pageId;
            $uploadEntityId = $pageId;
            $instagramPlatform = true;
        } else {
            $messagesEntityId = $igUserId;
            $uploadEntityId = null;
            $instagramPlatform = false;
        }

        $result = $this->metaAttachments->sendImage(
            $integration,
            $filePath,
            $originalName,
            $mimeType,
            $authMode,
            $conversation->participant_id,
            $messagesEntityId,
            $uploadEntityId,
            $instagramPlatform,
            ConversationReplyWindow::instagramSendFields($conversation),
        );

        $storedPath = $this->metaAttachments->storeSentImageCopy(
            $integration->company_id,
            $result['prepared_path'],
            $result['prepared_name'],
        );

        return MessengerMessage::query()->create([
            'company_id' => $integration->company_id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => 'outbound',
            'external_id' => $result['message_id'] !== '' ? $result['message_id'] : null,
            'body' => $caption ?? '',
            'attachments' => [[
                'type' => 'image',
                'url' => $result['public_url'] ?? '',
                'name' => $result['prepared_name'],
                'mime_type' => $result['prepared_mime'],
                'storage_path' => $storedPath,
            ]],
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }

    public function storeLocalAudioCopy(int $companyId, string $filePath, string $originalName): string
    {
        return $this->metaAttachments->storeSentAudioCopy($companyId, $filePath, $originalName);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handleWebhookPayload(array $payload): int
    {
        if (($payload['object'] ?? '') !== 'instagram') {
            return 0;
        }

        $processed = 0;

        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($this->webhookMessagingEvents($entry) as $event) {
                $entryAccountId = (string) ($entry['id'] ?? '');
                $recipientId = (string) ($event['recipient']['id'] ?? '');
                $senderId = (string) ($event['sender']['id'] ?? '');
                $integration = null;
                $igAccountId = '';

                foreach (array_unique([$entryAccountId, $recipientId, $senderId]) as $candidateId) {
                    $integration = $this->findIntegrationByInstagramAccountId($candidateId);
                    if ($integration) {
                        $igAccountId = (string) ($integration->metadata['instagram_user_id'] ?? $candidateId);
                        break;
                    }
                }

                if (! $integration) {
                    Log::warning('Instagram webhook integration not found', [
                        'entry_id' => $entryAccountId,
                        'recipient_id' => $recipientId,
                        'sender_id' => $senderId,
                        'event_keys' => array_keys($event),
                        'message_keys' => is_array($event['message'] ?? null)
                            ? array_keys($event['message'])
                            : [],
                    ]);

                    continue;
                }

                if ($this->processInstagramMessagingEvent($integration, $igAccountId, $event)) {
                    $processed++;
                }
            }
        }

        return $processed;
    }

    /**
     * Instagram Login delivers message webhooks through entry.changes,
     * while the legacy Facebook-connected flow uses entry.messaging.
     *
     * @param  array<string, mixed>  $entry
     * @return list<array<string, mixed>>
     */
    protected function webhookMessagingEvents(array $entry): array
    {
        $events = [];

        foreach ($entry['messaging'] ?? [] as $event) {
            if (is_array($event)) {
                $events[] = $event;
            }
        }

        foreach ($entry['changes'] ?? [] as $change) {
            if (! is_array($change) || ($change['field'] ?? '') !== 'messages') {
                continue;
            }

            $value = $change['value'] ?? null;
            if (! is_array($value)) {
                continue;
            }

            if (is_array($value['messaging'] ?? null)) {
                foreach ($value['messaging'] as $event) {
                    if (is_array($event)) {
                        $events[] = $event;
                    }
                }

                continue;
            }

            $events[] = $value;
        }

        return $events;
    }

    /**
     * @param  array<string, mixed>  $event
     */
    public function processInstagramMessagingEvent(
        CompanyIntegration $integration,
        string $igAccountId,
        array $event,
    ): bool {
        $message = $event['message'] ?? null;
        if (! is_array($message) || ! isset($message['mid'])) {
            Log::info('Instagram webhook messaging event ignored', [
                'instagram_account_id' => $igAccountId,
                'event_keys' => array_keys($event),
                'message_keys' => is_array($message) ? array_keys($message) : [],
            ]);

            return false;
        }

        $senderId = (string) ($event['sender']['id'] ?? '');
        $recipientId = (string) ($event['recipient']['id'] ?? '');
        $customerId = $senderId === $igAccountId ? $recipientId : $senderId;

        if ($customerId === '' || $customerId === $igAccountId) {
            return false;
        }

        $conversation = MessengerConversation::query()->firstOrCreate(
            [
                'company_id' => $integration->company_id,
                'channel' => IntegrationProvider::Instagram->value,
                'company_integration_id' => $integration->id,
                'participant_id' => $customerId,
            ],
            [
                'participant_name' => null,
                'participant_username' => null,
            ],
        );

        $this->fillParticipantProfileIfMissing($integration, $conversation);

        $this->chatDistribution->assignIfNew($conversation);

        $externalId = (string) $message['mid'];
        $existing = MessengerMessage::query()
            ->where('messenger_conversation_id', $conversation->id)
            ->where('external_id', $externalId)
            ->first();

        if ($existing) {
            if (! $this->attachmentsHavePlayableMedia($existing->normalizedAttachments())) {
                $attachments = $this->resolveWebhookAttachments($integration, $message, true);
                if ($this->attachmentsHavePlayableMedia($attachments)) {
                    $existing->update(['attachments' => $attachments]);
                }
            }

            return false;
        }

        $direction = $senderId === $igAccountId ? 'outbound' : 'inbound';
        $sentAt = isset($event['timestamp'])
            ? Carbon::createFromTimestampMs((int) $event['timestamp'])
            : now();

        if ($conversation->skipsRestoredMessage($sentAt)) {
            return false;
        }

        $attachments = $this->resolveWebhookAttachments($integration, $message, true);
        $body = (string) ($message['text'] ?? '');

        if ($direction === 'outbound') {
            $absorbed = MessengerMessage::absorbOutboundEcho(
                (int) $conversation->id,
                $body,
                $externalId,
                $attachments !== [],
            );
            if ($absorbed) {
                $conversation->update(['last_message_at' => $sentAt]);

                return false;
            }
        }

        $messengerMessage = MessengerMessage::query()->create([
            'company_id' => $integration->company_id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => $direction,
            'external_id' => $externalId,
            'body' => $body,
            'attachments' => $attachments !== [] ? $attachments : null,
            'status' => $direction === 'outbound' ? 'sent' : 'received',
            'sent_at' => $sentAt,
        ]);

        if ($direction === 'inbound' && $attachments !== []) {
            $cachedAttachments = $this->prefetchInboundAttachments($integration, $messengerMessage, $attachments);
            $messengerMessage->update(['attachments' => $cachedAttachments]);
        }

        $conversation->update(['last_message_at' => $sentAt]);

        return true;
    }

    protected function findIntegrationByInstagramAccountId(string $instagramAccountId): ?CompanyIntegration
    {
        if ($instagramAccountId === '') {
            return null;
        }

        $byExternal = CompanyIntegration::query()
            ->where('provider', IntegrationProvider::Instagram->value)
            ->where('external_account_id', $instagramAccountId)
            ->whereNotNull('api_token')
            ->first();

        if ($byExternal) {
            return $byExternal;
        }

        return CompanyIntegration::query()
            ->where('provider', IntegrationProvider::Instagram->value)
            ->whereNotNull('api_token')
            ->get()
            ->sortByDesc(
                fn (CompanyIntegration $integration) => ($integration->metadata['auth_mode'] ?? null) === 'instagram_login',
            )
            ->first(function (CompanyIntegration $integration) use ($instagramAccountId) {
                $metadata = $integration->metadata ?? [];

                return (string) ($metadata['instagram_user_id'] ?? '') === $instagramAccountId
                    || (string) ($metadata['page_id'] ?? '') === $instagramAccountId;
            });
    }

    protected function authMode(?CompanyIntegration $integration): string
    {
        $mode = (string) ($integration?->metadata['auth_mode'] ?? '');

        if ($mode === 'instagram_login') {
            return 'instagram_login';
        }

        if ($mode === 'facebook_login') {
            return 'facebook_login';
        }

        // Старые интеграции без auth_mode подключались через страницу Facebook.
        if ((string) ($integration?->metadata['page_id'] ?? '') !== '') {
            return 'facebook_login';
        }

        return $this->oauthProvider() === 'instagram' ? 'instagram_login' : 'facebook_login';
    }

    protected function client(string $accessToken, ?string $authMode = null): PendingRequest
    {
        $accessToken = self::normalizeAccessToken($accessToken);

        return Http::acceptJson()
            ->timeout(30)
            ->withToken($accessToken);
    }

    protected function url(string $path, ?string $authMode = 'instagram_login'): string
    {
        if ($path === 'oauth/access_token') {
            return 'https://graph.facebook.com/'.$this->graphVersion().'/oauth/access_token';
        }

        $host = $authMode === 'facebook_login'
            ? 'https://graph.facebook.com/'
            : 'https://graph.instagram.com/';

        return $host.$this->graphVersion().'/'.ltrim($path, '/');
    }

    protected function formatApiError(RequestException $e): string
    {
        return MetaMessagingSupport::formatGraphError(
            $e->response?->json(),
            $e->getMessage(),
        );
    }

    /**
     * @param  array<string, mixed>  $messageData
     * @return list<array{type: string, url: string, name: ?string, mime_type: ?string}>
     */
    public function resolveAttachmentsForMessage(
        CompanyIntegration $integration,
        array $messageData,
        bool $instagramPlatform = false,
    ): array {
        $attachments = $this->normalizeAttachmentsFromApi($messageData, $integration, $instagramPlatform);

        if ($attachments !== [] && $this->attachmentsHavePlayableMedia($attachments)) {
            return $attachments;
        }

        $messageId = (string) ($messageData['id'] ?? '');
        if ($messageId === '') {
            return $attachments;
        }

        $fetched = $this->fetchMessageAttachmentsFromApi($integration, $messageId, $instagramPlatform);

        return $fetched !== [] ? $fetched : $attachments;
    }

    /**
     * @param  list<array{type: string, url: string, name: ?string, mime_type: ?string}>  $attachments
     */
    public function attachmentsHavePlayableMedia(array $attachments): bool
    {
        foreach ($attachments as $attachment) {
            if (($attachment['url'] ?? '') !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $messageData
     */
    protected function messageHasAttachmentHints(array $messageData): bool
    {
        $items = $messageData['attachments']['data'] ?? [];

        return is_array($items) && $items !== [];
    }

    /**
     * @return list<array{type: string, url: string, name: ?string, mime_type: ?string}>
     */
    public function fetchMessageAttachmentsFromApi(
        CompanyIntegration $integration,
        string $messageId,
        bool $instagramPlatform = false,
    ): array {
        if ($instagramPlatform) {
            $pageToken = $this->pageAccessToken($integration);
            if ($pageToken !== null) {
                $attachments = $this->fetchAttachmentsWithPageToken(
                    $integration,
                    $pageToken,
                    $messageId,
                    true,
                );

                if ($attachments !== []) {
                    return $attachments;
                }
            }
        }

        $authMode = $this->authMode($integration);
        $attempts = $this->attachmentFetchAttempts($integration, $authMode, $messageId, $instagramPlatform);

        foreach ($attempts as $attempt) {
            try {
                $response = $this->client($integration->api_token, $attempt['auth_mode'])->get(
                    $this->url($attempt['path'], $attempt['auth_mode']),
                    $attempt['query'] ?? [],
                );
                $response->throw();

                if (($attempt['parse'] ?? 'items') === 'items') {
                    $items = $response->json('data', []);
                    if (is_array($items) && $items !== []) {
                        $parsed = $this->normalizeAttachmentItems($items, $integration, $instagramPlatform);
                        if ($parsed !== []) {
                            return $parsed;
                        }
                    }

                    continue;
                }

                $parsed = $this->normalizeAttachmentsFromApi($response->json(), $integration, $instagramPlatform);
                if ($parsed !== []) {
                    return $parsed;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return [];
    }

    /**
     * @return list<array{type: string, url: string, name: ?string, mime_type: ?string, graph_attachment_id?: string}>
     */
    protected function fetchAttachmentsWithPageToken(
        CompanyIntegration $integration,
        string $pageToken,
        string $messageId,
        bool $instagramPlatform,
    ): array {
        $platform = $instagramPlatform ? 'instagram' : null;
        $attempts = [
            [
                'url' => MetaMessagingSupport::graphUrl($messageId, $platform),
                'query' => ['fields' => MetaAttachmentService::ATTACHMENT_FIELDS],
                'mode' => 'message',
            ],
            [
                'url' => MetaMessagingSupport::graphUrl("{$messageId}/attachments", $platform),
                'query' => [],
                'mode' => 'items',
            ],
        ];

        foreach ($attempts as $attempt) {
            try {
                $response = MetaMessagingSupport::client($pageToken)->get($attempt['url'], $attempt['query']);
                $response->throw();

                if ($attempt['mode'] === 'items') {
                    $items = $response->json('data', []);
                    if (! is_array($items) || $items === []) {
                        continue;
                    }

                    $parsed = $this->normalizeAttachmentItems($items, $integration, $instagramPlatform);
                } else {
                    $parsed = $this->normalizeAttachmentsFromApi($response->json(), $integration, $instagramPlatform);
                }

                if ($parsed !== []) {
                    return $parsed;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return [];
    }

    public function pageAccessToken(CompanyIntegration $integration): ?string
    {
        $facebookIntegration = CompanyIntegration::query()
            ->where('company_id', $integration->company_id)
            ->where('provider', IntegrationProvider::Facebook->value)
            ->whereNotNull('api_token')
            ->first();

        if ($facebookIntegration) {
            return MetaMessagingSupport::normalizeAccessToken((string) $facebookIntegration->api_token);
        }

        if ($this->authMode($integration) === 'facebook_login') {
            return MetaMessagingSupport::normalizeAccessToken((string) $integration->api_token);
        }

        return null;
    }

    /**
     * @return array{type: string, url: string, name: ?string, mime_type: ?string, graph_attachment_id?: string}|null
     */
    public function fetchAttachmentById(
        CompanyIntegration $integration,
        string $attachmentId,
        bool $instagramPlatform = false,
    ): ?array {
        $pageToken = $this->pageAccessToken($integration);

        if ($pageToken === null) {
            return null;
        }

        try {
            $response = MetaMessagingSupport::client($pageToken)->get(
                MetaMessagingSupport::graphUrl($attachmentId, $instagramPlatform ? 'instagram' : null),
                ['fields' => MetaAttachmentService::ATTACHMENT_FIELDS],
            );
            $response->throw();

            $parsed = $this->parseGraphAttachment($response->json());

            if ($parsed === null || ($parsed['url'] ?? '') === '') {
                return null;
            }

            $parsed['graph_attachment_id'] = $attachmentId;

            return $parsed;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return list<array{auth_mode: string, path: string, query?: array<string, mixed>, parse?: string}>
     */
    protected function attachmentFetchAttempts(
        CompanyIntegration $integration,
        string $authMode,
        string $messageId,
        bool $instagramPlatform = false,
    ): array {
        $attempts = [];
        $pageId = (string) ($integration->metadata['page_id'] ?? '');
        $platformQuery = $instagramPlatform ? ['platform' => 'instagram'] : [];

        if ($pageId !== '' && $authMode === 'facebook_login') {
            $attempts[] = [
                'auth_mode' => 'facebook_login',
                'path' => $messageId,
                'query' => array_merge(['fields' => MetaAttachmentService::ATTACHMENT_FIELDS], $platformQuery),
            ];
            $attempts[] = [
                'auth_mode' => 'facebook_login',
                'path' => "{$messageId}/attachments",
                'query' => $platformQuery,
                'parse' => 'items',
            ];
        }

        if ($authMode === 'instagram_login') {
            $attempts[] = [
                'auth_mode' => 'instagram_login',
                'path' => $messageId,
                'query' => ['fields' => MetaAttachmentService::ATTACHMENT_FIELDS],
            ];
            $attempts[] = [
                'auth_mode' => 'instagram_login',
                'path' => "{$messageId}/attachments",
                'parse' => 'items',
            ];

            if ($pageId !== '') {
                $attempts[] = [
                    'auth_mode' => 'facebook_login',
                    'path' => $messageId,
                    'query' => array_merge(['fields' => MetaAttachmentService::ATTACHMENT_FIELDS], ['platform' => 'instagram']),
                ];
                $attempts[] = [
                    'auth_mode' => 'facebook_login',
                    'path' => "{$messageId}/attachments",
                    'query' => ['platform' => 'instagram'],
                    'parse' => 'items',
                ];
            }
        }

        if ($instagramPlatform && $pageId !== '' && $authMode === 'facebook_login') {
            return $attempts;
        }

        $attempts[] = [
            'auth_mode' => $authMode,
            'path' => $messageId,
            'query' => array_merge(['fields' => MetaAttachmentService::ATTACHMENT_FIELDS], $platformQuery),
        ];
        $attempts[] = [
            'auth_mode' => $authMode,
            'path' => "{$messageId}/attachments",
            'query' => $platformQuery,
            'parse' => 'items',
        ];

        return $attempts;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array{type: string, url: string, name: ?string, mime_type: ?string}>
     */
    protected function normalizeAttachmentItems(
        array $items,
        CompanyIntegration $integration,
        bool $instagramPlatform = false,
    ): array {
        $attachments = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $parsed = $this->parseGraphAttachment($item);

            if ($parsed !== null && ($parsed['url'] ?? '') === '' && isset($item['id'])) {
                $enriched = $this->fetchAttachmentById(
                    $integration,
                    (string) $item['id'],
                    $instagramPlatform,
                );

                if ($enriched !== null) {
                    $parsed = $enriched;
                }
            }

            if ($parsed !== null) {
                $attachments[] = $parsed;
            }
        }

        return $attachments;
    }

    /**
     * @param  array<string, mixed>  $messageData
     * @return list<array{type: string, url: string, name: ?string, mime_type: ?string}>
     */
    public function normalizeAttachmentsFromApi(
        array $messageData,
        CompanyIntegration $integration,
        bool $instagramPlatform = false,
    ): array {
        $items = $messageData['attachments']['data'] ?? [];
        if (! is_array($items)) {
            return [];
        }

        return $this->normalizeAttachmentItems($items, $integration, $instagramPlatform);
    }

    /**
     * @param  array<string, mixed>  $message
     * @return list<array{type: string, url: string, name: ?string, mime_type: ?string, storage_path?: string}>
     */
    public function resolveWebhookAttachments(
        CompanyIntegration $integration,
        array $message,
        bool $instagramPlatform = false,
    ): array {
        $messageId = (string) ($message['mid'] ?? '');

        if ($instagramPlatform && $messageId !== '') {
            $fetched = $this->fetchMessageAttachmentsFromApi($integration, $messageId, true);
            if ($fetched !== []) {
                return $fetched;
            }
        }

        $attachments = $this->normalizeAttachmentsFromWebhook($message);

        if ($attachments !== [] && $this->attachmentsHavePlayableMedia($attachments)) {
            return $attachments;
        }

        if ($messageId === '') {
            return $attachments;
        }

        $fetched = $this->fetchMessageAttachmentsFromApi($integration, $messageId, $instagramPlatform);

        return $fetched !== [] ? $fetched : $attachments;
    }

    /**
     * @return array{type: string, path?: string, url?: string, mime_type: ?string}
     */
    public function resolveAttachmentPlayback(
        CompanyIntegration $integration,
        MessengerMessage $message,
        int $index,
    ): array {
        $message->loadMissing('conversation');
        $instagramPlatform = $message->conversation?->channel === IntegrationProvider::Instagram->value;

        $attachments = $message->normalizedAttachments();
        $attachment = $attachments[$index] ?? null;

        if (! is_array($attachment) && $message->external_id && $index === 0) {
            $fetched = $this->fetchMessageAttachmentsFromApi(
                $integration,
                (string) $message->external_id,
                $instagramPlatform,
            );

            if ($fetched !== []) {
                $message->update(['attachments' => $fetched]);
                $attachments = $fetched;
                $attachment = $attachments[$index] ?? $attachments[0] ?? null;
            }
        }

        if (! is_array($attachment)) {
            throw new \RuntimeException(__('Вложение не найдено.'));
        }

        $storagePath = (string) ($attachment['storage_path'] ?? '');
        if ($storagePath !== '') {
            $fullPath = $this->metaAttachments->resolveLocalStoragePath($storagePath);
            if ($fullPath !== null
                && filesize($fullPath) > 256
                && $this->metaAttachments->isBrowserPlayableAudio($fullPath)) {
                return [
                    'type' => 'local',
                    'path' => $fullPath,
                    'mime_type' => $this->metaAttachments->mimeTypeForPath(
                        $fullPath,
                        $attachment['mime_type'] ?? null,
                    ),
                ];
            }
        }

        $url = (string) ($attachment['url'] ?? '');
        if ($instagramPlatform && $message->external_id) {
            $attachments = $this->refreshInboundAttachmentsFromGraph($integration, $message, $attachments);
            $attachment = $attachments[$index] ?? $attachments[0] ?? $attachment;
            $message->update(['attachments' => $attachments]);
            $url = (string) ($attachment['url'] ?? '');
        }

        if ($url === '' && $message->external_id) {
            $fetched = $this->fetchMessageAttachmentsFromApi(
                $integration,
                (string) $message->external_id,
                $instagramPlatform,
            );
            $fetchedAttachment = $fetched[$index] ?? $fetched[0] ?? null;
            if (is_array($fetchedAttachment)) {
                $attachment = array_merge($attachment, $fetchedAttachment);
                $attachments[$index] = $attachment;
                $message->update(['attachments' => $attachments]);
                $url = (string) ($attachment['url'] ?? '');
            }
        }

        if (($attachment['graph_attachment_id'] ?? '') !== '') {
            $byId = $this->fetchAttachmentById(
                $integration,
                (string) $attachment['graph_attachment_id'],
                $instagramPlatform,
            );

            if ($byId !== null) {
                $attachment = array_merge($attachment, $byId);
                $attachments[$index] = $attachment;
                $message->update(['attachments' => $attachments]);
            }
        }

        $downloadUrls = $this->attachmentDownloadUrls($attachment);

        if ($downloadUrls === [] && $url !== '') {
            $downloadUrls = [$url];
        }

        if ($downloadUrls === []) {
            throw new \RuntimeException(__('Не удалось получить ссылку на аудио.'));
        }

        $tokens = $this->mediaFetchTokens($integration);
        $storagePath = $this->metaAttachments->cacheInboundAttachment(
            $integration->company_id,
            $message->id,
            $index,
            $downloadUrls,
            $tokens,
            $attachment['mime_type'] ?? null,
        );

        if ($storagePath !== null) {
            $attachments[$index] = array_merge($attachment, [
                'storage_path' => $storagePath,
                'url' => $downloadUrls[0] ?? $url,
            ]);
            $message->update(['attachments' => $attachments]);

            $fullPath = $this->metaAttachments->resolveLocalStoragePath($storagePath);
            if ($fullPath !== null) {
                return [
                    'type' => 'local',
                    'path' => $fullPath,
                    'mime_type' => $this->metaAttachments->mimeTypeForPath(
                        $fullPath,
                        $attachment['mime_type'] ?? null,
                    ),
                ];
            }
        }

        return [
            'type' => 'remote',
            'url' => $downloadUrls[0],
            'mime_type' => $attachment['mime_type'] ?? null,
            'tokens' => $tokens,
        ];
    }

    /**
     * @return list<string>
     */
    public function mediaFetchTokens(CompanyIntegration $integration): array
    {
        $tokens = [];

        $pageToken = $this->pageAccessToken($integration);
        if ($pageToken !== null) {
            $tokens[] = $pageToken;
        }

        $tokens[] = MetaMessagingSupport::normalizeAccessToken((string) $integration->api_token);

        return array_values(array_unique(array_filter($tokens)));
    }

    /**
     * @param  array<string, mixed>  $attachment
     * @return list<string>
     */
    public function attachmentDownloadUrls(array $attachment): array
    {
        return array_values(array_unique(array_filter([
            (string) ($attachment['url'] ?? ''),
            (string) ($attachment['file_url'] ?? ''),
        ])));
    }

    /**
     * @param  array<string, mixed>  $attachment
     */
    public function isAudioLikeAttachment(array $attachment): bool
    {
        if (($attachment['type'] ?? '') === 'audio') {
            return true;
        }

        return str_starts_with(strtolower((string) ($attachment['mime_type'] ?? '')), 'audio/');
    }

    /**
     * @param  list<array<string, mixed>>  $attachments
     * @return list<array<string, mixed>>
     */
    public function refreshInboundAttachmentsFromGraph(
        CompanyIntegration $integration,
        MessengerMessage $message,
        array $attachments,
    ): array {
        if (! $message->external_id) {
            return $attachments;
        }

        $fresh = $this->fetchMessageAttachmentsFromApi(
            $integration,
            (string) $message->external_id,
            true,
        );

        if ($fresh === []) {
            return $attachments;
        }

        foreach ($fresh as $index => $freshAttachment) {
            if (! is_array($freshAttachment)) {
                continue;
            }

            $attachments[$index] = array_merge($attachments[$index] ?? [], $freshAttachment);
        }

        return $attachments;
    }

    /**
     * @param  list<array{type: string, url: string, name: ?string, mime_type: ?string, storage_path?: string}>  $attachments
     * @return list<array{type: string, url: string, name: ?string, mime_type: ?string, storage_path?: string}>
     */
    public function prefetchInboundAttachments(
        CompanyIntegration $integration,
        MessengerMessage $message,
        array $attachments,
    ): array {
        if ($message->external_id) {
            $attachments = $this->refreshInboundAttachmentsFromGraph($integration, $message, $attachments);
        }

        $tokens = $this->mediaFetchTokens($integration);

        foreach ($attachments as $index => $attachment) {
            if (($attachment['storage_path'] ?? '') !== '') {
                continue;
            }

            if (! $this->isAudioLikeAttachment($attachment)) {
                continue;
            }

            $downloadUrls = $this->attachmentDownloadUrls($attachment);
            if ($downloadUrls === []) {
                continue;
            }

            try {
                $storagePath = $this->metaAttachments->cacheInboundAttachment(
                    $integration->company_id,
                    $message->id,
                    $index,
                    $downloadUrls,
                    $tokens,
                    $attachment['mime_type'] ?? null,
                );
            } catch (\Throwable) {
                continue;
            }

            if ($storagePath !== null) {
                $attachments[$index]['storage_path'] = $storagePath;
            }
        }

        return $attachments;
    }

    /**
     * @param  array<string, mixed>  $message
     * @return list<array{type: string, url: string, name: ?string, mime_type: ?string}>
     */
    public function normalizeAttachmentsFromWebhook(array $message): array
    {
        $items = $message['attachments'] ?? [];
        if (! is_array($items)) {
            return [];
        }

        $attachments = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $type = (string) ($item['type'] ?? 'file');
            $payload = is_array($item['payload'] ?? null) ? $item['payload'] : [];
            $url = (string) (
                $payload['url']
                ?? $payload['story_media_url']
                ?? $payload['src']
                ?? $item['url']
                ?? ''
            );
            $mimeType = isset($payload['mime_type'])
                ? (string) $payload['mime_type']
                : (isset($item['mime_type']) ? (string) $item['mime_type'] : null);

            if ($url === '' && ! $this->looksLikeAudioAttachment($item, $mimeType, null) && ! in_array(strtolower($type), ['audio', 'file', 'voice'], true)) {
                continue;
            }

            if ($url === '') {
                $attachments[] = [
                    'type' => $this->normalizeAttachmentType($type, $mimeType),
                    'url' => '',
                    'name' => isset($item['title']) ? (string) $item['title'] : null,
                    'mime_type' => $mimeType,
                    'graph_attachment_id' => (string) ($payload['attachment_id'] ?? $item['id'] ?? ''),
                ];

                continue;
            }

            $attachments[] = [
                'type' => $this->normalizeAttachmentType($type, $mimeType),
                'url' => $url,
                'name' => isset($item['title']) ? (string) $item['title'] : null,
                'mime_type' => $mimeType,
                'graph_attachment_id' => (string) ($payload['attachment_id'] ?? $item['id'] ?? ''),
            ];
        }

        return $attachments;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{type: string, url: string, name: ?string, mime_type: ?string}|null
     */
    protected function parseGraphAttachment(array $item): ?array
    {
        $mimeType = isset($item['mime_type']) ? (string) $item['mime_type'] : null;
        $name = isset($item['name']) ? (string) $item['name'] : null;

        if (isset($item['image_data']) && is_array($item['image_data'])) {
            $url = (string) ($item['image_data']['url'] ?? $item['image_data']['preview_url'] ?? '');

            if ($url !== '') {
                return [
                    'type' => 'image',
                    'url' => $url,
                    'name' => $name,
                    'mime_type' => $mimeType,
                ];
            }
        }

        if (isset($item['video_data']) && is_array($item['video_data'])) {
            $url = (string) ($item['video_data']['url'] ?? $item['video_data']['preview_url'] ?? '');

            if ($url !== '') {
                $mediaType = $this->looksLikeAudioAttachment($item, $mimeType, $name) ? 'audio' : 'video';

                return [
                    'type' => $mediaType,
                    'url' => $url,
                    'name' => $name,
                    'mime_type' => $mimeType,
                ];
            }
        }

        if (isset($item['audio_data']) && is_array($item['audio_data'])) {
            $url = (string) (
                $item['audio_data']['url']
                ?? $item['audio_data']['file_url']
                ?? $item['audio_data']['preview_url']
                ?? ''
            );
            $attachmentId = (string) ($item['id'] ?? '');

            if ($url !== '' || $attachmentId !== '') {
                return [
                    'type' => 'audio',
                    'url' => $url,
                    'name' => $name,
                    'mime_type' => $mimeType ?: 'audio/mp4',
                    'graph_attachment_id' => $attachmentId,
                ];
            }
        }

        $fileUrl = (string) ($item['file_url'] ?? $item['url'] ?? '');

        if ($fileUrl === '') {
            if ($this->looksLikeAudioAttachment($item, $mimeType, $name)) {
                return [
                    'type' => 'audio',
                    'url' => '',
                    'name' => $name,
                    'mime_type' => $mimeType,
                ];
            }

            return null;
        }

        return [
            'type' => $this->normalizeAttachmentType('', $mimeType),
            'url' => $fileUrl,
            'name' => $name,
            'mime_type' => $mimeType,
        ];
    }

    protected function normalizeAttachmentType(string $type, ?string $mimeType): string
    {
        $type = strtolower(trim($type));

        if (in_array($type, ['audio', 'image', 'video', 'file'], true)) {
            return $type;
        }

        if (str_contains($type, 'audio') || str_contains($type, 'voice')) {
            return 'audio';
        }

        $mimeType = strtolower((string) $mimeType);

        if (str_starts_with($mimeType, 'audio/')) {
            return 'audio';
        }

        if (str_starts_with($mimeType, 'image/')) {
            return 'image';
        }

        if (str_starts_with($mimeType, 'video/')) {
            return 'video';
        }

        return 'file';
    }

    /**
     * @param  array<string, mixed>  $item
     */
    protected function looksLikeAudioAttachment(array $item, ?string $mimeType, ?string $name): bool
    {
        if (str_starts_with(strtolower((string) $mimeType), 'audio/')) {
            return true;
        }

        $haystack = strtolower(implode(' ', array_filter([
            $name,
            (string) ($item['type'] ?? ''),
        ])));

        return str_contains($haystack, 'audio')
            || str_contains($haystack, 'voice')
            || str_contains($haystack, '.m4a')
            || str_contains($haystack, '.aac')
            || str_contains($haystack, '.mp3')
            || str_contains($haystack, '.wav');
    }
}
