<?php

namespace App\Http\Controllers;

use App\Actions\CreateDefaultPipelineForCompany;
use App\Enums\IntegrationProvider;
use App\Models\Company;
use App\Models\CompanyIntegration;
use App\Models\InstagramComment;
use App\Models\InstagramMedia;
use App\Models\MessengerConversation;
use App\Models\MessengerMessage;
use App\Models\MessengerQuickReply;
use App\Models\Pipeline;
use App\Models\Stage;
use App\Models\User;
use App\Services\ChatGpt\ChatGptService;
use App\Services\Client\ClientFieldService;
use App\Services\Deal\DealStageService;
use App\Services\Facebook\FacebookMessengerService;
use App\Services\Google\GoogleContactsService;
use App\Services\Instagram\InstagramMessengerService;
use App\Services\Messenger\ChatDistributionService;
use App\Services\Messenger\MessengerFunnelService;
use App\Services\Messenger\MessengerSyncService;
use App\Services\Messenger\MessengerUnreadService;
use App\Services\Meta\ConversationReplyWindow;
use App\Services\Meta\MetaAttachmentService;
use App\Services\Meta\MetaMessagingSupport;
use App\Services\Shop\ShopIntegrationService;
use App\Services\Telegram\TelegramMessengerService;
use App\Services\Wappi\WappiMessengerService;
use App\Services\WappiErfox\WappiErfoxMessengerService;
use App\Services\Whatsapp\WhatsappCloudService;
use App\Services\Whatsapp\WhatsappRoutingService;
use App\Support\CompanyKnowledge;
use Carbon\Carbon;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MessengerController extends Controller
{
    public function __construct(
        private InstagramMessengerService $instagram,
        private FacebookMessengerService $facebook,
        private WappiMessengerService $wappi,
        private WappiErfoxMessengerService $wappiErfox,
        private WhatsappCloudService $whatsapp,
        private TelegramMessengerService $telegram,
        private ChatGptService $chatGpt,
        private MetaAttachmentService $metaAttachments,
        private MessengerSyncService $messengerSync,
        private MessengerUnreadService $unread,
        private ClientFieldService $clientFields,
        private MessengerFunnelService $messengerFunnel,
        private DealStageService $dealStages,
        private ChatDistributionService $chatDistribution,
        private ShopIntegrationService $shop,
        private GoogleContactsService $googleContacts,
        private WhatsappRoutingService $whatsappRouting,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;

        CreateDefaultPipelineForCompany::ensure(Company::query()->findOrFail($companyId));

        $instagramIntegration = $this->instagram->integrationForCompany($companyId);
        $facebookIntegration = $this->facebook->integrationForCompany($companyId);
        $wappiIntegration = $this->wappi->integrationForCompany($companyId);
        if ($wappiIntegration) {
            $this->wappi->ensureWebhookTypes($wappiIntegration);
        }
        $wappiErfoxIntegration = $this->wappiErfox->integrationForCompany($companyId);
        $telegramIntegration = $this->telegram->integrationForCompany($companyId);
        $whatsappIntegration = $this->whatsapp->integrationForCompany($companyId);
        $chatGptIntegration = $this->chatGpt->integrationForCompany($companyId);

        $filterPipelines = Pipeline::query()
            ->where('company_id', $companyId)
            ->with(['stages' => fn ($q) => $q->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Pipeline $pipeline) => [
                'id' => $pipeline->id,
                'name' => $pipeline->name,
                'color' => $pipeline->color,
                'icon' => $pipeline->icon,
                'is_default' => $pipeline->is_default,
                'stages' => $pipeline->stages->map(fn (Stage $stage) => [
                    'id' => $stage->id,
                    'name' => $stage->name,
                    'color' => $stage->color,
                ])->values(),
            ]);

        $quickReplies = MessengerQuickReply::query()
            ->where('company_id', $companyId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (MessengerQuickReply $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'type' => $item->type,
                'body' => $item->body,
                'attachment_url' => $item->attachment_path
                    ? route('messenger.quick-replies.attachment', $item)
                    : null,
            ]);

        $messengerField = $this->clientFields->messengerFieldDefinition($companyId);

        $selectedId = $request->query('conversation');
        $selectedConversation = null;
        $messages = [];
        $linkedClient = null;
        $funnelDeal = null;

        $fieldDefinitions = $this->clientFields->definitionsForCompany($companyId)
            ->map(fn ($field) => [
                'id' => $field->id,
                'key' => $field->key,
                'label' => $field->label,
                'type' => $field->type,
                'options' => $field->options ?? [],
                'is_required' => $field->is_required,
                'show_in_messenger' => $field->show_in_messenger,
            ])
            ->values()
            ->all();

        if ($selectedId) {
            $detail = $this->conversationDetailPayload(
                $user,
                $companyId,
                (int) $selectedId,
                $messengerField,
                $wappiIntegration,
                null,
                false,
            );

            if ($detail !== null) {
                $selectedConversation = $detail['conversation'];
                $messages = $detail['messages'];
                $linkedClient = $detail['linkedClient'];
                $funnelDeal = $detail['funnelDeal'];
            }
        }

        return Inertia::render('Messenger/Index', [
            'instagramConnected' => $instagramIntegration !== null,
            'facebookConnected' => $facebookIntegration !== null,
            'wappiConnected' => $this->whatsappRouting->chatChannel($companyId) === IntegrationProvider::Wappi->value,
            'wappiErfoxConnected' => $this->whatsappRouting->chatChannel($companyId) === IntegrationProvider::WappiErfox->value,
            'whatsappConnected' => $this->whatsappRouting->chatChannel($companyId) === IntegrationProvider::Whatsapp->value,
            'telegramConnected' => $telegramIntegration !== null,
            'chatGptConnected' => $chatGptIntegration !== null,
            'instagramAccount' => $instagramIntegration ? [
                'username' => $instagramIntegration->metadata['username'] ?? null,
                'name' => $instagramIntegration->metadata['name'] ?? null,
                'page_name' => $instagramIntegration->metadata['page_name'] ?? null,
            ] : null,
            'facebookAccount' => $facebookIntegration ? [
                'page_name' => $facebookIntegration->metadata['page_name'] ?? null,
                'page_id' => $facebookIntegration->metadata['page_id'] ?? null,
            ] : null,
            'wappiAccount' => $wappiIntegration ? [
                'profile_name' => $wappiIntegration->metadata['profile_name'] ?? null,
                'profile_phone' => $wappiIntegration->metadata['profile_phone'] ?? null,
                'profile_id' => $wappiIntegration->metadata['profile_id'] ?? null,
            ] : null,
            'telegramAccount' => $telegramIntegration ? [
                'bot_name' => $telegramIntegration->metadata['bot_name'] ?? null,
                'bot_username' => $telegramIntegration->metadata['bot_username'] ?? null,
            ] : null,
            'conversations' => [],
            'filterPipelines' => $filterPipelines,
            'selectedConversation' => $selectedConversation,
            'messages' => $messages,
            'quickReplies' => $quickReplies,
            'clientFieldDefinitions' => $fieldDefinitions,
            'messengerFieldKey' => $messengerField?->key,
            'linkedClient' => $linkedClient,
            'funnelDeal' => $funnelDeal,
            'shopConnected' => $this->shop->isConnected($companyId),
            'canReassignChats' => $this->chatDistribution->userCanReassignConversations($user),
            'assignableManagers' => $this->chatDistribution->userCanReassignConversations($user)
                ? $this->chatDistribution->assignableUsers($companyId)
                    ->map(fn (User $agent) => [
                        'id' => $agent->id,
                        'name' => $agent->name,
                    ])
                    ->values()
                    ->all()
                : [],
            'webhookUrl' => url('/webhooks/meta'),
            'wappiWebhookUrl' => route('webhooks.wappi.handle'),
        ]);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'unread_count' => $this->unread->totalUnreadForCompany((int) $user->company_id, $user),
        ]);
    }

    public function listConversations(Request $request): JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        $perPage = min(80, max(20, (int) $request->query('per_page', 40)));

        $instagramIntegration = $this->instagram->integrationForCompany($companyId);
        $facebookIntegration = $this->facebook->integrationForCompany($companyId);
        $wappiIntegration = $this->wappi->integrationForCompany($companyId);
        $wappiErfoxIntegration = $this->wappiErfox->integrationForCompany($companyId);
        $telegramIntegration = $this->telegram->integrationForCompany($companyId);
        $whatsappIntegration = $this->whatsapp->integrationForCompany($companyId);
        $channels = $this->whatsappRouting->messengerChannels($companyId, [
            $instagramIntegration ? IntegrationProvider::Instagram->value : null,
            $facebookIntegration ? IntegrationProvider::Facebook->value : null,
            $telegramIntegration ? IntegrationProvider::Telegram->value : null,
        ]);

        $messengerField = $this->clientFields->messengerFieldDefinition($companyId);
        $wappiOwnPhone = $this->wappi->ownProfilePhone($wappiIntegration);

        $archivedOnly = $request->boolean('archived');

        $paginator = MessengerConversation::query()
            ->where('company_id', $companyId)
            ->when($channels !== [], fn ($q) => $q->whereIn('channel', $channels))
            ->tap(fn ($q) => $this->chatDistribution->scopeVisibleTo($q, $user))
            ->when(
                $archivedOnly,
                fn ($q) => $q->whereNotNull('archived_at'),
                fn ($q) => $q->whereNull('archived_at'),
            )
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->with([
                'assignee:id,name',
                'client.deals' => fn ($q) => $q
                    ->with(['pipeline', 'stage'])
                    ->orderByDesc('id')
                    ->limit(1),
            ])
            ->paginate($perPage);

        $unread = $this->unreadCountsForPage($paginator->getCollection());
        $conversations = $paginator->getCollection()
            ->map(fn (MessengerConversation $conversation) => $this->serializeConversation(
                $conversation,
                $messengerField,
                $wappiOwnPhone,
                $unread[$conversation->id] ?? 0,
            ))
            ->values();

        $archivedCountQuery = MessengerConversation::query()
            ->where('company_id', $companyId)
            ->when($channels !== [], fn ($q) => $q->whereIn('channel', $channels))
            ->tap(fn ($q) => $this->chatDistribution->scopeVisibleTo($q, $user))
            ->whereNotNull('archived_at');

        return response()->json([
            'conversations' => $conversations,
            'page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'total' => $paginator->total(),
            'archived_count' => $archivedCountQuery->count(),
        ]);
    }

    public function showConversation(Request $request, MessengerConversation $conversation): JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;

        if ((int) $conversation->company_id !== $companyId) {
            abort(404);
        }

        if (! $this->chatDistribution->userCanViewConversation($user, $conversation)) {
            abort(403);
        }

        abort_unless($this->whatsappRouting->conversationAllowedInChat($conversation), 404);

        if ((int) $request->integer('page', 1) === 1) {
            $this->refreshWappiThread($conversation);
        }

        $perPage = min(200, max(40, (int) $request->integer('per_page', 100)));
        $total = $conversation->messages()->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($lastPage, max(1, (int) $request->integer('page', 1)));

        $messages = $conversation->messages()
            ->orderBy('sent_at')
            ->orderBy('id')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn (MessengerMessage $m) => $this->serializeMessage($m, $conversation->channel))
            ->values()
            ->all();

        if ($page > 1) {
            return response()->json([
                'messages' => $messages,
                'messages_page' => $page,
                'messages_last_page' => $lastPage,
                'messages_total' => $total,
            ]);
        }

        $messengerField = $this->clientFields->messengerFieldDefinition($companyId);
        $wappiIntegration = $this->wappi->integrationForCompany($companyId);

        $detail = $this->conversationDetailPayload(
            $user,
            $companyId,
            (int) $conversation->id,
            $messengerField,
            $wappiIntegration,
            $conversation,
            false,
        );

        if ($detail === null) {
            abort(404);
        }

        return response()->json([
            'conversation' => $detail['conversation'],
            'messages' => $messages,
            'messages_page' => $page,
            'messages_last_page' => $lastPage,
            'messages_total' => $total,
            'linkedClient' => $detail['linkedClient'],
            'funnelDeal' => $detail['funnelDeal'],
            'unread_count' => $this->unread->totalUnreadForCompany($companyId, $user),
        ]);
    }

    public function updates(Request $request): JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;

        $validated = $request->validate([
            'since' => ['required', 'date'],
            'conversation_id' => ['nullable', 'integer'],
            'after_message_id' => ['nullable', 'integer', 'min:0'],
        ]);

        $since = Carbon::parse($validated['since']);
        $serverTime = now()->toIso8601String();
        $messengerField = $this->clientFields->messengerFieldDefinition($companyId);

        $instagramIntegration = $this->instagram->integrationForCompany($companyId);
        $facebookIntegration = $this->facebook->integrationForCompany($companyId);
        $wappiIntegration = $this->wappi->integrationForCompany($companyId);
        $wappiErfoxIntegration = $this->wappiErfox->integrationForCompany($companyId);
        $telegramIntegration = $this->telegram->integrationForCompany($companyId);
        $whatsappIntegration = $this->whatsapp->integrationForCompany($companyId);
        $wappiOwnPhone = $this->wappi->ownProfilePhone($wappiIntegration);

        $channels = $this->whatsappRouting->messengerChannels($companyId, [
            $instagramIntegration ? IntegrationProvider::Instagram->value : null,
            $facebookIntegration ? IntegrationProvider::Facebook->value : null,
            $telegramIntegration ? IntegrationProvider::Telegram->value : null,
        ]);

        $conversationRows = MessengerConversation::query()
            ->where('company_id', $companyId)
            ->when($channels !== [], fn ($q) => $q->whereIn('channel', $channels))
            ->tap(fn ($q) => $this->chatDistribution->scopeVisibleTo($q, $user))
            ->where(function ($query) use ($since) {
                $query->where('last_message_at', '>', $since)
                    ->orWhere('updated_at', '>', $since)
                    ->orWhere('created_at', '>', $since);
            })
            ->with([
                'assignee:id,name',
                'client.deals' => fn ($q) => $q
                    ->with(['pipeline', 'stage'])
                    ->orderByDesc('id')
                    ->limit(1),
            ])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (MessengerConversation $c) => $this->serializeConversation($c, $messengerField, $wappiOwnPhone))
            ->values();

        $messages = [];
        $conversationId = isset($validated['conversation_id']) ? (int) $validated['conversation_id'] : null;

        if ($conversationId) {
            $conversation = MessengerConversation::query()
                ->where('company_id', $companyId)
                ->whereKey($conversationId)
                ->first();

            if ($conversation && $this->chatDistribution->userCanViewConversation($user, $conversation)) {
                $this->refreshWappiThread($conversation);

                $afterMessageId = (int) ($validated['after_message_id'] ?? 0);

                $messageModels = $conversation->messages()
                    ->where(function ($query) use ($afterMessageId, $since) {
                        $query->where('id', '>', $afterMessageId)
                            ->orWhere('updated_at', '>', $since);
                    })
                    ->orderBy('sent_at')
                    ->orderBy('id')
                    ->get();

                $messages = $messageModels
                    ->map(fn (MessengerMessage $m) => $this->serializeMessage($m, $conversation->channel))
                    ->values()
                    ->all();

                $hasNewInbound = $messageModels->contains(
                    fn (MessengerMessage $m) => $m->direction === 'inbound' && $m->id > $afterMessageId,
                );

                if ($hasNewInbound) {
                    $this->unread->markConversationRead($conversation);
                }
            }
        }

        $archivedCount = MessengerConversation::query()
            ->where('company_id', $companyId)
            ->when($channels !== [], fn ($q) => $q->whereIn('channel', $channels))
            ->tap(fn ($q) => $this->chatDistribution->scopeVisibleTo($q, $user))
            ->whereNotNull('archived_at')
            ->count();

        return response()->json([
            'server_time' => $serverTime,
            'conversations' => $conversationRows,
            'revoked_conversation_ids' => $this->revokedConversationIds($user, $companyId, $since),
            'messages' => $messages,
            'unread_count' => $this->unread->totalUnreadForCompany($companyId, $user),
            'archived_count' => $archivedCount,
        ]);
    }

    private function refreshWappiThread(MessengerConversation $conversation): void
    {
        if ($conversation->channel === IntegrationProvider::WappiErfox->value) {
            $integration = $this->wappiErfox->integrationForCompany((int) $conversation->company_id);
            if (! $integration || ! Cache::add('wappi-erfox-pull:'.$conversation->id, 1, 15)) {
                return;
            }

            try {
                $this->wappiErfox->pullConversationMessages($integration, $conversation);
                $conversation->refresh();
            } catch (\Throwable $e) {
                Log::warning('Wappi Erfox history pull failed', [
                    'conversation_id' => $conversation->id,
                    'message' => $e->getMessage(),
                ]);
            }

            return;
        }

        if ($conversation->channel !== IntegrationProvider::Wappi->value) {
            return;
        }

        $integration = $this->wappi->integrationForCompany((int) $conversation->company_id);
        if (! $integration || ! Cache::add('wappi-pull:'.$conversation->id, 1, 15)) {
            return;
        }

        try {
            $this->wappi->pullConversationMessages($integration, $conversation);
            $conversation->refresh();
        } catch (\Throwable $e) {
            Log::warning('Wappi history pull failed', [
                'conversation_id' => $conversation->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Chats that left this user's list because they were handed to someone else.
     *
     * @return list<int>
     */
    private function revokedConversationIds(User $user, int $companyId, Carbon $since): array
    {
        if ($this->chatDistribution->userCanReassignConversations($user)) {
            return [];
        }

        return MessengerConversation::query()
            ->where('company_id', $companyId)
            ->where('updated_at', '>', $since)
            ->whereNotNull('assigned_user_id')
            ->where('assigned_user_id', '!=', $user->id)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function reassign(Request $request, MessengerConversation $conversation): JsonResponse
    {
        $user = $request->user();
        abort_unless((int) $conversation->company_id === (int) $user->company_id, 403);
        abort_unless($this->chatDistribution->userCanReassignConversations($user), 403);

        $validated = $request->validate([
            'assigned_user_id' => ['required', 'integer'],
        ]);

        $target = User::query()
            ->where('company_id', $user->company_id)
            ->whereKey((int) $validated['assigned_user_id'])
            ->whereNull('dismissed_at')
            ->first();

        if (! $target || ! $this->chatDistribution->userCanHandleMessenger($target)) {
            return response()->json([
                'message' => __('Этого сотрудника нельзя назначить на чат.'),
            ], 422);
        }

        $conversation->update(['assigned_user_id' => $target->id]);
        $conversation->load('assignee:id,name');

        return response()->json([
            'conversation' => [
                'id' => $conversation->id,
                'assigned_user_id' => $conversation->assigned_user_id,
                'assigned_user_name' => $conversation->assignee?->name,
            ],
        ]);
    }

    public function updateReceiptPreference(Request $request, MessengerConversation $conversation): JsonResponse
    {
        $user = $request->user();
        abort_unless((int) $conversation->company_id === (int) $user->company_id, 403);
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);

        $validated = $request->validate([
            'send_receipt' => ['required', 'boolean'],
        ]);

        $conversation->update([
            'send_receipt' => (bool) $validated['send_receipt'],
        ]);

        return response()->json([
            'conversation' => [
                'id' => $conversation->id,
                'send_receipt' => (bool) $conversation->send_receipt,
            ],
        ]);
    }

    public function improveWithAi(Request $request): JsonResponse
    {
        $companyId = (int) $request->user()->company_id;

        $validated = $request->validate([
            'body' => 'required|string|max:5000',
        ]);

        $integration = $this->chatGpt->integrationForCompany($companyId);
        if (! $integration) {
            return response()->json([
                'message' => __('Подключите ChatGPT в разделе «Интеграции».'),
            ], 422);
        }

        $company = Company::query()->find($companyId);

        try {
            $improved = $this->chatGpt->improveMessage(
                $integration,
                $validated['body'],
                $company ? CompanyKnowledge::prompt($company) : null,
            );
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'body' => $improved,
        ]);
    }

    public function suggestReply(Request $request, MessengerConversation $conversation): JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless((int) $conversation->company_id === $companyId, 403);
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);
        abort_unless($this->whatsappRouting->conversationAllowedInChat($conversation), 404);

        $validated = $request->validate([
            'draft' => 'nullable|string|max:5000',
        ]);

        $integration = $this->chatGpt->integrationForCompany($companyId);
        if (! $integration) {
            return response()->json([
                'message' => __('Подключите ChatGPT в разделе «Интеграции».'),
            ], 422);
        }

        $company = Company::query()->find($companyId);
        $conversation->loadMissing('client');
        $clientName = trim((string) ($conversation->client?->name ?: $conversation->participant_name));

        try {
            $reply = $this->chatGpt->suggestReply(
                $integration,
                $this->conversationTranscript($conversation),
                $company ? CompanyKnowledge::prompt($company) : null,
                $clientName !== '' ? $clientName : null,
                $validated['draft'] ?? null,
            );
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'body' => $reply,
        ]);
    }

    protected function conversationTranscript(MessengerConversation $conversation): string
    {
        $messages = $conversation->messages()
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->reverse()
            ->values();

        $lines = [];
        foreach ($messages as $message) {
            if ($conversation->skipsRestoredMessage($message->sent_at ?? $message->created_at)) {
                continue;
            }

            $text = trim($message->previewLabel());
            if ($text === '') {
                continue;
            }

            if (mb_strlen($text) > 500) {
                $text = mb_substr($text, 0, 500).'…';
            }

            $speaker = $message->direction === 'outbound' ? 'Менеджер' : 'Клиент';
            $lines[] = $speaker.': '.$text;
        }

        $transcript = implode("\n", $lines);
        if (mb_strlen($transcript) > 8000) {
            $transcript = mb_substr($transcript, -8000);
        }

        return $transcript;
    }

    public function attachment(Request $request, MessengerMessage $message, int $index): BinaryFileResponse|StreamedResponse
    {
        $companyId = (int) $request->user()->company_id;
        abort_unless($message->company_id === $companyId, 403);

        $conversation = $message->conversation()->firstOrFail();

        if (in_array($conversation->channel, [IntegrationProvider::Wappi->value, IntegrationProvider::WappiErfox->value], true)) {
            $attachment = $message->normalizedAttachments()[$index] ?? null;

            if (! is_array($attachment)) {
                abort(404);
            }

            $storagePath = (string) ($attachment['storage_path'] ?? '');
            if ($storagePath !== '') {
                $localPath = $this->metaAttachments->resolveLocalStoragePath($storagePath);

                if ($localPath) {
                    return response()->file($localPath, [
                        'Content-Type' => $attachment['mime_type']
                            ?? $this->metaAttachments->mimeTypeForPath($localPath, 'audio/ogg'),
                        'Cache-Control' => 'private, max-age=3600',
                        'Accept-Ranges' => 'bytes',
                    ]);
                }
            }

            $remoteUrl = (string) ($attachment['url'] ?? '');

            if ($remoteUrl !== '' && str_starts_with($remoteUrl, 'http')) {
                return $this->metaAttachments->streamRemoteUrl($remoteUrl, []);
            }

            $integration = $conversation->channel === IntegrationProvider::WappiErfox->value
                ? $this->wappiErfox->integrationForCompany($companyId)
                : $this->wappi->integrationForCompany($companyId);
            if ($integration) {
                $stored = $conversation->channel === IntegrationProvider::WappiErfox->value
                    ? $this->wappiErfox->fetchAndStoreMessageMedia($integration, $message, $index)
                    : $this->wappi->fetchAndStoreMessageMedia($integration, $message, $index);
                $message->refresh();
                $attachment = $message->normalizedAttachments()[$index] ?? $attachment;
                $localPath = is_string($stored)
                    ? $this->metaAttachments->resolveLocalStoragePath($stored)
                    : null;

                if ($localPath) {
                    return response()->file($localPath, [
                        'Content-Type' => $attachment['mime_type']
                            ?? $this->metaAttachments->mimeTypeForPath($localPath, 'image/jpeg'),
                        'Cache-Control' => 'private, max-age=3600',
                        'Accept-Ranges' => 'bytes',
                    ]);
                }
            }

            abort(404);
        }

        if ($conversation->channel === IntegrationProvider::Telegram->value) {
            $attachment = $message->normalizedAttachments()[$index] ?? null;

            if (! is_array($attachment)) {
                abort(404);
            }

            $storagePath = (string) ($attachment['storage_path'] ?? '');
            if ($storagePath !== '') {
                $localPath = $this->metaAttachments->resolveLocalStoragePath($storagePath);

                if ($localPath) {
                    return response()->file($localPath, [
                        'Content-Type' => $attachment['mime_type']
                            ?? $this->metaAttachments->mimeTypeForPath($localPath),
                        'Cache-Control' => 'private, max-age=3600',
                        'Accept-Ranges' => 'bytes',
                    ]);
                }
            }

            abort(404);
        }

        if ($conversation->channel === IntegrationProvider::Whatsapp->value) {
            $attachment = $message->normalizedAttachments()[$index] ?? null;

            if (! is_array($attachment)) {
                abort(404);
            }

            $storagePath = (string) ($attachment['storage_path'] ?? '');
            $localPath = $storagePath !== ''
                ? $this->metaAttachments->resolveLocalStoragePath($storagePath)
                : null;

            if ($localPath === null) {
                $integration = $this->whatsapp->integrationForConversation($conversation, $companyId);
                if ($integration) {
                    $stored = $this->whatsapp->fetchAndStoreMessageMedia($integration, $message, $index);
                    $message->refresh();
                    $attachment = $message->normalizedAttachments()[$index] ?? $attachment;
                    $localPath = is_string($stored)
                        ? $this->metaAttachments->resolveLocalStoragePath($stored)
                        : null;
                }
            }

            if ($localPath) {
                $mime = (string) ($attachment['mime_type'] ?? '');
                if ($mime === '') {
                    $detected = mime_content_type($localPath);
                    $mime = is_string($detected) && $detected !== '' ? $detected : 'application/octet-stream';
                }

                return response()->file($localPath, [
                    'Content-Type' => $mime,
                    'Cache-Control' => 'private, max-age=3600',
                    'Accept-Ranges' => 'bytes',
                ]);
            }

            abort(404);
        }

        $integration = $this->integrationForConversation($companyId, $conversation);

        $source = $this->instagram->resolveAttachmentPlayback($integration, $message, $index);

        if ($source['type'] === 'local') {
            return response()->file($source['path'], [
                'Content-Type' => $source['mime_type'] ?? 'audio/mp4',
                'Cache-Control' => 'private, max-age=3600',
                'Accept-Ranges' => 'bytes',
            ]);
        }

        return $this->metaAttachments->streamRemoteUrl(
            (string) $source['url'],
            $source['tokens'] ?? $this->instagram->mediaFetchTokens($integration),
        );
    }

    public function sync(Request $request): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;

        $instagramIntegration = $this->instagram->integrationForCompany($companyId);
        $facebookIntegration = $this->facebook->integrationForCompany($companyId);
        $wappiIntegration = $this->wappi->integrationForCompany($companyId);
        $wappiErfoxIntegration = $this->wappiErfox->integrationForCompany($companyId);
        $telegramIntegration = $this->telegram->integrationForCompany($companyId);

        if (! $instagramIntegration && ! $facebookIntegration && ! $wappiIntegration && ! $wappiErfoxIntegration && ! $telegramIntegration) {
            return redirect()
                ->route('integrations.index')
                ->withErrors(['sync' => __('Подключите Instagram, Facebook, WhatsApp или Telegram в разделе «Интеграции».')]);
        }

        set_time_limit(120);

        try {
            $result = $this->messengerSync->syncQuickForCompany($companyId);

            if ($result['errors'] !== []) {
                return back()->withErrors([
                    'sync' => implode(' ', $result['errors']),
                ]);
            }

            return back()->with(
                'success',
                __('Обновлено: :count диалогов', ['count' => $result['synced']]),
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['sync' => $e->getMessage()]);
        }
    }

    public function clearAll(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            $user->company_role === 'owner' || $user->is_platform_admin,
            403,
        );

        $companyId = (int) $user->company_id;
        [$deletedChats, $deletedComments, $deletedMedia, $deletedIntegrations] = DB::transaction(function () use ($companyId) {
            $deletedChats = MessengerConversation::query()
                ->where('company_id', $companyId)
                ->delete();

            InstagramComment::query()
                ->where('company_id', $companyId)
                ->whereNotNull('parent_id')
                ->update(['parent_id' => null]);

            $deletedComments = InstagramComment::query()
                ->where('company_id', $companyId)
                ->delete();

            $deletedMedia = InstagramMedia::query()
                ->where('company_id', $companyId)
                ->delete();

            $deletedIntegrations = CompanyIntegration::query()
                ->where('company_id', $companyId)
                ->delete();

            return [$deletedChats, $deletedComments, $deletedMedia, $deletedIntegrations];
        });

        return redirect()
            ->route('integrations.index')
            ->with('success', __('Удалено диалогов: :chats, комментариев: :comments, публикаций: :media, интеграций: :integrations. Клиенты и продажи сохранены.', [
                'chats' => $deletedChats,
                'comments' => $deletedComments,
                'media' => $deletedMedia,
                'integrations' => $deletedIntegrations,
            ]));
    }

    public function saveClient(Request $request, MessengerConversation $conversation): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        abort_unless($conversation->company_id === $companyId, 403);

        $definitions = $this->clientFields->definitionsForCompany($companyId);

        if ($definitions->isEmpty()) {
            return back()->withErrors([
                'client' => __('Сначала добавьте поля в разделе «Данные клиента».'),
            ]);
        }

        $validated = $request->validate([
            'fields' => 'required|array',
            ...$this->clientFields->validationRulesForCompany($companyId),
        ]);

        $normalized = $this->clientFields->normalizeSubmittedFields(
            $companyId,
            $validated['fields'] ?? [],
        );

        $client = $this->clientFields->upsertClientFromConversation($conversation, $normalized);
        $this->messengerFunnel->ensureClientAndDeal($conversation->fresh());

        $freshClient = $client->fresh();
        $googleSync = $this->googleContacts->syncClientWithResult($freshClient);

        $message = __('Данные клиента сохранены.');
        if ($googleSync['ok']) {
            $message .= ' '.__('Google Contacts: готово (:name, :phone).', [
                'name' => $freshClient->name,
                'phone' => $freshClient->phone,
            ]);

            return redirect()
                ->route('messenger.index', ['conversation' => $conversation->id])
                ->with('success', $message);
        }

        $googleMessage = $googleSync['skipped']
            ? $googleSync['message']
            : __('CRM сохранил, но Google Contacts ошибка: :msg', [
                'msg' => $googleSync['message'],
            ]);

        return redirect()
            ->route('messenger.index', ['conversation' => $conversation->id])
            ->with('success', $message)
            ->with('warning', $googleMessage);
    }

    public function markUnread(Request $request, MessengerConversation $conversation): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless($conversation->company_id === $companyId, 403);
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);

        $unreadCount = $this->unread->markConversationUnread($conversation);

        if ($request->expectsJson() || $request->wantsJson() || $request->ajax()) {
            return response()->json([
                'conversation_id' => $conversation->id,
                'unread_count' => $unreadCount,
            ]);
        }

        return redirect()
            ->route('messenger.index')
            ->with('success', __('Чат отмечен как непрочитанный.'));
    }

    public function clearConversationMessages(Request $request, MessengerConversation $conversation): JsonResponse
    {
        $this->authorizeMessengerConversation($request, $conversation);

        MessengerMessage::query()
            ->where('messenger_conversation_id', $conversation->id)
            ->orderBy('id')
            ->chunkById(100, function ($messages) {
                foreach ($messages as $message) {
                    $this->deleteStoredAttachments($message);
                    $message->delete();
                }
            });

        $conversation->update([
            'messages_cleared_at' => now(),
            'last_message_at' => null,
            'last_read_at' => now(),
            'is_marked_unread' => false,
        ]);

        $conversation->refresh();

        return response()->json([
            'conversation' => $this->serializeConversation($this->loadConversationForList($conversation)),
            'messages' => [],
        ]);
    }

    public function archiveConversation(Request $request, MessengerConversation $conversation): JsonResponse
    {
        $this->authorizeMessengerConversation($request, $conversation);

        $conversation->update([
            'archived_at' => now(),
            'last_read_at' => now(),
            'is_marked_unread' => false,
        ]);

        $conversation->refresh();

        return response()->json([
            'conversation' => $this->serializeConversation($this->loadConversationForList($conversation)),
        ]);
    }

    public function unarchiveConversation(Request $request, MessengerConversation $conversation): JsonResponse
    {
        $this->authorizeMessengerConversation($request, $conversation);

        $conversation->update(['archived_at' => null]);
        $conversation->refresh();

        return response()->json([
            'conversation' => $this->serializeConversation($this->loadConversationForList($conversation)),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;

        $this->unread->markAllReadForCompany($companyId, $user);

        if ($request->expectsJson() || $request->wantsJson() || $request->ajax()) {
            return response()->json([
                'unread_count' => 0,
            ]);
        }

        return redirect()
            ->route('messenger.index')
            ->with('success', __('Все чаты отмечены как прочитанные.'));
    }

    public function updateDealStage(Request $request, MessengerConversation $conversation): RedirectResponse|JsonResponse
    {
        $companyId = (int) $request->user()->company_id;
        abort_unless($conversation->company_id === $companyId, 403);

        $validated = $request->validate([
            'stage_id' => 'required|exists:stages,id',
        ]);

        $deal = $this->messengerFunnel->resolveDeal($conversation)
            ?? $this->messengerFunnel->ensureClientAndDeal($conversation);

        if (! $deal) {
            if ($request->expectsJson() || $request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'message' => __('Не удалось найти сделку для этого чата.'),
                ], 422);
            }

            return back()->withErrors([
                'stage' => __('Не удалось найти сделку для этого чата.'),
            ]);
        }

        abort_unless($deal->company_id === $companyId, 403);

        $stage = Stage::query()->findOrFail($validated['stage_id']);
        abort_unless($stage->company_id === $companyId, 403);
        abort_unless($stage->pipeline_id === $deal->pipeline_id, 422);

        $this->dealStages->moveToStage($deal, $stage);
        $funnelDeal = $this->messengerFunnel->dealPayloadForConversation($conversation->fresh());

        if ($request->expectsJson() || $request->wantsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'funnelDeal' => $funnelDeal,
                'conversation' => $this->conversationFunnelFields($conversation->id, $funnelDeal),
            ]);
        }

        return redirect()
            ->route('messenger.index', ['conversation' => $conversation->id])
            ->with('success', __('Этап воронки обновлён.'));
    }

    public function updateDealPipeline(Request $request, MessengerConversation $conversation): RedirectResponse|JsonResponse
    {
        $companyId = (int) $request->user()->company_id;
        abort_unless($conversation->company_id === $companyId, 403);

        $validated = $request->validate([
            'pipeline_id' => 'required|exists:pipelines,id',
            'stage_id' => 'nullable|exists:stages,id',
        ]);

        $deal = $this->messengerFunnel->resolveDeal($conversation)
            ?? $this->messengerFunnel->ensureClientAndDeal($conversation);

        if (! $deal) {
            if ($request->expectsJson() || $request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'message' => __('Не удалось найти сделку для этого чата.'),
                ], 422);
            }

            return back()->withErrors([
                'pipeline' => __('Не удалось найти сделку для этого чата.'),
            ]);
        }

        abort_unless($deal->company_id === $companyId, 403);

        $pipeline = Pipeline::query()->findOrFail($validated['pipeline_id']);
        abort_unless($pipeline->company_id === $companyId, 403);

        $stage = null;
        if (! empty($validated['stage_id'])) {
            $stage = Stage::query()->findOrFail($validated['stage_id']);
            abort_unless($stage->company_id === $companyId, 403);
            abort_unless((int) $stage->pipeline_id === (int) $pipeline->id, 422);
        }

        $this->dealStages->moveToPipeline($deal, $pipeline, $stage);
        $funnelDeal = $this->messengerFunnel->dealPayloadForConversation($conversation->fresh());

        if ($request->expectsJson() || $request->wantsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'funnelDeal' => $funnelDeal,
                'conversation' => $this->conversationFunnelFields($conversation->id, $funnelDeal),
            ]);
        }

        return redirect()
            ->route('messenger.index', ['conversation' => $conversation->id])
            ->with('success', __('Воронка обновлена.'));
    }

    /**
     * @param  array<string, mixed>|null  $funnelDeal
     * @return array<string, mixed>
     */
    protected function conversationFunnelFields(int $conversationId, ?array $funnelDeal): array
    {
        return [
            'id' => $conversationId,
            'pipeline_id' => $funnelDeal['pipeline_id'] ?? null,
            'pipeline_name' => $funnelDeal['pipeline_name'] ?? null,
            'pipeline_color' => $funnelDeal['pipeline_color'] ?? null,
            'pipeline_icon' => $funnelDeal['pipeline_icon'] ?? null,
            'stage_id' => $funnelDeal['stage_id'] ?? null,
            'stage_name' => $funnelDeal['stage_name'] ?? null,
            'stage_color' => $funnelDeal['stage_color'] ?? null,
        ];
    }

    public function send(Request $request, MessengerConversation $conversation): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless($conversation->company_id === $companyId, 403);
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);
        abort_unless($this->whatsappRouting->conversationAllowedInChat($conversation), 404);

        $validated = $request->validate([
            'body' => 'nullable|string|max:2000',
            'audio' => 'nullable|file|max:16384',
            'image' => 'nullable|file|mimes:jpeg,jpg,png,webp,gif|max:16384',
            'file' => 'nullable|file|max:16384',
        ]);

        if (! $request->hasFile('audio')
            && ! $request->hasFile('image')
            && ! $request->hasFile('file')
            && trim((string) ($validated['body'] ?? '')) === '') {
            return $this->messengerSendError(
                $request,
                __('Введите текст, прикрепите файл или запишите голосовое сообщение.'),
            );
        }

        if ($request->hasFile('file') && $this->blockedAttachmentExtension($request->file('file')->getClientOriginalName())) {
            return $this->messengerSendError($request, __('Этот тип файла отправить нельзя.'));
        }

        try {
            /** @var MessengerMessage|null $sentMessage */
            $sentMessage = null;

            if ($conversation->channel === IntegrationProvider::WappiErfox->value) {
                $integration = $this->wappiErfox->integrationForCompany($companyId);
                if (! $integration) {
                    return $this->messengerSendError($request, __('WhatsApp (Wappi Erfox) не подключён.'));
                }

                if ($request->hasFile('image')) {
                    $sentMessage = $this->sendImage($this->wappiErfox, $integration, $conversation, $request->file('image'), (string) ($validated['body'] ?? ''));
                } elseif ($request->hasFile('file')) {
                    $sentMessage = $this->sendDocument($this->wappiErfox, $integration, $conversation, $request->file('file'), (string) ($validated['body'] ?? ''));
                } elseif ($request->hasFile('audio')) {
                    $audio = $request->file('audio');
                    $path = $audio->getRealPath();

                    if (! is_string($path) || $path === '') {
                        return $this->messengerSendError($request, __('Не удалось прочитать аудиофайл.'));
                    }

                    $sentMessage = $this->wappiErfox->sendAudioMessage(
                        $integration,
                        $conversation,
                        $path,
                        $audio->getClientOriginalName() ?: 'voice.webm',
                        $audio->getMimeType(),
                    );
                } else {
                    $sentMessage = $this->wappiErfox->sendMessage($integration, $conversation, (string) $validated['body']);
                }
            } elseif ($conversation->channel === IntegrationProvider::Wappi->value) {
                $integration = $this->wappi->integrationForCompany($companyId);
                if (! $integration) {
                    return $this->messengerSendError($request, __('WhatsApp (Wappi) не подключён.'));
                }

                if ($request->hasFile('image')) {
                    $sentMessage = $this->sendImage($this->wappi, $integration, $conversation, $request->file('image'), (string) ($validated['body'] ?? ''));
                } elseif ($request->hasFile('file')) {
                    $sentMessage = $this->sendDocument($this->wappi, $integration, $conversation, $request->file('file'), (string) ($validated['body'] ?? ''));
                } elseif ($request->hasFile('audio')) {
                    $audio = $request->file('audio');
                    $path = $audio->getRealPath();

                    if (! is_string($path) || $path === '') {
                        return $this->messengerSendError($request, __('Не удалось прочитать аудиофайл.'));
                    }

                    $sentMessage = $this->wappi->sendAudioMessage(
                        $integration,
                        $conversation,
                        $path,
                        $audio->getClientOriginalName() ?: 'voice.webm',
                        $audio->getMimeType(),
                    );
                } else {
                    $sentMessage = $this->wappi->sendMessage($integration, $conversation, (string) $validated['body']);
                }
            } elseif ($conversation->channel === IntegrationProvider::Whatsapp->value) {
                $integration = $this->whatsapp->integrationForConversation($conversation, $companyId);
                if (! $integration) {
                    return $this->messengerSendError($request, __('Официальный WhatsApp не подключён.'));
                }

                $caption = trim((string) ($validated['body'] ?? ''));

                if ($request->hasFile('image')) {
                    $image = $request->file('image');
                    $path = $image->getRealPath();
                    if (! is_string($path) || $path === '') {
                        return $this->messengerSendError($request, __('Не удалось прочитать изображение.'));
                    }

                    $sentMessage = $this->whatsapp->sendImageMessage(
                        $integration,
                        $conversation,
                        $path,
                        $image->getClientOriginalName() ?: 'image.jpg',
                        $image->getMimeType(),
                        $caption !== '' ? $caption : null,
                    );
                } elseif ($request->hasFile('file')) {
                    $file = $request->file('file');
                    $path = $file->getRealPath();
                    if (! is_string($path) || $path === '') {
                        return $this->messengerSendError($request, __('Не удалось прочитать файл.'));
                    }

                    $sentMessage = $this->whatsapp->sendDocumentMessage(
                        $integration,
                        $conversation,
                        $path,
                        $file->getClientOriginalName() ?: 'file',
                        $file->getMimeType(),
                        $caption !== '' ? $caption : null,
                    );
                } elseif ($request->hasFile('audio')) {
                    $audio = $request->file('audio');
                    $path = $audio->getRealPath();
                    if (! is_string($path) || $path === '') {
                        return $this->messengerSendError($request, __('Не удалось прочитать аудиофайл.'));
                    }

                    $sentMessage = $this->whatsapp->sendAudioMessage(
                        $integration,
                        $conversation,
                        $path,
                        $audio->getClientOriginalName() ?: 'voice.webm',
                        $audio->getMimeType(),
                    );
                } else {
                    $sentMessage = $this->whatsapp->sendMessage($integration, $conversation, (string) $validated['body']);
                }
            } elseif ($conversation->channel === IntegrationProvider::Facebook->value) {
                $integration = $this->facebook->integrationForConversation($conversation, $companyId);
                if (! $integration) {
                    return $this->messengerSendError($request, __('Facebook не подключён.'));
                }

                if ($request->hasFile('image')) {
                    $sentMessage = $this->sendImage($this->facebook, $integration, $conversation, $request->file('image'), (string) ($validated['body'] ?? ''));
                } elseif ($request->hasFile('file')) {
                    return $this->messengerSendError($request, __('В Facebook можно отправить только фото.'));
                } elseif ($request->hasFile('audio')) {
                    $sentMessage = $this->sendAudio($this->facebook, $integration, $conversation, $request->file('audio'));
                } else {
                    $sentMessage = $this->facebook->sendMessage($integration, $conversation, (string) $validated['body']);
                }
            } elseif ($conversation->channel === IntegrationProvider::Instagram->value) {
                $integration = $this->instagram->integrationForConversation($conversation, $companyId);
                if (! $integration) {
                    return $this->messengerSendError($request, __('Instagram не подключён.'));
                }

                if ($request->hasFile('image')) {
                    $sentMessage = $this->sendImage($this->instagram, $integration, $conversation, $request->file('image'), (string) ($validated['body'] ?? ''));
                } elseif ($request->hasFile('file')) {
                    return $this->messengerSendError($request, __('В Instagram можно отправить только фото.'));
                } elseif ($request->hasFile('audio')) {
                    $sentMessage = $this->sendAudio($this->instagram, $integration, $conversation, $request->file('audio'));
                } else {
                    $sentMessage = $this->instagram->sendMessage($integration, $conversation, (string) $validated['body']);
                }
            } elseif ($conversation->channel === IntegrationProvider::Telegram->value) {
                $integration = $this->telegram->integrationForCompany($companyId);
                if (! $integration) {
                    return $this->messengerSendError($request, __('Telegram не подключён.'));
                }

                if ($request->hasFile('image')) {
                    $sentMessage = $this->sendImage($this->telegram, $integration, $conversation, $request->file('image'), (string) ($validated['body'] ?? ''));
                } elseif ($request->hasFile('file')) {
                    $sentMessage = $this->sendDocument($this->telegram, $integration, $conversation, $request->file('file'), (string) ($validated['body'] ?? ''));
                } elseif ($request->hasFile('audio')) {
                    $sentMessage = $this->sendTelegramAudio($integration, $conversation, $request->file('audio'));
                } else {
                    $sentMessage = $this->telegram->sendMessage($integration, $conversation, (string) $validated['body']);
                }
            } else {
                return $this->messengerSendError($request, __('Канал не поддерживается.'));
            }

            $this->chatDistribution->claimIfNeeded($conversation, $user);
            $conversation->update(['last_message_at' => now()]);

            return $this->messengerSendSuccess($request, $conversation, $sentMessage);
        } catch (RequestException $e) {
            $error = match ($conversation->channel) {
                IntegrationProvider::Wappi->value => $this->formatWappiRequestError($e),
                IntegrationProvider::Telegram->value => $this->formatTelegramRequestError($e),
                default => MetaMessagingSupport::formatGraphError($e->response?->json(), $e->getMessage()),
            };

            return $this->messengerSendError($request, $error);
        } catch (\Throwable $e) {
            return $this->messengerSendError($request, $e->getMessage());
        }
    }

    public function whatsappTemplates(Request $request, MessengerConversation $conversation): JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless($conversation->company_id === $companyId, 403);
        abort_unless($conversation->channel === IntegrationProvider::Whatsapp->value, 404);
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);
        abort_unless($this->whatsappRouting->conversationAllowedInChat($conversation), 404);

        $integration = $this->whatsapp->integrationForConversation($conversation, $companyId);
        if (! $integration) {
            return response()->json(['message' => __('Официальный WhatsApp не подключён.')], 422);
        }

        try {
            $templates = array_values(array_filter(
                $this->whatsapp->listTemplates($integration),
                fn (array $template) => ($template['status'] ?? '') === 'APPROVED',
            ));
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['templates' => $templates]);
    }

    public function sendWhatsappTemplate(Request $request, MessengerConversation $conversation): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless($conversation->company_id === $companyId, 403);
        abort_unless($conversation->channel === IntegrationProvider::Whatsapp->value, 404);
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);
        abort_unless($this->whatsappRouting->conversationAllowedInChat($conversation), 404);

        $validated = $request->validate([
            'name' => 'required|string|max:512',
            'language' => 'required|string|max:15',
            'parameters' => 'nullable|array',
            'parameters.*' => 'nullable|string|max:500',
            'preview' => 'nullable|string|max:2000',
        ]);

        $integration = $this->whatsapp->integrationForConversation($conversation, $companyId);
        if (! $integration) {
            return $this->messengerSendError($request, __('Официальный WhatsApp не подключён.'));
        }

        try {
            $sentMessage = $this->whatsapp->sendTemplateMessage(
                $integration,
                $conversation,
                (string) $validated['name'],
                (string) $validated['language'],
                $validated['parameters'] ?? [],
                (string) ($validated['preview'] ?? ''),
            );
            $this->chatDistribution->claimIfNeeded($conversation, $user);
            $conversation->update(['last_message_at' => now()]);

            return $this->messengerSendSuccess($request, $conversation, $sentMessage);
        } catch (\Throwable $e) {
            return $this->messengerSendError($request, $e->getMessage());
        }
    }

    public function sendQuickReply(
        Request $request,
        MessengerConversation $conversation,
        MessengerQuickReply $quickReply,
    ): RedirectResponse|JsonResponse {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless($conversation->company_id === $companyId, 403);
        abort_unless($quickReply->company_id === $companyId, 403);
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);
        abort_unless($this->whatsappRouting->conversationAllowedInChat($conversation), 404);

        try {
            if ($conversation->channel === IntegrationProvider::WappiErfox->value) {
                $integration = $this->wappiErfox->integrationForCompany($companyId);
                if (! $integration) {
                    return $this->messengerSendError($request, __('WhatsApp (Wappi Erfox) не подключён.'));
                }

                if (in_array($quickReply->type, ['text', 'link'], true)) {
                    $this->wappiErfox->sendMessage($integration, $conversation, (string) $quickReply->body);
                } elseif (in_array($quickReply->type, ['audio', 'image', 'file'], true)) {
                    $this->dispatchWappiErfoxQuickReply($integration, $conversation, $quickReply);
                } else {
                    return $this->messengerSendError($request, __('Медиа-шаблоны для WhatsApp пока не поддерживаются.'));
                }
            } elseif ($conversation->channel === IntegrationProvider::Wappi->value) {
                $integration = $this->wappi->integrationForCompany($companyId);
                if (! $integration) {
                    return $this->messengerSendError($request, __('WhatsApp (Wappi) не подключён.'));
                }

                if (in_array($quickReply->type, ['text', 'link'], true)) {
                    $this->wappi->sendMessage($integration, $conversation, (string) $quickReply->body);
                } elseif (in_array($quickReply->type, ['audio', 'image', 'file'], true)) {
                    $this->dispatchWappiQuickReply($integration, $conversation, $quickReply);
                } else {
                    return $this->messengerSendError($request, __('Медиа-шаблоны для WhatsApp пока не поддерживаются.'));
                }
            } elseif ($conversation->channel === IntegrationProvider::Whatsapp->value) {
                $integration = $this->whatsapp->integrationForConversation($conversation, $companyId);
                if (! $integration) {
                    return $this->messengerSendError($request, __('Официальный WhatsApp не подключён.'));
                }

                if (in_array($quickReply->type, ['text', 'link'], true)) {
                    $this->whatsapp->sendMessage($integration, $conversation, (string) $quickReply->body);
                } else {
                    $this->dispatchWhatsappQuickReply($integration, $conversation, $quickReply);
                }
            } elseif ($conversation->channel === IntegrationProvider::Facebook->value) {
                $integration = $this->facebook->integrationForConversation($conversation, $companyId);
                if (! $integration) {
                    return $this->messengerSendError($request, __('Facebook не подключён.'));
                }

                if ($quickReply->type === 'file') {
                    return $this->messengerSendError($request, __('В Facebook можно отправить только фото.'));
                }

                if (in_array($quickReply->type, ['text', 'link'], true)) {
                    $this->facebook->sendMessage($integration, $conversation, (string) $quickReply->body);
                } else {
                    $this->dispatchQuickReply($this->facebook, $integration, $conversation, $quickReply);
                }
            } elseif ($conversation->channel === IntegrationProvider::Instagram->value) {
                $integration = $this->instagram->integrationForConversation($conversation, $companyId);
                if (! $integration) {
                    return $this->messengerSendError($request, __('Instagram не подключён.'));
                }

                if ($quickReply->type === 'file') {
                    return $this->messengerSendError($request, __('В Instagram можно отправить только фото.'));
                }

                if (in_array($quickReply->type, ['text', 'link'], true)) {
                    $this->instagram->sendMessage($integration, $conversation, (string) $quickReply->body);
                } else {
                    $this->dispatchQuickReply($this->instagram, $integration, $conversation, $quickReply);
                }
            } elseif ($conversation->channel === IntegrationProvider::Telegram->value) {
                $integration = $this->telegram->integrationForCompany($companyId);
                if (! $integration) {
                    return $this->messengerSendError($request, __('Telegram не подключён.'));
                }

                if (in_array($quickReply->type, ['text', 'link'], true)) {
                    $this->telegram->sendMessage($integration, $conversation, (string) $quickReply->body);
                } elseif (in_array($quickReply->type, ['audio', 'image', 'file'], true)) {
                    $this->dispatchTelegramQuickReply($integration, $conversation, $quickReply);
                } else {
                    return $this->messengerSendError($request, __('Медиа-шаблоны для Telegram пока не поддерживаются.'));
                }
            } else {
                return $this->messengerSendError($request, __('Канал не поддерживается.'));
            }

            $this->chatDistribution->claimIfNeeded($conversation, $user);
            $conversation->update(['last_message_at' => now()]);

            return $this->messengerSendSuccess($request, $conversation);
        } catch (RequestException $e) {
            $error = match ($conversation->channel) {
                IntegrationProvider::Wappi->value => $this->formatWappiRequestError($e),
                IntegrationProvider::Telegram->value => $this->formatTelegramRequestError($e),
                default => MetaMessagingSupport::formatGraphError($e->response?->json(), $e->getMessage()),
            };

            return $this->messengerSendError($request, $error);
        } catch (\Throwable $e) {
            return $this->messengerSendError($request, $e->getMessage());
        }
    }

    /**
     * @return array{
     *     conversation: array<string, mixed>,
     *     messages: list<array<string, mixed>>,
     *     linkedClient: ?array<string, mixed>,
     *     funnelDeal: mixed
     * }|null
     */
    protected function conversationDetailPayload(
        mixed $user,
        int $companyId,
        int $conversationId,
        mixed $messengerField,
        ?CompanyIntegration $wappiIntegration,
        ?MessengerConversation $conversation = null,
        bool $includeMessages = true,
    ): ?array {
        $conversation ??= MessengerConversation::query()
            ->where('company_id', $companyId)
            ->whereKey($conversationId)
            ->with(['client', 'assignee:id,name'])
            ->first();

        if (! $conversation) {
            return null;
        }

        if (! $this->chatDistribution->userCanViewConversation($user, $conversation)) {
            return null;
        }

        if (! $this->whatsappRouting->conversationAllowedInChat($conversation)) {
            return null;
        }

        $this->unread->markConversationRead($conversation);
        $this->wappi->repairStoredParticipantPhone(
            $conversation,
            $this->wappi->ownProfilePhone($wappiIntegration),
        );
        $conversation->refresh()->load(['client', 'assignee:id,name']);

        $selectedConversation = [
            'id' => $conversation->id,
            'channel' => $conversation->channel,
            'channel_label' => IntegrationProvider::tryFrom($conversation->channel)?->label() ?? $conversation->channel,
            'participant_name' => $conversation->participant_name,
            'participant_username' => $this->wappi->correctedParticipantUsername(
                $conversation,
                $this->wappi->ownProfilePhone($wappiIntegration),
            ),
            'participant_id' => $conversation->participant_id,
            'client_id' => $conversation->client_id,
            'display_name' => $this->clientFields->resolveMessengerDisplayName(
                $conversation,
                $conversation->client,
                $messengerField,
            ),
            'assigned_user_id' => $conversation->assigned_user_id,
            'assigned_user_name' => $conversation->assignee?->name,
            'send_receipt' => (bool) $conversation->send_receipt,
            'archived_at' => $conversation->archived_at?->toIso8601String(),
            'is_group' => $conversation->isGroupChat(),
            ...ConversationReplyWindow::payload($conversation),
        ];

        $funnelDeal = $this->messengerFunnel->dealPayloadForConversation($conversation);

        $linkedClient = null;
        if ($conversation->client) {
            $linkedClient = [
                'id' => $conversation->client->id,
                'name' => $conversation->client->name,
                'phone' => $conversation->client->phone,
                'custom_fields' => $conversation->client->custom_fields ?? [],
            ];
        }

        $messages = [];
        if ($includeMessages) {
            $messages = $conversation->messages()
                ->orderBy('sent_at')
                ->orderBy('id')
                ->get()
                ->map(fn (MessengerMessage $m) => $this->serializeMessage($m, $conversation->channel))
                ->values()
                ->all();
        }

        return [
            'conversation' => $selectedConversation,
            'messages' => $messages,
            'linkedClient' => $linkedClient,
            'funnelDeal' => $funnelDeal,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeConversation(
        MessengerConversation $conversation,
        mixed $messengerField = null,
        ?string $wappiOwnPhone = null,
        ?int $unreadCount = null,
    ): array {
        $deal = $conversation->client?->deals?->first();

        return [
            'id' => $conversation->id,
            'channel' => $conversation->channel,
            'channel_label' => IntegrationProvider::tryFrom($conversation->channel)?->label() ?? $conversation->channel,
            'participant_id' => $conversation->participant_id,
            'participant_name' => $conversation->participant_name,
            'participant_username' => $this->wappi->correctedParticipantUsername($conversation, $wappiOwnPhone),
            'display_name' => $this->clientFields->resolveMessengerDisplayName(
                $conversation,
                $conversation->client,
                $messengerField,
            ),
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
            'pipeline_name' => $deal?->pipeline?->name,
            'pipeline_id' => $deal?->pipeline_id,
            'pipeline_color' => $deal?->pipeline?->color,
            'pipeline_icon' => $deal?->pipeline?->icon,
            'stage_name' => $deal?->stage?->name,
            'stage_id' => $deal?->stage_id,
            'stage_color' => $deal?->stage?->color,
            'unread_count' => $unreadCount ?? $this->unread->unreadCountForConversation($conversation),
            'assigned_user_id' => $conversation->assigned_user_id,
            'assigned_user_name' => $conversation->assignee?->name,
            'send_receipt' => (bool) $conversation->send_receipt,
            'archived_at' => $conversation->archived_at?->toIso8601String(),
            'is_group' => $conversation->isGroupChat(),
        ];
    }

    protected function loadConversationForList(MessengerConversation $conversation): MessengerConversation
    {
        return $conversation->load([
            'assignee:id,name',
            'client.deals' => fn ($q) => $q
                ->with(['pipeline', 'stage'])
                ->orderByDesc('id')
                ->limit(1),
        ]);
    }

    protected function authorizeMessengerConversation(Request $request, MessengerConversation $conversation): void
    {
        $user = $request->user();
        abort_unless((int) $conversation->company_id === (int) $user->company_id, 404);
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);
        abort_unless($this->whatsappRouting->conversationAllowedInChat($conversation), 404);
    }

    protected function deleteStoredAttachments(MessengerMessage $message): void
    {
        foreach ($message->normalizedAttachments() as $attachment) {
            if (! is_array($attachment)) {
                continue;
            }

            $path = trim((string) ($attachment['storage_path'] ?? ''));
            if ($path === '' || str_contains($path, '..')) {
                continue;
            }

            if (Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    /**
     * @param  Collection<int, MessengerConversation>  $conversations
     * @return array<int, int>
     */
    private function unreadCountsForPage($conversations): array
    {
        $ids = $conversations->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('messenger_messages as m')
            ->join('messenger_conversations as c', 'c.id', '=', 'm.messenger_conversation_id')
            ->whereIn('m.messenger_conversation_id', $ids)
            ->where('m.direction', 'inbound')
            ->where(function ($inner) {
                $inner->whereNull('c.last_read_at')
                    ->orWhereColumn('m.sent_at', '>', 'c.last_read_at');
            })
            ->groupBy('m.messenger_conversation_id')
            ->selectRaw('m.messenger_conversation_id as conversation_id, COUNT(*) as unread_count')
            ->pluck('unread_count', 'conversation_id');

        $counts = [];
        foreach ($conversations as $conversation) {
            $count = (int) ($rows[$conversation->id] ?? 0);
            if ($conversation->is_marked_unread) {
                $count = max($count, 1);
            }
            $counts[$conversation->id] = $count;
        }

        return $counts;
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeMessage(MessengerMessage $message, ?string $channel = null): array
    {
        return [
            'id' => $message->id,
            'direction' => $message->direction,
            'body' => $message->body,
            'attachments' => $this->mapAttachmentsForFrontend($message, $channel),
            'status' => $message->status,
            'sent_at' => $message->sent_at?->toIso8601String(),
        ];
    }

    protected function messengerSendSuccess(
        Request $request,
        MessengerConversation $conversation,
        ?MessengerMessage $sentMessage = null,
    ): RedirectResponse|JsonResponse {
        $conversation->refresh();

        $message = $sentMessage;
        if (! $message) {
            $message = $conversation->messages()
                ->orderByDesc('id')
                ->first();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message
                    ? $this->serializeMessage($message, $conversation->channel)
                    : null,
                'conversation' => [
                    'id' => $conversation->id,
                    'last_message_at' => $conversation->last_message_at?->toIso8601String(),
                    'unread_count' => 0,
                ],
            ]);
        }

        return redirect()
            ->route('messenger.index', ['conversation' => $conversation->id])
            ->with('success', __('Сообщение отправлено.'));
    }

    protected function messengerSendError(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'errors' => ['body' => [$message]],
            ], 422);
        }

        return back()->withErrors(['body' => $message]);
    }

    /**
     * @return list<array{type: string, url: string, name: ?string, mime_type: ?string}>
     */
    protected function mapAttachmentsForFrontend(MessengerMessage $message, ?string $channel = null): array
    {
        $attachments = collect($message->normalizedAttachments())->values();

        if ($attachments->isEmpty() && $message->external_id && trim((string) $message->body) === '') {
            $attachments = collect([[
                'type' => 'audio',
                'url' => '',
                'name' => null,
                'mime_type' => 'audio/mp4',
            ]]);
        }

        $channel ??= (string) $message->conversation()->value('channel');

        return $attachments
            ->map(function (array $attachment, int $index) use ($message, $channel) {
                $hasRemoteUrl = ($attachment['url'] ?? '') !== '';
                $hasLocalFile = ($attachment['storage_path'] ?? '') !== '';
                $canLazyLoad = ! $hasRemoteUrl
                    && ! $hasLocalFile
                    && $message->external_id
                    && in_array($attachment['type'] ?? '', ['audio', 'image', 'video', 'file'], true);

                if ($channel === IntegrationProvider::Wappi->value && $hasRemoteUrl && str_starts_with((string) $attachment['url'], 'http')) {
                    return [
                        'type' => $attachment['type'] ?? 'file',
                        'url' => $attachment['url'],
                        'name' => $attachment['name'] ?? null,
                        'mime_type' => $attachment['mime_type'] ?? null,
                    ];
                }

                return [
                    'type' => $attachment['type'] ?? 'file',
                    'url' => ($hasRemoteUrl || $hasLocalFile || $canLazyLoad)
                        ? route('messenger.attachment', ['message' => $message->id, 'index' => $index])
                        : '',
                    'name' => $attachment['name'] ?? null,
                    'mime_type' => $attachment['mime_type'] ?? null,
                ];
            })
            ->all();
    }

    protected function integrationForConversation(int $companyId, MessengerConversation $conversation): CompanyIntegration
    {
        if ($conversation->channel === IntegrationProvider::Wappi->value) {
            $integration = $this->wappi->integrationForCompany($companyId);
            if (! $integration) {
                throw new \RuntimeException(__('WhatsApp (Wappi) не подключён.'));
            }

            return $integration;
        }

        if ($conversation->channel === IntegrationProvider::Facebook->value) {
            $integration = $this->facebook->integrationForConversation($conversation, $companyId);
            if (! $integration) {
                throw new \RuntimeException(__('Facebook не подключён.'));
            }

            return $integration;
        }

        if ($conversation->channel === IntegrationProvider::Instagram->value) {
            $integration = $this->instagram->integrationForConversation($conversation, $companyId);
            if (! $integration) {
                throw new \RuntimeException(__('Instagram не подключён.'));
            }

            return $integration;
        }

        if ($conversation->channel === IntegrationProvider::Telegram->value) {
            $integration = $this->telegram->integrationForCompany($companyId);
            if (! $integration) {
                throw new \RuntimeException(__('Telegram не подключён.'));
            }

            return $integration;
        }

        throw new \RuntimeException(__('Канал не поддерживается.'));
    }

    protected function dispatchTelegramQuickReply(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        MessengerQuickReply $quickReply,
    ): void {
        if (! $quickReply->attachment_path) {
            throw new \RuntimeException(__('Файл шаблона не найден.'));
        }

        $path = Storage::disk('local')->path($quickReply->attachment_path);
        if (! is_file($path)) {
            throw new \RuntimeException(__('Файл шаблона не найден.'));
        }

        if ($quickReply->type === 'audio') {
            $this->telegram->sendAudioMessage(
                $integration,
                $conversation,
                $path,
                $quickReply->attachment_name ?: 'voice.m4a',
                $quickReply->attachment_mime,
            );

            return;
        }

        if ($quickReply->type === 'image') {
            $this->telegram->sendImageMessage(
                $integration,
                $conversation,
                $path,
                $quickReply->attachment_name ?: 'image.jpg',
                $quickReply->attachment_mime,
                $quickReply->body,
            );

            return;
        }

        if ($quickReply->type === 'file') {
            $this->telegram->sendDocumentMessage(
                $integration,
                $conversation,
                $path,
                $quickReply->attachment_name ?: 'file',
                $quickReply->attachment_mime,
                $quickReply->body,
            );

            return;
        }

        throw new \RuntimeException(__('Медиа-шаблоны для Telegram пока не поддерживаются.'));
    }

    protected function dispatchWappiErfoxQuickReply(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        MessengerQuickReply $quickReply,
    ): void {
        if (in_array($quickReply->type, ['text', 'link'], true)) {
            $this->wappiErfox->sendMessage($integration, $conversation, (string) $quickReply->body);

            return;
        }

        if (! $quickReply->attachment_path) {
            throw new \RuntimeException(__('Файл шаблона не найден.'));
        }

        $path = Storage::disk('local')->path($quickReply->attachment_path);
        if (! is_file($path)) {
            throw new \RuntimeException(__('Файл шаблона не найден.'));
        }

        if ($quickReply->type === 'audio') {
            $this->wappiErfox->sendAudioMessage(
                $integration,
                $conversation,
                $path,
                $quickReply->attachment_name ?: 'voice.m4a',
                $quickReply->attachment_mime,
            );

            return;
        }

        if ($quickReply->type === 'image') {
            $this->wappiErfox->sendImageMessage(
                $integration,
                $conversation,
                $path,
                $quickReply->attachment_name ?: 'image.jpg',
                $quickReply->attachment_mime,
                $quickReply->body,
            );

            return;
        }

        if ($quickReply->type === 'file') {
            $this->wappiErfox->sendDocumentMessage(
                $integration,
                $conversation,
                $path,
                $quickReply->attachment_name ?: 'file',
                $quickReply->attachment_mime,
                $quickReply->body,
            );

            return;
        }

        throw new \RuntimeException(__('Медиа-шаблоны для WhatsApp пока не поддерживаются.'));
    }

    protected function dispatchWappiQuickReply(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        MessengerQuickReply $quickReply,
    ): void {
        if (in_array($quickReply->type, ['text', 'link'], true)) {
            $this->wappi->sendMessage($integration, $conversation, (string) $quickReply->body);

            return;
        }

        if (! $quickReply->attachment_path) {
            throw new \RuntimeException(__('Файл шаблона не найден.'));
        }

        $path = Storage::disk('local')->path($quickReply->attachment_path);
        if (! is_file($path)) {
            throw new \RuntimeException(__('Файл шаблона не найден.'));
        }

        if ($quickReply->type === 'audio') {
            $this->wappi->sendAudioMessage(
                $integration,
                $conversation,
                $path,
                $quickReply->attachment_name ?: 'voice.m4a',
                $quickReply->attachment_mime,
            );

            return;
        }

        if ($quickReply->type === 'image') {
            $this->wappi->sendImageMessage(
                $integration,
                $conversation,
                $path,
                $quickReply->attachment_name ?: 'image.jpg',
                $quickReply->attachment_mime,
                $quickReply->body,
            );

            return;
        }

        if ($quickReply->type === 'file') {
            $this->wappi->sendDocumentMessage(
                $integration,
                $conversation,
                $path,
                $quickReply->attachment_name ?: 'file',
                $quickReply->attachment_mime,
                $quickReply->body,
            );

            return;
        }

        throw new \RuntimeException(__('Медиа-шаблоны для WhatsApp пока не поддерживаются.'));
    }

    protected function dispatchWhatsappQuickReply(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        MessengerQuickReply $quickReply,
    ): void {
        if (! $quickReply->attachment_path) {
            throw new \RuntimeException(__('Файл шаблона не найден.'));
        }

        $path = Storage::disk('local')->path($quickReply->attachment_path);
        if (! is_file($path)) {
            throw new \RuntimeException(__('Файл шаблона не найден.'));
        }

        if ($quickReply->type === 'audio') {
            $this->whatsapp->sendAudioMessage(
                $integration,
                $conversation,
                $path,
                $quickReply->attachment_name ?: 'voice.ogg',
                $quickReply->attachment_mime,
            );

            return;
        }

        if ($quickReply->type === 'image') {
            $this->whatsapp->sendImageMessage(
                $integration,
                $conversation,
                $path,
                $quickReply->attachment_name ?: 'image.jpg',
                $quickReply->attachment_mime,
                $quickReply->body,
            );

            return;
        }

        if ($quickReply->type === 'file') {
            $this->whatsapp->sendDocumentMessage(
                $integration,
                $conversation,
                $path,
                $quickReply->attachment_name ?: 'file',
                $quickReply->attachment_mime,
                $quickReply->body,
            );

            return;
        }

        throw new \RuntimeException(__('Этот шаблон нельзя отправить в официальный WhatsApp.'));
    }

    protected function formatTelegramRequestError(RequestException $exception): string
    {
        $response = $exception->response;
        $message = trim((string) ($response?->json('description') ?? $response?->json('error') ?? ''));

        if ($message !== '') {
            return $message;
        }

        return $exception->getMessage();
    }

    protected function sendTelegramAudio(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        UploadedFile $audio,
    ): MessengerMessage {
        $path = $audio->getRealPath();
        if (! is_string($path) || $path === '') {
            throw new \RuntimeException(__('Не удалось прочитать аудиофайл.'));
        }

        return $this->telegram->sendAudioMessage(
            $integration,
            $conversation,
            $path,
            $audio->getClientOriginalName() ?: 'voice.webm',
            $audio->getMimeType(),
        );
    }

    protected function formatWappiRequestError(RequestException $exception): string
    {
        $response = $exception->response;
        $message = trim((string) ($response?->json('message') ?? $response?->json('detail') ?? $response?->json('error') ?? ''));

        if ($message !== '') {
            return $message;
        }

        return $exception->getMessage();
    }

    protected function sendAudio(
        FacebookMessengerService|InstagramMessengerService $service,
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        UploadedFile $audio,
    ): MessengerMessage {
        $path = $audio->getRealPath();
        if (! is_string($path) || $path === '') {
            throw new \RuntimeException(__('Не удалось прочитать аудиофайл.'));
        }

        return $service->sendAudioMessage(
            $integration,
            $conversation,
            $path,
            $audio->getClientOriginalName() ?: 'voice.webm',
            $audio->getMimeType(),
        );
    }

    protected function sendImage(
        FacebookMessengerService|InstagramMessengerService|TelegramMessengerService|WappiMessengerService|WappiErfoxMessengerService $service,
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        UploadedFile $image,
        ?string $caption = null,
    ): MessengerMessage {
        $path = $image->getRealPath();
        if (! is_string($path) || $path === '') {
            throw new \RuntimeException(__('Не удалось прочитать изображение.'));
        }

        return $service->sendImageMessage(
            $integration,
            $conversation,
            $path,
            $image->getClientOriginalName() ?: 'image.jpg',
            $image->getMimeType(),
            $caption !== null && trim($caption) !== '' ? trim($caption) : null,
        );
    }

    protected function sendDocument(
        TelegramMessengerService|WappiMessengerService|WappiErfoxMessengerService $service,
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        UploadedFile $file,
        ?string $caption = null,
    ): MessengerMessage {
        $path = $file->getRealPath();
        if (! is_string($path) || $path === '') {
            throw new \RuntimeException(__('Не удалось прочитать файл.'));
        }

        $mime = (string) $file->getMimeType();
        if (str_starts_with($mime, 'image/')) {
            return $service->sendImageMessage(
                $integration,
                $conversation,
                $path,
                $file->getClientOriginalName() ?: 'image.jpg',
                $mime,
                $caption !== null && trim($caption) !== '' ? trim($caption) : null,
            );
        }

        return $service->sendDocumentMessage(
            $integration,
            $conversation,
            $path,
            $file->getClientOriginalName() ?: 'file',
            $mime,
            $caption !== null && trim($caption) !== '' ? trim($caption) : null,
        );
    }

    protected function blockedAttachmentExtension(string $name): bool
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return in_array($extension, ['php', 'phtml', 'exe', 'bat', 'cmd', 'js', 'html', 'htm', 'svg', 'msi'], true);
    }

    protected function dispatchQuickReply(
        FacebookMessengerService|InstagramMessengerService $service,
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        MessengerQuickReply $quickReply,
    ): void {
        if (in_array($quickReply->type, ['text', 'link'], true)) {
            $service->sendMessage($integration, $conversation, (string) $quickReply->body);

            return;
        }

        if ($quickReply->type === 'file') {
            throw new \RuntimeException(__('В этом канале можно отправить только фото.'));
        }

        if (! $quickReply->attachment_path) {
            throw new \RuntimeException(__('Файл шаблона не найден.'));
        }

        $path = Storage::disk('local')->path($quickReply->attachment_path);
        if (! is_file($path)) {
            throw new \RuntimeException(__('Файл шаблона не найден.'));
        }

        if ($quickReply->type === 'audio') {
            $service->sendAudioMessage(
                $integration,
                $conversation,
                $path,
                $quickReply->attachment_name ?: 'voice.m4a',
                $quickReply->attachment_mime,
            );

            return;
        }

        $service->sendImageMessage(
            $integration,
            $conversation,
            $path,
            $quickReply->attachment_name ?: 'image.jpg',
            $quickReply->attachment_mime,
            $quickReply->body,
        );
    }
}
