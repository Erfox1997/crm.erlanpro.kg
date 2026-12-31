<?php

namespace App\Services\WappiErfox;

use App\Enums\IntegrationProvider;
use App\Models\CompanyIntegration;
use App\Models\MessengerConversation;
use App\Models\MessengerMessage;
use App\Services\Messenger\ChatDistributionService;
use App\Services\Messenger\WhatsAppVoiceConverter;
use App\Services\Meta\MetaAttachmentService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class WappiErfoxMessengerService
{
    public function __construct(
        private WappiErfoxApiClient $api,
        private ChatDistributionService $chatDistribution,
        private MetaAttachmentService $metaAttachments,
        private WhatsAppVoiceConverter $voices,
    ) {}

    public function integrationForCompany(int $companyId): ?CompanyIntegration
    {
        return CompanyIntegration::query()
            ->where('company_id', $companyId)
            ->where('provider', IntegrationProvider::WappiErfox->value)
            ->whereNotNull('api_token')
            ->get()
            ->first(fn (CompanyIntegration $integration) => filled($integration->metadata['profile_id'] ?? null));
    }

    /**
     * @return array{metadata: array<string, mixed>}
     */
    public function connectIntegration(CompanyIntegration $integration): array
    {
        $profileId = $this->profileId($integration);
        if ($profileId === '') {
            throw new \RuntimeException(__('Укажите ID профиля Wappi Erfox.'));
        }

        $response = $this->api->get($integration, '/api/v1/profiles/'.$profileId);
        if ($response->failed()) {
            throw new \RuntimeException($this->api->errorMessage($response, __('Не удалось проверить профиль Wappi Erfox.')));
        }

        $profile = $response->json('data');
        if (! is_array($profile)) {
            throw new \RuntimeException(__('Wappi Erfox не вернул данные профиля.'));
        }

        $metadata = array_merge($integration->metadata ?? [], [
            'profile_id' => $profileId,
            'profile_name' => $profile['name'] ?? null,
            'profile_phone' => $profile['phone'] ?? null,
            'profile_status' => $profile['status'] ?? null,
            'connected_at' => now()->toIso8601String(),
        ]);

        $integration->update(['metadata' => $metadata]);

        $this->registerWebhook($integration->refresh());

        return ['metadata' => $metadata];
    }

    public function registerWebhook(CompanyIntegration $integration): void
    {
        $response = $this->api->postJson($integration, '/api/v1/webhook', [
            'profile_id' => $this->profileId($integration),
            'webhook_url' => route('webhooks.wappi-erfox.handle'),
        ]);

        if ($response->failed()) {
            throw new \RuntimeException($this->api->errorMessage($response, __('Не удалось установить webhook Wappi Erfox.')));
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handleWebhookPayload(array $payload): int
    {
        $profileId = trim((string) ($payload['profile_id'] ?? ''));
        $integration = $this->findIntegrationByProfileId($profileId);
        if (! $integration) {
            return 0;
        }

        $event = (string) ($payload['event'] ?? '');

        if ($event === 'message') {
            return $this->processIncomingMessage($integration, $payload) ? 1 : 0;
        }

        return 0;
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
        $since = $hours !== null
            ? now()->subHours($hours)
            : now()->subDays($days);
        $limit = $maxConversations ?? 20;
        $errors = [];
        $synced = 0;

        try {
            $response = $this->api->get($integration, '/api/v1/chats', [
                'profile_id' => $this->profileId($integration),
            ]);
            $response->throw();

            $chats = $response->json('data');
            if (! is_array($chats)) {
                $chats = [];
            }

            if ($priorityExternalIds !== []) {
                usort($chats, function ($a, $b) use ($priorityExternalIds) {
                    $aId = is_array($a) ? (string) ($a['chat_id'] ?? '') : '';
                    $bId = is_array($b) ? (string) ($b['chat_id'] ?? '') : '';
                    $aPriority = in_array($aId, $priorityExternalIds, true) ? 0 : 1;
                    $bPriority = in_array($bId, $priorityExternalIds, true) ? 0 : 1;

                    return $aPriority <=> $bPriority;
                });
            }

            foreach (array_slice($chats, 0, $limit) as $chat) {
                if (! is_array($chat)) {
                    continue;
                }

                $lastMessageAt = $this->parseTime($chat['last_message_at'] ?? null);
                if ($lastMessageAt && $lastMessageAt->lt($since)) {
                    continue;
                }

                if ($this->syncChatMessages($integration, $chat)) {
                    $synced++;
                }
            }
        } catch (\Throwable $e) {
            $errors[] = __('Wappi Erfox: :msg', ['msg' => $e->getMessage()]);
        }

        return [
            'synced' => $synced,
            'errors' => $errors,
        ];
    }

    public function pullConversationMessages(CompanyIntegration $integration, MessengerConversation $conversation): int
    {
        if ($conversation->channel !== IntegrationProvider::WappiErfox->value) {
            return 0;
        }

        $chat = $this->findRemoteChat($integration, $conversation);
        if ($chat === null) {
            return 0;
        }

        return $this->importChatMessages($integration, $conversation, (int) $chat['id']);
    }

    public function sendMessage(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $text,
    ): MessengerMessage {
        $body = trim($text);
        if ($body === '') {
            throw new \RuntimeException(__('Введите текст сообщения.'));
        }

        $payload = [
            'profile_id' => $this->profileId($integration),
            'body' => $body,
        ];

        $chatId = trim((string) ($conversation->external_id ?? ''));
        if ($chatId !== '' && str_contains($chatId, '@')) {
            $payload['chat_id'] = $chatId;
        } else {
            $recipient = $this->digits((string) ($conversation->participant_username ?: $conversation->participant_id));
            if ($recipient === '') {
                throw new \RuntimeException(__('Не удалось определить номер получателя.'));
            }
            $payload['recipient'] = $recipient;
        }

        $response = $this->api->postJson($integration, '/api/v1/messages', $payload);
        if ($response->failed()) {
            throw new \RuntimeException($this->api->errorMessage($response, __('Не удалось отправить сообщение через Wappi Erfox.')));
        }

        $messageId = trim((string) ($response->json('data.id') ?? ''));
        $remoteChatId = trim((string) ($response->json('data.chat_id') ?? ''));
        if ($remoteChatId !== '' && $conversation->external_id !== $remoteChatId) {
            $conversation->update(['external_id' => $remoteChatId]);
        }

        $message = MessengerMessage::query()->create([
            'company_id' => $integration->company_id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => 'outbound',
            'external_id' => $messageId !== '' ? $messageId : null,
            'body' => $body,
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        $conversation->update(['last_message_at' => now()]);

        return $message;
    }

    public function sendImageMessage(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $filePath,
        string $originalName,
        ?string $mimeType = null,
        ?string $caption = null,
    ): MessengerMessage {
        return $this->sendFile(
            $integration,
            $conversation,
            $filePath,
            $originalName,
            $mimeType,
            $caption,
            false,
            'image',
        );
    }

    public function sendDocumentMessage(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $filePath,
        string $originalName,
        ?string $mimeType = null,
        ?string $caption = null,
    ): MessengerMessage {
        return $this->sendFile(
            $integration,
            $conversation,
            $filePath,
            $originalName,
            $mimeType,
            $caption,
            false,
            'file',
        );
    }

    public function sendAudioMessage(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $filePath,
        string $originalName,
        ?string $mimeType = null,
    ): MessengerMessage {
        [$preparedPath, $preparedName, $preparedMime, $cleanup] = $this->voices->prepare(
            $filePath,
            $originalName,
            $mimeType,
        );

        try {
            return $this->sendFile(
                $integration,
                $conversation,
                $preparedPath,
                $preparedName,
                $preparedMime,
                null,
                true,
                'audio',
            );
        } finally {
            if ($cleanup && is_file($preparedPath)) {
                @unlink($preparedPath);
            }
        }
    }

    public function fetchAndStoreMessageMedia(
        CompanyIntegration $integration,
        MessengerMessage $message,
        int $index,
    ): ?string {
        $attachments = $message->normalizedAttachments();
        $attachment = $attachments[$index] ?? null;
        if (! is_array($attachment)) {
            return null;
        }

        $existing = trim((string) ($attachment['storage_path'] ?? ''));
        if ($existing !== '' && $this->metaAttachments->resolveLocalStoragePath($existing)) {
            return $existing;
        }

        $stored = $this->downloadRemoteMedia(
            $integration,
            (string) $message->external_id,
            (string) ($attachment['name'] ?? ''),
            (string) ($attachment['mime_type'] ?? ''),
        );
        if ($stored === null) {
            return null;
        }

        $attachments[$index] = array_merge($attachment, [
            'storage_path' => $stored,
        ]);
        $message->update(['attachments' => $attachments]);

        return $stored;
    }

    public function ownProfilePhone(?CompanyIntegration $integration): ?string
    {
        if (! $integration) {
            return null;
        }

        $phone = $this->digits((string) ($integration->metadata['profile_phone'] ?? ''));

        return $phone !== '' ? $phone : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function processIncomingMessage(CompanyIntegration $integration, array $payload): bool
    {
        $message = is_array($payload['message'] ?? null) ? $payload['message'] : [];
        $externalId = trim((string) ($message['id'] ?? ''));
        $chatId = trim((string) ($payload['chat_id'] ?? ''));
        $phone = $this->digits((string) ($payload['phone'] ?? $chatId));

        if ($externalId === '' || ($chatId === '' && $phone === '')) {
            return false;
        }

        $conversation = $this->findOrCreateConversation(
            $integration,
            $chatId !== '' ? $chatId : $phone,
            $phone !== '' ? $phone : $chatId,
            $phone !== '' ? $phone : null,
            $this->nullableString($payload['name'] ?? null),
        );

        $this->chatDistribution->assignIfNew($conversation);

        $existing = MessengerMessage::query()
            ->where('messenger_conversation_id', $conversation->id)
            ->where('external_id', $externalId)
            ->first();

        if ($existing) {
            return false;
        }

        $type = (string) ($message['type'] ?? 'text');
        $body = trim((string) ($message['body'] ?? ''));
        $attachments = $this->attachmentsFromRemoteMessage($integration, $message);
        if ($body === '' && $attachments === null) {
            $body = $this->fallbackBodyForType($type);
        }

        $sentAt = $this->timestampToCarbon($message['timestamp'] ?? null) ?? now();
        if ($conversation->skipsRestoredMessage($sentAt)) {
            return false;
        }

        MessengerMessage::query()->create([
            'company_id' => $integration->company_id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => 'inbound',
            'external_id' => $externalId,
            'body' => $body,
            'attachments' => $attachments,
            'status' => 'received',
            'sent_at' => $sentAt,
        ]);

        $conversation->update(['last_message_at' => $sentAt]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $chat
     */
    protected function syncChatMessages(CompanyIntegration $integration, array $chat): bool
    {
        $remoteId = (int) ($chat['id'] ?? 0);
        $chatJid = trim((string) ($chat['chat_id'] ?? ''));
        $phone = $this->digits((string) ($chat['phone'] ?? $chatJid));
        if ($remoteId < 1 || ($chatJid === '' && $phone === '')) {
            return false;
        }

        $conversation = $this->findOrCreateConversation(
            $integration,
            $chatJid !== '' ? $chatJid : $phone,
            $phone !== '' ? $phone : $chatJid,
            $phone !== '' ? $phone : null,
            $this->nullableString($chat['name'] ?? null),
        );

        $this->chatDistribution->assignIfNew($conversation);
        $this->importChatMessages($integration, $conversation, $remoteId);

        return true;
    }

    protected function importChatMessages(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        int $remoteChatId,
    ): int {
        try {
            $response = $this->api->get($integration, '/api/v1/chats/'.$remoteChatId.'/messages');
            if ($response->failed()) {
                return 0;
            }
        } catch (\Throwable $e) {
            Log::warning('Wappi Erfox chat history request failed', [
                'conversation_id' => $conversation->id,
                'chat_id' => $remoteChatId,
                'message' => $e->getMessage(),
            ]);

            return 0;
        }

        $messages = $response->json('data');
        if (! is_array($messages)) {
            return 0;
        }

        $imported = 0;
        $lastSentAt = $conversation->last_message_at;

        foreach ($messages as $message) {
            if (! is_array($message)) {
                continue;
            }

            $externalId = trim((string) ($message['id'] ?? ''));
            if ($externalId === '') {
                continue;
            }

            $exists = MessengerMessage::query()
                ->where('messenger_conversation_id', $conversation->id)
                ->where('external_id', $externalId)
                ->exists();

            if ($exists) {
                continue;
            }

            $direction = ((string) ($message['direction'] ?? 'in')) === 'out' ? 'outbound' : 'inbound';
            $type = (string) ($message['type'] ?? 'text');
            $body = trim((string) ($message['body'] ?? ''));
            $attachments = $this->attachmentsFromRemoteMessage($integration, $message);
            if ($body === '' && $attachments === null) {
                $body = $this->fallbackBodyForType($type);
            }

            $sentAt = $this->parseTime($message['sent_at'] ?? null) ?? now();
            if ($conversation->skipsRestoredMessage($sentAt)) {
                continue;
            }

            MessengerMessage::query()->create([
                'company_id' => $integration->company_id,
                'messenger_conversation_id' => $conversation->id,
                'direction' => $direction,
                'external_id' => $externalId,
                'body' => $body,
                'attachments' => $attachments,
                'status' => $direction === 'outbound' ? 'sent' : 'received',
                'sent_at' => $sentAt,
            ]);

            $imported++;
            if ($lastSentAt === null || $sentAt->gt($lastSentAt)) {
                $lastSentAt = $sentAt;
            }
        }

        if ($imported > 0 && $lastSentAt) {
            $conversation->update(['last_message_at' => $lastSentAt]);
        }

        return $imported;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function findRemoteChat(CompanyIntegration $integration, MessengerConversation $conversation): ?array
    {
        $response = $this->api->get($integration, '/api/v1/chats', [
            'profile_id' => $this->profileId($integration),
        ]);

        if ($response->failed()) {
            return null;
        }

        $chats = $response->json('data');
        if (! is_array($chats)) {
            return null;
        }

        $needles = array_values(array_filter([
            trim((string) $conversation->external_id),
            trim((string) $conversation->participant_id),
            $this->digits((string) $conversation->participant_username),
        ]));

        foreach ($chats as $chat) {
            if (! is_array($chat)) {
                continue;
            }

            $chatJid = trim((string) ($chat['chat_id'] ?? ''));
            $phone = $this->digits((string) ($chat['phone'] ?? ''));

            foreach ($needles as $needle) {
                if ($needle !== '' && ($needle === $chatJid || $this->digits($needle) === $phone)) {
                    return $chat;
                }
            }
        }

        return null;
    }

    protected function findOrCreateConversation(
        CompanyIntegration $integration,
        string $chatId,
        string $participantId,
        ?string $participantPhone,
        ?string $participantName,
    ): MessengerConversation {
        $existing = MessengerConversation::query()
            ->where('company_id', $integration->company_id)
            ->where('channel', IntegrationProvider::WappiErfox->value)
            ->where(function ($query) use ($chatId, $participantId, $participantPhone) {
                $query->where('participant_id', $participantId)
                    ->orWhere('external_id', $chatId)
                    ->orWhere('participant_id', $chatId);

                if ($participantPhone) {
                    $query->orWhere('participant_username', $participantPhone)
                        ->orWhere('participant_id', $participantPhone);
                }
            })
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->first();

        if ($existing) {
            $updates = [];
            if (! $existing->external_id && $chatId !== '') {
                $updates['external_id'] = $chatId;
            }
            if ($participantName && $existing->participant_name !== $participantName) {
                $updates['participant_name'] = $participantName;
            }
            if ($participantPhone && $existing->participant_username !== $participantPhone) {
                $updates['participant_username'] = $participantPhone;
            }
            if (! $existing->company_integration_id) {
                $updates['company_integration_id'] = $integration->id;
            }
            if ($updates !== []) {
                $existing->update($updates);
            }

            return $existing;
        }

        return MessengerConversation::query()->create([
            'company_id' => $integration->company_id,
            'company_integration_id' => $integration->id,
            'channel' => IntegrationProvider::WappiErfox->value,
            'external_id' => $chatId,
            'participant_id' => $participantId,
            'participant_name' => $participantName,
            'participant_username' => $participantPhone,
        ]);
    }

    protected function findIntegrationByProfileId(string $profileId): ?CompanyIntegration
    {
        if ($profileId === '') {
            return null;
        }

        return CompanyIntegration::query()
            ->where('provider', IntegrationProvider::WappiErfox->value)
            ->whereNotNull('api_token')
            ->get()
            ->first(fn (CompanyIntegration $integration) => ($integration->metadata['profile_id'] ?? null) === $profileId);
    }

    protected function profileId(CompanyIntegration $integration): string
    {
        return trim((string) ($integration->metadata['profile_id'] ?? ''));
    }

    protected function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    protected function nullableString(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text !== '' ? $text : null;
    }

    protected function sendFile(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $filePath,
        string $originalName,
        ?string $mimeType,
        ?string $caption,
        bool $ptt,
        string $attachmentType,
    ): MessengerMessage {
        if (! is_file($filePath)) {
            throw new \RuntimeException(__('Не удалось прочитать файл.'));
        }

        $fields = [
            'profile_id' => $this->profileId($integration),
            'ptt' => $ptt ? '1' : '0',
        ];

        $caption = trim((string) $caption);
        if ($caption !== '') {
            $fields['body'] = $caption;
        }

        $chatId = trim((string) ($conversation->external_id ?? ''));
        if ($chatId !== '' && str_contains($chatId, '@')) {
            $fields['chat_id'] = $chatId;
        } else {
            $recipient = $this->digits((string) ($conversation->participant_username ?: $conversation->participant_id));
            if ($recipient === '') {
                throw new \RuntimeException(__('Не удалось определить номер получателя.'));
            }
            $fields['recipient'] = $recipient;
        }

        $response = $this->api->postFile($integration, '/api/v1/messages', $fields, $filePath, $originalName, $mimeType);
        if ($response->failed()) {
            throw new \RuntimeException($this->api->errorMessage($response, __('Не удалось отправить файл через Wappi Erfox.')));
        }

        $messageId = trim((string) ($response->json('data.id') ?? ''));
        $remoteChatId = trim((string) ($response->json('data.chat_id') ?? ''));
        if ($remoteChatId !== '' && $conversation->external_id !== $remoteChatId) {
            $conversation->update(['external_id' => $remoteChatId]);
        }

        $storedPath = match ($attachmentType) {
            'image' => $this->metaAttachments->storeSentImageCopy($integration->company_id, $filePath, $originalName),
            'audio' => $this->metaAttachments->storeSentAudioCopy($integration->company_id, $filePath, $originalName),
            default => $this->metaAttachments->storeSentFileCopy($integration->company_id, $filePath, $originalName),
        };

        $message = MessengerMessage::query()->create([
            'company_id' => $integration->company_id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => 'outbound',
            'external_id' => $messageId !== '' ? $messageId : null,
            'body' => $caption,
            'attachments' => [[
                'type' => $attachmentType,
                'url' => '',
                'name' => $originalName,
                'mime_type' => $mimeType,
                'storage_path' => $storedPath,
            ]],
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        $conversation->update(['last_message_at' => now()]);

        return $message;
    }

    /**
     * @param  array<string, mixed>  $message
     * @return list<array<string, mixed>>|null
     */
    protected function attachmentsFromRemoteMessage(CompanyIntegration $integration, array $message): ?array
    {
        $type = (string) ($message['type'] ?? 'text');
        if (! ($message['has_media'] ?? false)) {
            return null;
        }

        $fileName = trim((string) ($message['file_name'] ?? ''));
        $mime = trim((string) ($message['mime'] ?? ''));
        $attachmentType = $this->attachmentTypeForMessage($type, $mime);
        $stored = $this->downloadRemoteMedia(
            $integration,
            trim((string) ($message['id'] ?? '')),
            $fileName,
            $mime,
        );

        return [[
            'type' => $attachmentType,
            'url' => '',
            'name' => $fileName !== '' ? $fileName : $this->fallbackBodyForType($type),
            'mime_type' => $mime !== '' ? $mime : null,
            'storage_path' => $stored,
        ]];
    }

    protected function downloadRemoteMedia(
        CompanyIntegration $integration,
        string $messageId,
        string $fileName,
        string $mime,
    ): ?string {
        if ($messageId === '') {
            return null;
        }

        try {
            $response = $this->api->getFile($integration, '/api/v1/media', [
                'profile_id' => $this->profileId($integration),
                'message_id' => $messageId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Wappi Erfox media download failed', [
                'message_id' => $messageId,
                'message' => $e->getMessage(),
            ]);

            return null;
        }

        if ($response->failed()) {
            return null;
        }

        $contents = $response->body();
        if ($contents === '') {
            return null;
        }

        return $this->metaAttachments->storeInboundBytes(
            $integration->company_id,
            $contents,
            $this->extensionForMedia($fileName, $mime),
        );
    }

    protected function attachmentTypeForMessage(string $type, string $mime): string
    {
        return match (true) {
            in_array($type, ['image', 'sticker'], true) || str_starts_with($mime, 'image/') => 'image',
            in_array($type, ['audio', 'voice', 'ptt'], true) || str_starts_with($mime, 'audio/') => 'audio',
            $type === 'video' || str_starts_with($mime, 'video/') => 'video',
            default => 'file',
        };
    }

    protected function extensionForMedia(string $fileName, string $mime): string
    {
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if ($extension !== '') {
            return $extension;
        }

        return match (true) {
            str_contains($mime, 'jpeg') => 'jpg',
            str_contains($mime, 'png') => 'png',
            str_contains($mime, 'webp') => 'webp',
            str_contains($mime, 'gif') => 'gif',
            str_contains($mime, 'ogg') => 'ogg',
            str_contains($mime, 'webm') => 'webm',
            str_contains($mime, 'mpeg') => 'mp3',
            str_contains($mime, 'mp4') => 'm4a',
            str_contains($mime, 'pdf') => 'pdf',
            default => 'bin',
        };
    }

    protected function fallbackBodyForType(string $type): string
    {
        return match ($type) {
            'image' => __('Фото'),
            'audio', 'voice', 'ptt' => __('Голосовое сообщение'),
            'video' => __('Видео'),
            'document', 'file' => __('Файл'),
            'call' => __('Пропущенный аудиозвонок'),
            default => __('Сообщение'),
        };
    }

    protected function timestampToCarbon(mixed $timestamp): ?Carbon
    {
        if (! is_numeric($timestamp)) {
            return null;
        }

        return Carbon::createFromTimestamp((int) $timestamp);
    }

    protected function parseTime(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
