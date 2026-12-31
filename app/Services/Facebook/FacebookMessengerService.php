<?php

namespace App\Services\Facebook;

use App\Enums\IntegrationProvider;
use App\Models\CompanyIntegration;
use App\Models\MessengerConversation;
use App\Models\MessengerMessage;
use App\Services\Instagram\InstagramMessengerService;
use App\Services\Meta\MetaAttachmentService;
use App\Services\Meta\MetaMessagingSupport;
use App\Services\Messenger\ChatDistributionService;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class FacebookMessengerService
{
    public function __construct(
        private InstagramMessengerService $attachments,
        private MetaAttachmentService $metaAttachments,
        private ChatDistributionService $chatDistribution,
    ) {}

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
            ->where('provider', IntegrationProvider::Facebook->value)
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
                ->where('provider', IntegrationProvider::Facebook->value)
                ->whereNotNull('api_token')
                ->first();

            if ($integration) {
                return $integration;
            }
        }

        return $this->integrationForCompany($companyId);
    }

    /**
     * @return array{api_token: string, metadata: array<string, mixed>}
     */
    public function connectAccountFromManualToken(string $accessToken): array
    {
        $accessToken = MetaMessagingSupport::normalizeAccessToken($accessToken);

        if (! str_starts_with($accessToken, 'EAA')) {
            throw new \RuntimeException(__('Для Facebook Messenger нужен Page Access Token (EAA...).'));
        }

        $response = MetaMessagingSupport::client($accessToken)->get(
            MetaMessagingSupport::graphUrl('me'),
            ['fields' => 'id,name'],
        );
        $response->throw();

        return [
            'api_token' => $accessToken,
            'metadata' => [
                'page_id' => (string) ($response->json('id') ?? ''),
                'page_name' => $response->json('name'),
                'auth_mode' => 'facebook_login',
                'connected_via' => 'manual',
            ],
        ];
    }

    public function refreshIntegrationMetadata(CompanyIntegration $integration): CompanyIntegration
    {
        $response = MetaMessagingSupport::client((string) $integration->api_token)->get(
            MetaMessagingSupport::graphUrl('me'),
            ['fields' => 'id,name'],
        );
        $response->throw();

        $metadata = array_merge($integration->metadata ?? [], [
            'page_id' => (string) ($response->json('id') ?? ''),
            'page_name' => $response->json('name'),
        ]);

        $integration->update([
            'metadata' => $metadata,
            'external_account_id' => CompanyIntegration::resolveExternalAccountId(
                IntegrationProvider::Facebook->value,
                $metadata,
            ),
        ]);

        return $integration->refresh();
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
        if (! ($integration->metadata['page_id'] ?? null)) {
            $integration = $this->refreshIntegrationMetadata($integration);
        }

        $pageId = (string) ($integration->metadata['page_id'] ?? '');
        if ($pageId === '') {
            return ['synced' => 0, 'errors' => [__('Не задан page_id Facebook.')]];
        }

        $since = $hours !== null
            ? $this->attachments->syncSinceFromHours($hours)
            : $this->attachments->syncSinceFromDays($days);
        $errors = [];
        $synced = 0;

        try {
            $response = MetaMessagingSupport::client((string) $integration->api_token)->get(
                MetaMessagingSupport::graphUrl("{$pageId}/conversations"),
                [
                    'platform' => 'messenger',
                    'fields' => 'id,updated_time,participants',
                    'since' => $since->timestamp,
                ],
            );

            $response->throw();

            $conversations = $response->json('data', []);

            if ($priorityExternalIds !== []) {
                $conversations = $this->attachments->orderConversationsForSync($conversations, $priorityExternalIds);
            }

            foreach ($conversations as $item) {
                if ($maxConversations !== null && $synced >= $maxConversations) {
                    break;
                }

                if (! $this->attachments->isConversationWithinSyncWindow($item, $since)) {
                    continue;
                }

                try {
                    $this->syncConversation($integration, $pageId, $item, $since);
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
     * @param  array<string, mixed>  $conversationData
     */
    protected function syncConversation(
        CompanyIntegration $integration,
        string $pageId,
        array $conversationData,
        ?Carbon $since = null,
    ): void {
        $participant = $this->resolveParticipant($conversationData, $pageId);
        if (! $participant) {
            return;
        }

        $conversation = MessengerConversation::query()->updateOrCreate(
            [
                'company_id' => $integration->company_id,
                'channel' => IntegrationProvider::Facebook->value,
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

        $messagesResponse = MetaMessagingSupport::client((string) $integration->api_token)->get(
            MetaMessagingSupport::graphUrl($externalId),
            ['fields' => $this->attachments->recentMessagesFields()],
        );

        $messagesResponse->throw();

        foreach ($messagesResponse->json('messages.data', []) as $messageData) {
            if ($since && ! $this->attachments->isMessageWithinSyncWindow($messageData, $since)) {
                continue;
            }

            $this->storeMessageFromApi($integration, $conversation, $pageId, $messageData);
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
    protected function resolveParticipant(array $conversationData, string $pageId): ?array
    {
        foreach ($conversationData['participants']['data'] ?? [] as $participant) {
            $id = (string) ($participant['id'] ?? '');
            if ($id !== '' && $id !== $pageId) {
                return [
                    'id' => $id,
                    'name' => $participant['name'] ?? null,
                    'username' => $participant['username'] ?? null,
                ];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $messageData
     */
    protected function storeMessageFromApi(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $pageId,
        array $messageData,
    ): ?MessengerMessage {
        $externalId = isset($messageData['id']) ? (string) $messageData['id'] : null;
        $attachments = $this->attachments->resolveAttachmentsForMessage($integration, $messageData);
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

                if (! $this->attachments->attachmentsHavePlayableMedia($existing->normalizedAttachments())) {
                    $resolved = $this->attachments->attachmentsHavePlayableMedia($attachments)
                        ? $attachments
                        : ($externalId ? $this->attachments->fetchMessageAttachmentsFromApi($integration, $externalId) : []);

                    if ($resolved !== []) {
                        $updates['attachments'] = $resolved;
                    }
                }

                if ($updates !== []) {
                    $existing->update($updates);
                }

                return null;
            }
        }

        $fromId = (string) ($messageData['from']['id'] ?? '');
        $direction = $fromId === $pageId ? 'outbound' : 'inbound';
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
        $pageId = (string) ($integration->metadata['page_id'] ?? '');
        if ($pageId === '') {
            $integration = $this->refreshIntegrationMetadata($integration);
            $pageId = (string) ($integration->metadata['page_id'] ?? '');
        }

        if ($pageId === '') {
            throw new \RuntimeException(__('Facebook не настроен: нет page_id.'));
        }

        $response = MetaMessagingSupport::client((string) $integration->api_token)->post(
            MetaMessagingSupport::graphUrl("{$pageId}/messages"),
            [
                'recipient' => ['id' => $conversation->participant_id],
                'message' => ['text' => $text],
                'messaging_type' => 'RESPONSE',
            ],
        );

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
        $pageId = (string) ($integration->metadata['page_id'] ?? '');
        if ($pageId === '') {
            $integration = $this->refreshIntegrationMetadata($integration);
            $pageId = (string) ($integration->metadata['page_id'] ?? '');
        }

        if ($pageId === '') {
            throw new \RuntimeException(__('Facebook не настроен: нет page_id.'));
        }

        $attachmentId = $this->metaAttachments->sendAudio(
            $integration,
            $filePath,
            $originalName,
            $mimeType,
            'facebook_login',
            $conversation->participant_id,
            $pageId,
            $pageId,
            false,
        );

        $storedPath = $this->attachments->storeLocalAudioCopy(
            $integration->company_id,
            $attachmentId['prepared_path'],
            $attachmentId['prepared_name'],
        );

        return MessengerMessage::query()->create([
            'company_id' => $integration->company_id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => 'outbound',
            'external_id' => $attachmentId['message_id'] !== '' ? $attachmentId['message_id'] : null,
            'body' => '',
            'attachments' => [[
                'type' => 'audio',
                'url' => '',
                'name' => $attachmentId['prepared_name'],
                'mime_type' => $attachmentId['prepared_mime'],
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
        $pageId = (string) ($integration->metadata['page_id'] ?? '');
        if ($pageId === '') {
            $integration = $this->refreshIntegrationMetadata($integration);
            $pageId = (string) ($integration->metadata['page_id'] ?? '');
        }

        if ($pageId === '') {
            throw new \RuntimeException(__('Facebook не настроен: нет page_id.'));
        }

        $result = $this->metaAttachments->sendImage(
            $integration,
            $filePath,
            $originalName,
            $mimeType,
            'facebook_login',
            $conversation->participant_id,
            $pageId,
            $pageId,
            false,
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

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handleWebhookPayload(array $payload): int
    {
        if (($payload['object'] ?? '') !== 'page') {
            return 0;
        }

        $processed = 0;

        foreach ($payload['entry'] ?? [] as $entry) {
            $pageId = (string) ($entry['id'] ?? '');
            $integration = $this->findIntegrationByPageId($pageId);
            if (! $integration) {
                continue;
            }

            foreach ($entry['messaging'] ?? [] as $event) {
                if ($this->processMessagingEvent($integration, $pageId, $event)) {
                    $processed++;
                }
            }
        }

        return $processed;
    }

    /**
     * @param  array<string, mixed>  $event
     */
    protected function processMessagingEvent(
        CompanyIntegration $integration,
        string $pageId,
        array $event,
    ): bool {
        if (($event['messaging_product'] ?? '') === 'instagram') {
            $instagramIntegration = CompanyIntegration::query()
                ->where('company_id', $integration->company_id)
                ->where('provider', IntegrationProvider::Instagram->value)
                ->whereNotNull('api_token')
                ->get()
                ->first(function (CompanyIntegration $row) use ($pageId) {
                    return (string) ($row->metadata['page_id'] ?? '') === $pageId
                        || (string) $row->external_account_id === $pageId;
                });

            if ($instagramIntegration) {
                $igAccountId = (string) (
                    $instagramIntegration->metadata['instagram_user_id']
                        ?? $instagramIntegration->external_account_id
                        ?? ''
                );

                return $this->attachments->processInstagramMessagingEvent(
                    $instagramIntegration,
                    $igAccountId,
                    $event,
                );
            }
        }

        $message = $event['message'] ?? null;
        if (! is_array($message) || ! isset($message['mid'])) {
            return false;
        }

        $senderId = (string) ($event['sender']['id'] ?? '');
        $recipientId = (string) ($event['recipient']['id'] ?? '');
        $customerId = $senderId === $pageId ? $recipientId : $senderId;

        if ($customerId === '' || $customerId === $pageId) {
            return false;
        }

        $conversation = MessengerConversation::query()->firstOrCreate(
            [
                'company_id' => $integration->company_id,
                'channel' => IntegrationProvider::Facebook->value,
                'company_integration_id' => $integration->id,
                'participant_id' => $customerId,
            ],
            [
                'participant_name' => null,
                'participant_username' => null,
            ],
        );

        $this->fillParticipantProfileIfMissing(
            $integration,
            $conversation,
            (string) ($message['mid'] ?? ''),
        );

        $this->chatDistribution->assignIfNew($conversation);

        $externalId = (string) $message['mid'];
        if (
            MessengerMessage::query()
                ->where('messenger_conversation_id', $conversation->id)
                ->where('external_id', $externalId)
                ->exists()
        ) {
            return false;
        }

        $direction = $senderId === $pageId ? 'outbound' : 'inbound';
        $sentAt = isset($event['timestamp'])
            ? Carbon::createFromTimestampMs((int) $event['timestamp'])
            : now();

        if ($conversation->skipsRestoredMessage($sentAt)) {
            return false;
        }

        $attachments = $this->attachments->resolveWebhookAttachments($integration, $message);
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

        MessengerMessage::query()->create([
            'company_id' => $integration->company_id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => $direction,
            'external_id' => $externalId,
            'body' => $body,
            'attachments' => $attachments !== [] ? $attachments : null,
            'status' => $direction === 'outbound' ? 'sent' : 'received',
            'sent_at' => $sentAt,
        ]);

        $conversation->update(['last_message_at' => $sentAt]);

        return true;
    }

    protected function fillParticipantProfileIfMissing(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $messageId = '',
    ): void {
        if (filled($conversation->participant_name)) {
            return;
        }

        $profile = $this->fetchParticipantProfile(
            $integration,
            (string) $conversation->participant_id,
            $messageId,
        );

        if ($profile === null || blank($profile['name'] ?? null)) {
            return;
        }

        $conversation->update([
            'participant_name' => $profile['name'],
        ]);
    }

    /**
     * @return array{name: ?string}|null
     */
    protected function fetchParticipantProfile(
        CompanyIntegration $integration,
        string $participantId,
        string $messageId = '',
    ): ?array {
        if ($participantId === '' || blank($integration->api_token)) {
            return null;
        }

        $token = (string) $integration->api_token;

        try {
            $response = MetaMessagingSupport::client($token)->get(
                MetaMessagingSupport::graphUrl($participantId),
                ['fields' => 'name,first_name,last_name'],
            );

            if ($response->successful()) {
                $name = $this->buildFacebookDisplayName($response->json() ?? []);
                if ($name !== null) {
                    return ['name' => $name];
                }
            } else {
                Log::info('Facebook participant profile fetch failed', [
                    'participant_id' => $participantId,
                    'status' => $response->status(),
                    'body' => $response->json(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::info('Facebook participant profile fetch error', [
                'participant_id' => $participantId,
                'error' => $e->getMessage(),
            ]);
        }

        if ($messageId === '') {
            return null;
        }

        try {
            $response = MetaMessagingSupport::client($token)->get(
                MetaMessagingSupport::graphUrl($messageId),
                ['fields' => 'from'],
            );

            if ($response->failed()) {
                Log::info('Facebook message sender profile fetch failed', [
                    'message_id' => $messageId,
                    'status' => $response->status(),
                    'body' => $response->json(),
                ]);

                return null;
            }

            $from = $response->json('from');
            if (! is_array($from)) {
                return null;
            }

            $name = $this->buildFacebookDisplayName($from);

            return $name !== null ? ['name' => $name] : null;
        } catch (\Throwable $e) {
            Log::info('Facebook message sender profile fetch error', [
                'message_id' => $messageId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function buildFacebookDisplayName(array $data): ?string
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name !== '') {
            return $name;
        }

        $parts = array_filter([
            trim((string) ($data['first_name'] ?? '')),
            trim((string) ($data['last_name'] ?? '')),
        ]);

        if ($parts === []) {
            return null;
        }

        return implode(' ', $parts);
    }

    protected function findIntegrationByPageId(string $pageId): ?CompanyIntegration
    {
        if ($pageId === '') {
            return null;
        }

        $byExternal = CompanyIntegration::query()
            ->where('provider', IntegrationProvider::Facebook->value)
            ->where('external_account_id', $pageId)
            ->whereNotNull('api_token')
            ->first();

        if ($byExternal) {
            return $byExternal;
        }

        return CompanyIntegration::query()
            ->where('provider', IntegrationProvider::Facebook->value)
            ->whereNotNull('api_token')
            ->get()
            ->first(fn (CompanyIntegration $integration) => (string) ($integration->metadata['page_id'] ?? '') === $pageId);
    }

    protected function formatApiError(RequestException $e): string
    {
        return MetaMessagingSupport::formatGraphError(
            $e->response?->json(),
            $e->getMessage(),
        );
    }
}
