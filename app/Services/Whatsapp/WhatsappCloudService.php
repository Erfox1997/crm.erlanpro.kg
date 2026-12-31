<?php

namespace App\Services\Whatsapp;

use App\Enums\IntegrationProvider;
use App\Models\CompanyIntegration;
use App\Models\MessengerConversation;
use App\Models\MessengerMessage;
use App\Services\Messenger\ChatDistributionService;
use App\Services\Meta\ConversationReplyWindow;
use App\Services\Meta\MetaAttachmentService;
use App\Services\Meta\MetaMessagingSupport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsappCloudService
{
    public function __construct(
        private ChatDistributionService $chatDistribution,
        private MetaAttachmentService $metaAttachments,
    ) {}

    public function integrationForCompany(int $companyId): ?CompanyIntegration
    {
        return CompanyIntegration::query()
            ->where('company_id', $companyId)
            ->where('provider', IntegrationProvider::Whatsapp->value)
            ->whereNotNull('api_token')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();
    }

    public function integrationForConversation(?MessengerConversation $conversation, int $companyId): ?CompanyIntegration
    {
        if ($conversation?->company_integration_id) {
            $integration = CompanyIntegration::query()
                ->whereKey($conversation->company_integration_id)
                ->where('company_id', $companyId)
                ->where('provider', IntegrationProvider::Whatsapp->value)
                ->whereNotNull('api_token')
                ->first();

            if ($integration) {
                return $integration;
            }
        }

        return $this->integrationForCompany($companyId);
    }

    public function envReady(): bool
    {
        return $this->credentialsFromConfig() !== null;
    }

    /**
     * @return array{api_token: string, metadata: array<string, mixed>}
     */
    public function connectFromConfig(): array
    {
        $credentials = $this->credentialsFromConfig();
        if ($credentials === null) {
            throw new \RuntimeException(__('В .env не заполнены WHATSAPP_PHONE_NUMBER_ID, WHATSAPP_BUSINESS_ACCOUNT_ID и WHATSAPP_ACCESS_TOKEN.'));
        }

        $phone = MetaMessagingSupport::client($credentials['token'])->get(
            MetaMessagingSupport::graphUrl($credentials['phone_number_id']),
            ['fields' => 'display_phone_number,verified_name'],
        );

        if (! $phone->successful()) {
            throw new \RuntimeException(MetaMessagingSupport::formatGraphError(
                $phone->json(),
                __('Meta не приняла маркер WhatsApp.'),
            ));
        }

        $subscribe = MetaMessagingSupport::client($credentials['token'])->post(
            MetaMessagingSupport::graphUrl($credentials['business_account_id'].'/subscribed_apps'),
        );

        if (! $subscribe->successful()) {
            throw new \RuntimeException(MetaMessagingSupport::formatGraphError(
                $subscribe->json(),
                __('Не удалось подписать приложение на события WhatsApp.'),
            ));
        }

        return [
            'api_token' => $credentials['token'],
            'metadata' => [
                'phone_number_id' => $credentials['phone_number_id'],
                'business_account_id' => $credentials['business_account_id'],
                'display_phone_number' => (string) ($phone->json('display_phone_number') ?? ''),
                'verified_name' => (string) ($phone->json('verified_name') ?? ''),
                'connected_via' => 'cloud_api',
            ],
        ];
    }

    public function sendMessage(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $text,
    ): MessengerMessage {
        ConversationReplyWindow::assertWhatsappWindowOpen($conversation);

        $phoneNumberId = (string) ($integration->metadata['phone_number_id'] ?? $integration->external_account_id ?? '');
        $recipient = $this->recipientFields($conversation);

        if ($phoneNumberId === '' || $recipient === []) {
            throw new \RuntimeException(__('WhatsApp не настроен: нет номера получателя.'));
        }

        $response = MetaMessagingSupport::client((string) $integration->api_token)->post(
            MetaMessagingSupport::graphUrl($phoneNumberId.'/messages'),
            [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                ...$recipient,
                'type' => 'text',
                'text' => [
                    'preview_url' => false,
                    'body' => $text,
                ],
            ],
        );

        if (! $response->successful()) {
            $this->logSendFailure($response->json(), $phoneNumberId, isset($recipient['recipient']) ? 'bsuid' : 'phone');

            throw new \RuntimeException($this->describeSendError($response->json()));
        }

        $messageId = (string) ($response->json('messages.0.id') ?? '');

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

    public function sendImageMessage(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $filePath,
        string $originalName,
        ?string $mimeType = null,
        ?string $caption = null,
    ): MessengerMessage {
        [$path, $name, $mime, $cleanup] = $this->prepareImage($filePath, $originalName, $mimeType);

        try {
            return $this->deliverMedia(
                $integration,
                $conversation,
                'image',
                $path,
                $name,
                $mime,
                $caption,
                false,
            );
        } finally {
            if ($cleanup && is_file($path)) {
                @unlink($path);
            }
        }
    }

    public function sendDocumentMessage(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $filePath,
        string $originalName,
        ?string $mimeType = null,
        ?string $caption = null,
    ): MessengerMessage {
        $mimeType = $this->normalizeMime($originalName, $mimeType);

        if (str_starts_with($mimeType, 'image/')) {
            return $this->sendImageMessage($integration, $conversation, $filePath, $originalName, $mimeType, $caption);
        }

        if (str_starts_with($mimeType, 'audio/')) {
            return $this->sendAudioMessage($integration, $conversation, $filePath, $originalName, $mimeType);
        }

        $kind = str_starts_with($mimeType, 'video/') ? 'video' : 'document';

        return $this->deliverMedia(
            $integration,
            $conversation,
            $kind,
            $filePath,
            $originalName,
            $mimeType,
            $caption,
            false,
        );
    }

    public function sendAudioMessage(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $filePath,
        string $originalName,
        ?string $mimeType = null,
    ): MessengerMessage {
        [$path, $name, $mime] = $this->prepareAudio($filePath, $originalName, $mimeType);

        try {
            return $this->deliverMedia(
                $integration,
                $conversation,
                'audio',
                $path,
                $name,
                $mime,
                null,
                true,
            );
        } finally {
            if ($path !== $filePath && is_file($path)) {
                @unlink($path);
            }
        }
    }

    public function describeSendError(?array $body): string
    {
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];
        $code = (int) ($error['code'] ?? 0);
        $details = trim((string) data_get($error, 'error_data.details', ''));

        if (
            in_array($code, [131047, 131051], true)
            || ($code === 100 && ($details === '' || strcasecmp($details, 'Invalid parameter') === 0))
        ) {
            return __('Сначала клиент должен написать на этот номер. Официальный WhatsApp принимает текст, фото, файл и голосовое только в ответ, в течение 24 часов после его сообщения.');
        }

        return match ($code) {
            131026 => __('Этот номер не зарегистрирован в WhatsApp, или сообщение не дошло.'),
            131052 => __('Файл слишком большой для WhatsApp.'),
            131053 => __('WhatsApp не принял файл: такой формат не поддерживается.'),
            190 => __('Срок доступа WhatsApp истёк. Подключите номер заново в интеграциях.'),
            default => $details !== '' && strcasecmp($details, 'Invalid parameter') !== 0
                ? $details
                : __('WhatsApp не принял сообщение.'),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handleWebhookPayload(array $payload): int
    {
        if (($payload['object'] ?? '') !== 'whatsapp_business_account') {
            return 0;
        }

        $processed = 0;

        foreach ($payload['entry'] ?? [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $entryId = (string) ($entry['id'] ?? '');

            foreach ($entry['changes'] ?? [] as $change) {
                if (! is_array($change)) {
                    continue;
                }

                $field = (string) ($change['field'] ?? '');
                $value = $change['value'] ?? null;
                if (! is_array($value)) {
                    continue;
                }

                $processed += match ($field) {
                    'messages' => $this->handleMessagesChange($value),
                    'history' => $this->handleHistoryChange($value, $entryId),
                    'smb_message_echoes' => $this->handleEchoesChange($value, $entryId),
                    'smb_app_state_sync' => $this->handleContactsChange($value, $entryId),
                    'account_update' => $this->handleAccountUpdate($value, $entryId),
                    default => 0,
                };
            }
        }

        return $processed;
    }

    /**
     * @return array{token: string, phone_number_id: string, business_account_id: string}|null
     */
    protected function credentialsFromConfig(): ?array
    {
        $token = MetaMessagingSupport::normalizeAccessToken((string) config('services.whatsapp.access_token'));
        $phoneNumberId = trim((string) config('services.whatsapp.phone_number_id'));
        $businessAccountId = trim((string) config('services.whatsapp.business_account_id'));

        if ($token === '' || $phoneNumberId === '' || $businessAccountId === '') {
            return null;
        }

        return [
            'token' => $token,
            'phone_number_id' => $phoneNumberId,
            'business_account_id' => $businessAccountId,
        ];
    }

    /**
     * @param  array<string, mixed>  $value
     */
    protected function handleMessagesChange(array $value): int
    {
        $integration = $this->findIntegrationForWebhook($value);
        if (! $integration) {
            return 0;
        }

        $processed = 0;

        foreach ($value['statuses'] ?? [] as $status) {
            if (is_array($status)) {
                $this->applyStatus($status);
            }
        }

        $contacts = is_array($value['contacts'] ?? null) ? $value['contacts'] : [];

        foreach ($value['messages'] ?? [] as $message) {
            if (! is_array($message)) {
                continue;
            }

            if ($this->storeIncomingMessage($integration, $message, $contacts)) {
                $processed++;
            }
        }

        return $processed;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    protected function handleHistoryChange(array $value, string $entryId): int
    {
        $integration = $this->findIntegrationForWebhook($value, $entryId);
        if (! $integration) {
            return 0;
        }

        $processed = 0;
        $businessPhone = preg_replace('/\D+/', '', (string) ($value['metadata']['display_phone_number'] ?? $integration->metadata['display_phone_number'] ?? '')) ?? '';

        foreach ($value['history'] ?? [] as $chunk) {
            if (! is_array($chunk)) {
                continue;
            }

            if (isset($chunk['errors'])) {
                Log::info('WhatsApp history sync declined or failed', [
                    'phone_number_id' => $integration->external_account_id,
                    'errors' => $chunk['errors'],
                ]);

                continue;
            }

            foreach ($chunk['threads'] ?? [] as $thread) {
                if (! is_array($thread)) {
                    continue;
                }

                $participantId = $this->participantId(
                    (string) ($thread['id'] ?? $thread['context']['wa_id'] ?? ''),
                    (string) ($thread['context']['user_id'] ?? ''),
                );
                $bsuid = $this->whatsappBsuid((string) ($thread['context']['user_id'] ?? ''))
                    ?: $this->whatsappBsuid((string) ($thread['id'] ?? ''));
                $username = trim((string) ($thread['context']['username'] ?? ''));

                foreach ($thread['messages'] ?? [] as $message) {
                    if (! is_array($message) || $participantId === '') {
                        continue;
                    }

                    $from = preg_replace('/\D+/', '', (string) ($message['from'] ?? '')) ?? '';
                    $outbound = $businessPhone !== '' && $from === $businessPhone;
                    if ($from === '' && filled($message['from_user_id'] ?? null)) {
                        $outbound = false;
                    }

                    if ($this->storeChatMessage(
                        $integration,
                        $participantId,
                        $username !== '' ? $username : null,
                        $message,
                        $outbound ? 'outbound' : 'inbound',
                        $bsuid,
                    )) {
                        $processed++;
                    }
                }
            }
        }

        foreach ($value['messages'] ?? [] as $message) {
            if (! is_array($message)) {
                continue;
            }

            if ($this->storeIncomingMessage($integration, $message, is_array($value['contacts'] ?? null) ? $value['contacts'] : [])) {
                $processed++;
            }
        }

        foreach ($value['message_echoes'] ?? [] as $echo) {
            if (is_array($echo) && $this->storeEchoMessage($integration, $echo)) {
                $processed++;
            }
        }

        return $processed;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    protected function handleEchoesChange(array $value, string $entryId): int
    {
        $integration = $this->findIntegrationForWebhook($value, $entryId);
        if (! $integration) {
            return 0;
        }

        $processed = 0;

        foreach ($value['message_echoes'] ?? [] as $echo) {
            if (is_array($echo) && $this->storeEchoMessage($integration, $echo)) {
                $processed++;
            }
        }

        return $processed;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    protected function handleContactsChange(array $value, string $entryId): int
    {
        $integration = $this->findIntegrationForWebhook($value, $entryId);
        if (! $integration) {
            return 0;
        }

        $processed = 0;

        foreach ($value['state_sync'] ?? [] as $row) {
            if (! is_array($row) || ($row['type'] ?? '') !== 'contact' || ($row['action'] ?? '') === 'remove') {
                continue;
            }

            $contact = is_array($row['contact'] ?? null) ? $row['contact'] : [];
            $participantId = $this->participantId(
                (string) ($contact['phone_number'] ?? ''),
                (string) ($contact['user_id'] ?? ''),
            );
            $name = trim((string) ($contact['full_name'] ?? $contact['first_name'] ?? ''));

            if ($participantId === '' || $name === '') {
                continue;
            }

            $updated = MessengerConversation::query()
                ->where('company_id', $integration->company_id)
                ->where('channel', IntegrationProvider::Whatsapp->value)
                ->where('company_integration_id', $integration->id)
                ->where('participant_id', $participantId)
                ->where(function ($query) {
                    $query->whereNull('participant_name')->orWhere('participant_name', '');
                })
                ->update(['participant_name' => $name]);

            $processed += $updated;
        }

        return $processed;
    }

    /**
     * @param  array<string, mixed>  $value
     */
    protected function handleAccountUpdate(array $value, string $entryId): int
    {
        $event = (string) ($value['event'] ?? '');
        $wabaId = (string) ($value['waba_info']['waba_id'] ?? $entryId);

        Log::info('WhatsApp account update', [
            'event' => $event,
            'waba_id' => $wabaId,
        ]);

        return 0;
    }

    /**
     * @param  array<string, mixed>  $echo
     */
    protected function storeEchoMessage(CompanyIntegration $integration, array $echo): bool
    {
        $participantId = $this->participantId(
            (string) ($echo['to'] ?? ''),
            (string) ($echo['to_user_id'] ?? ''),
        );

        if ($participantId === '') {
            return false;
        }

        return $this->storeChatMessage(
            $integration,
            $participantId,
            null,
            $echo,
            'outbound',
            $this->whatsappBsuid((string) ($echo['to_user_id'] ?? '')),
        );
    }

    /**
     * @param  array<string, mixed>  $value
     */
    protected function findIntegrationForWebhook(array $value, string $entryId = ''): ?CompanyIntegration
    {
        $phoneNumberId = (string) ($value['metadata']['phone_number_id'] ?? '');
        $integration = $this->findIntegrationByPhoneNumberId($phoneNumberId);

        if ($integration) {
            return $integration;
        }

        if ($entryId !== '') {
            $integration = CompanyIntegration::query()
                ->where('provider', IntegrationProvider::Whatsapp->value)
                ->where('metadata->business_account_id', $entryId)
                ->whereNotNull('api_token')
                ->first();

            if ($integration) {
                return $integration;
            }
        }

        Log::info('WhatsApp webhook ignored: no integration for phone number', [
            'phone_number_id' => $phoneNumberId,
            'entry_id' => $entryId,
        ]);

        return null;
    }

    protected function findIntegrationByPhoneNumberId(string $phoneNumberId): ?CompanyIntegration
    {
        if ($phoneNumberId === '') {
            return null;
        }

        return CompanyIntegration::query()
            ->where('provider', IntegrationProvider::Whatsapp->value)
            ->where('external_account_id', $phoneNumberId)
            ->whereNotNull('api_token')
            ->first();
    }

    public function conversationForPhone(
        CompanyIntegration $integration,
        string $phone,
        ?string $name = null,
        ?int $clientId = null,
    ): MessengerConversation {
        $digits = $this->whatsappPhone($phone);
        if ($digits === '') {
            throw new \RuntimeException(__('WhatsApp не настроен: нет номера получателя.'));
        }

        $conversation = $this->conversationForParticipant($integration, $digits, '', $name);

        if ($clientId && ! $conversation->client_id) {
            $conversation->update(['client_id' => $clientId]);
        }

        return $conversation->fresh() ?? $conversation;
    }

    protected function conversationForParticipant(
        CompanyIntegration $integration,
        string $participantId,
        string $bsuid,
        ?string $name,
    ): MessengerConversation {
        $query = MessengerConversation::query()
            ->where('company_id', $integration->company_id)
            ->where('channel', IntegrationProvider::Whatsapp->value)
            ->where('company_integration_id', $integration->id);

        $conversation = (clone $query)->where('participant_id', $participantId)->first();

        if (! $conversation && $bsuid !== '') {
            $conversation = (clone $query)
                ->where(function ($inner) use ($bsuid) {
                    $inner->where('participant_id', $bsuid)
                        ->orWhere('external_id', $bsuid);
                })
                ->first();
        }

        $phone = $this->whatsappPhone($participantId);

        if (! $conversation) {
            return MessengerConversation::query()->create([
                'company_id' => $integration->company_id,
                'channel' => IntegrationProvider::Whatsapp->value,
                'company_integration_id' => $integration->id,
                'participant_id' => $participantId,
                'participant_name' => $name,
                'participant_username' => $phone !== '' ? $phone : null,
                'external_id' => $bsuid !== '' ? $bsuid : null,
            ]);
        }

        $updates = [];

        if ($phone !== '' && $conversation->participant_id !== $phone) {
            $phoneTaken = (clone $query)
                ->where('participant_id', $phone)
                ->whereKeyNot($conversation->id)
                ->exists();

            if (! $phoneTaken) {
                $updates['participant_id'] = $phone;
                $updates['participant_username'] = $phone;
            }
        }

        if ($bsuid !== '' && blank($conversation->external_id)) {
            $updates['external_id'] = $bsuid;
        }

        if ($updates !== []) {
            $conversation->update($updates);
        }

        return $conversation->refresh();
    }

    protected function participantId(string $phone, string $userId): string
    {
        $phoneBsuid = $this->whatsappBsuid($phone);
        if ($phoneBsuid !== '') {
            $userId = $userId !== '' ? $userId : $phoneBsuid;
            $phone = '';
        }

        $digits = $this->whatsappPhone($phone);
        if ($digits !== '') {
            return $digits;
        }

        return $this->whatsappBsuid($userId);
    }

    /**
     * @return array{to?: string, recipient?: string}
     */
    protected function recipientFields(MessengerConversation $conversation): array
    {
        $phone = $this->whatsappPhone((string) $conversation->participant_id);
        if ($phone !== '') {
            return ['to' => $phone];
        }

        $bsuid = $this->whatsappBsuid((string) $conversation->participant_id)
            ?: $this->whatsappBsuid((string) $conversation->external_id);

        return $bsuid !== '' ? ['recipient' => $bsuid] : [];
    }

    protected function whatsappPhone(string $value): string
    {
        if ($this->whatsappBsuid($value) !== '') {
            return '';
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';
        $length = strlen($digits);

        return $length >= 8 && $length <= 15 ? $digits : '';
    }

    protected function whatsappBsuid(string $value): string
    {
        $value = trim($value);

        return preg_match('/^[A-Za-z]{2}(?:\.ENT)?\.[A-Za-z0-9]{6,128}$/', $value) === 1
            ? $value
            : '';
    }

    protected function deliverMedia(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $kind,
        string $filePath,
        string $fileName,
        string $mimeType,
        ?string $caption,
        bool $voice,
    ): MessengerMessage {
        ConversationReplyWindow::assertWhatsappWindowOpen($conversation);

        $phoneNumberId = (string) ($integration->metadata['phone_number_id'] ?? $integration->external_account_id ?? '');
        $recipient = $this->recipientFields($conversation);

        if ($phoneNumberId === '' || $recipient === []) {
            throw new \RuntimeException(__('WhatsApp не настроен: нет номера получателя.'));
        }

        $mediaId = $this->uploadMedia($integration, $phoneNumberId, $filePath, $fileName, $mimeType);
        $media = ['id' => $mediaId];
        $caption = trim((string) $caption);

        if ($caption !== '' && $kind !== 'audio') {
            $media['caption'] = $caption;
        }

        if ($kind === 'document') {
            $media['filename'] = $fileName;
        }

        if ($kind === 'audio' && $voice) {
            $media['voice'] = true;
        }

        $response = MetaMessagingSupport::client((string) $integration->api_token)
            ->timeout(60)
            ->post(MetaMessagingSupport::graphUrl($phoneNumberId.'/messages'), [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                ...$recipient,
                'type' => $kind,
                $kind => $media,
            ]);

        if (! $response->successful()) {
            $this->logSendFailure($response->json(), $phoneNumberId, isset($recipient['recipient']) ? 'bsuid' : 'phone');

            throw new \RuntimeException($this->describeSendError($response->json()));
        }

        $storedPath = $kind === 'image'
            ? app(MetaAttachmentService::class)->storeSentImageCopy($integration->company_id, $filePath, $fileName)
            : app(MetaAttachmentService::class)->storeSentFileCopy($integration->company_id, $filePath, $fileName);

        $messageId = (string) ($response->json('messages.0.id') ?? '');

        return MessengerMessage::query()->create([
            'company_id' => $integration->company_id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => 'outbound',
            'external_id' => $messageId !== '' ? $messageId : null,
            'body' => $caption,
            'attachments' => [[
                'type' => $kind === 'document' ? 'file' : $kind,
                'url' => '',
                'name' => $fileName,
                'mime_type' => $mimeType,
                'storage_path' => $storedPath,
            ]],
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }

    protected function uploadMedia(
        CompanyIntegration $integration,
        string $phoneNumberId,
        string $filePath,
        string $fileName,
        string $mimeType,
    ): string {
        $contents = file_get_contents($filePath);

        if (! is_string($contents) || $contents === '') {
            throw new \RuntimeException(__('Не удалось прочитать файл.'));
        }

        $response = MetaMessagingSupport::client((string) $integration->api_token)
            ->timeout(120)
            ->attach('file', $contents, $fileName, ['Content-Type' => $mimeType])
            ->post(MetaMessagingSupport::graphUrl($phoneNumberId.'/media'), [
                'messaging_product' => 'whatsapp',
                'type' => $mimeType,
            ]);

        $mediaId = (string) ($response->json('id') ?? '');

        if (! $response->successful() || $mediaId === '') {
            $this->logSendFailure($response->json(), $phoneNumberId, 'media');

            throw new \RuntimeException($this->describeSendError($response->json()));
        }

        return $mediaId;
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: bool}
     */
    protected function prepareImage(string $filePath, string $originalName, ?string $mimeType): array
    {
        if (! is_file($filePath)) {
            throw new \RuntimeException(__('Не удалось прочитать изображение.'));
        }

        $mimeType = $this->imageMime($originalName, $mimeType);
        $cleanup = false;

        if (! in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            [$filePath, $originalName, $mimeType] = $this->convertImageToJpeg($filePath);
            $cleanup = true;
        }

        if (filesize($filePath) > 5 * 1024 * 1024) {
            $compressed = $this->compressJpeg($filePath);
            if ($cleanup && is_file($filePath)) {
                @unlink($filePath);
            }
            $filePath = $compressed;
            $originalName = 'photo.jpg';
            $mimeType = 'image/jpeg';
            $cleanup = true;
        }

        if (filesize($filePath) > 5 * 1024 * 1024) {
            if ($cleanup) {
                @unlink($filePath);
            }

            throw new \RuntimeException(__('Фото больше 5 МБ. WhatsApp такое фото не принимает.'));
        }

        return [$filePath, $originalName, $mimeType, $cleanup];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    protected function prepareAudio(string $filePath, string $originalName, ?string $mimeType): array
    {
        if (! is_file($filePath)) {
            throw new \RuntimeException(__('Не удалось прочитать аудиофайл.'));
        }

        if (! $this->canTranscodeWithFfmpeg()) {
            throw new \RuntimeException(__('Для голосовых WhatsApp нужен ffmpeg на сервере.'));
        }

        $outputPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('wa_voice_', true).'.ogg';
        $command = sprintf(
            'ffmpeg -y -i %s -vn -map_metadata -1 -c:a libopus -application voip -b:a 32k -vbr on -compression_level 10 -ac 1 -ar 48000 %s 2>&1',
            escapeshellarg($filePath),
            escapeshellarg($outputPath),
        );

        if ($this->runShellCommand($command) === 0 && is_file($outputPath) && filesize($outputPath) >= 256 && $this->isOggFile($outputPath)) {
            return [$outputPath, 'voice.ogg', 'audio/ogg'];
        }

        if (is_file($outputPath)) {
            @unlink($outputPath);
        }

        throw new \RuntimeException(__('Не удалось подготовить голосовое для WhatsApp.'));
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    protected function convertImageToJpeg(string $filePath): array
    {
        $outputPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('wa_photo_', true).'.jpg';

        if (function_exists('imagecreatefromstring')) {
            $image = @imagecreatefromstring((string) file_get_contents($filePath));
            if ($image !== false) {
                imagejpeg($image, $outputPath, 85);
                imagedestroy($image);
                if (is_file($outputPath) && filesize($outputPath) > 0) {
                    return [$outputPath, 'photo.jpg', 'image/jpeg'];
                }
            }
        }

        if ($this->canTranscodeWithFfmpeg()) {
            $command = sprintf(
                'ffmpeg -y -i %s -frames:v 1 -q:v 3 %s 2>&1',
                escapeshellarg($filePath),
                escapeshellarg($outputPath),
            );
            if ($this->runShellCommand($command) === 0 && is_file($outputPath) && filesize($outputPath) > 0) {
                return [$outputPath, 'photo.jpg', 'image/jpeg'];
            }
        }

        if (is_file($outputPath)) {
            @unlink($outputPath);
        }

        throw new \RuntimeException(__('Официальный WhatsApp принимает фото JPEG, PNG или WebP.'));
    }

    protected function compressJpeg(string $filePath): string
    {
        $outputPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('wa_photo_', true).'.jpg';

        if (function_exists('imagecreatefromstring')) {
            $image = @imagecreatefromstring((string) file_get_contents($filePath));
            if ($image !== false) {
                imagejpeg($image, $outputPath, 70);
                imagedestroy($image);
                if (is_file($outputPath) && filesize($outputPath) > 0 && filesize($outputPath) <= 5 * 1024 * 1024) {
                    return $outputPath;
                }
            }
        }

        if (is_file($outputPath)) {
            @unlink($outputPath);
        }

        throw new \RuntimeException(__('Фото больше 5 МБ. WhatsApp такое фото не принимает.'));
    }

    protected function imageMime(string $originalName, ?string $mimeType): string
    {
        $mimeType = strtolower((string) $mimeType);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        return match (true) {
            str_contains($mimeType, 'png') || $extension === 'png' => 'image/png',
            str_contains($mimeType, 'webp') || $extension === 'webp' => 'image/webp',
            str_contains($mimeType, 'gif') || $extension === 'gif' => 'image/gif',
            default => 'image/jpeg',
        };
    }

    protected function normalizeMime(string $originalName, ?string $mimeType): string
    {
        $mimeType = strtolower(trim((string) $mimeType));
        if ($mimeType !== '' && $mimeType !== 'application/octet-stream') {
            return $mimeType;
        }

        return match (strtolower(pathinfo($originalName, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'txt' => 'text/plain',
            'mp4' => 'video/mp4',
            '3gp' => 'video/3gpp',
            'ogg', 'opus' => 'audio/ogg',
            'mp3' => 'audio/mpeg',
            'm4a' => 'audio/mp4',
            default => 'application/octet-stream',
        };
    }

    protected function canTranscodeWithFfmpeg(): bool
    {
        if (! function_exists('exec') && ! function_exists('proc_open')) {
            return false;
        }

        return $this->runShellCommand('ffmpeg -version 2>&1') === 0;
    }

    protected function runShellCommand(string $command): int
    {
        if (function_exists('exec')) {
            $output = [];
            $code = 1;
            @exec($command, $output, $code);

            return (int) $code;
        }

        if (! function_exists('proc_open')) {
            return 1;
        }

        $process = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            return 1;
        }

        fclose($pipes[0]);
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return (int) proc_close($process);
    }

    protected function isOggFile(string $filePath): bool
    {
        $handle = @fopen($filePath, 'rb');
        if (! is_resource($handle)) {
            return false;
        }

        $header = fread($handle, 4);
        fclose($handle);

        return $header === 'OggS';
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    protected function logSendFailure(?array $body, string $phoneNumberId, string $kind): void
    {
        Log::warning('WhatsApp send failed', [
            'code' => (int) data_get($body, 'error.code', 0),
            'details' => data_get($body, 'error.error_data.details'),
            'phone_number_id' => $phoneNumberId,
            'recipient_kind' => $kind,
        ]);
    }

    /**
     * @param  array<string, mixed>  $status
     */
    protected function applyStatus(array $status): void
    {
        $externalId = (string) ($status['id'] ?? '');
        $state = (string) ($status['status'] ?? '');

        if ($externalId === '' || $state === '') {
            return;
        }

        MessengerMessage::query()
            ->where('external_id', $externalId)
            ->update(['status' => $state]);
    }

    /**
     * @param  array<string, mixed>  $message
     * @param  list<mixed>  $contacts
     */
    protected function storeIncomingMessage(
        CompanyIntegration $integration,
        array $message,
        array $contacts,
    ): bool {
        $externalId = (string) ($message['id'] ?? '');
        $from = $this->participantId(
            (string) ($message['from'] ?? ''),
            (string) ($message['from_user_id'] ?? ''),
        );
        $bsuid = $this->whatsappBsuid((string) ($message['from_user_id'] ?? ''))
            ?: $this->whatsappBsuid((string) ($message['from'] ?? ''));

        if ($externalId === '' || $from === '') {
            return false;
        }

        $name = null;
        foreach ($contacts as $contact) {
            if (! is_array($contact)) {
                continue;
            }

            $contactId = $this->participantId(
                (string) ($contact['wa_id'] ?? ''),
                (string) ($contact['user_id'] ?? ''),
            );
            $contactBsuid = $this->whatsappBsuid((string) ($contact['user_id'] ?? ''));
            if ($contactId === $from || ($bsuid !== '' && $contactBsuid === $bsuid)) {
                $name = trim((string) ($contact['profile']['name'] ?? $contact['profile']['username'] ?? ''));
                break;
            }
        }

        return $this->storeChatMessage(
            $integration,
            $from,
            $name !== '' ? $name : null,
            $message,
            'inbound',
            $bsuid,
        );
    }

    /**
     * @param  array<string, mixed>  $message
     */
    protected function storeChatMessage(
        CompanyIntegration $integration,
        string $participantId,
        ?string $name,
        array $message,
        string $direction,
        string $bsuid = '',
    ): bool {
        $externalId = (string) ($message['id'] ?? '');
        $bsuid = $this->whatsappBsuid($bsuid) ?: $this->whatsappBsuid($participantId);

        if ($externalId === '' || $participantId === '') {
            return false;
        }

        $conversation = $this->conversationForParticipant($integration, $participantId, $bsuid, $name);

        if ($name && blank($conversation->participant_name)) {
            $conversation->update([
                'participant_name' => $name,
            ]);
        }

        $this->chatDistribution->assignIfNew($conversation);

        if (
            MessengerMessage::query()
                ->where('messenger_conversation_id', $conversation->id)
                ->where('external_id', $externalId)
                ->exists()
        ) {
            return false;
        }

        $attachments = $this->attachmentsFromIncomingMessage($message);
        $body = $attachments === []
            ? $this->messageBody($message)
            : $this->incomingCaption($message);

        if ($direction === 'outbound') {
            $absorbed = MessengerMessage::absorbOutboundEcho(
                $conversation->id,
                $body,
                $externalId,
                $attachments !== [],
            );
            if ($absorbed) {
                return false;
            }
        }

        $sentAt = isset($message['timestamp'])
            ? Carbon::createFromTimestamp((int) $message['timestamp'])
            : now();

        if ($conversation->skipsRestoredMessage($sentAt)) {
            return false;
        }

        $status = $direction === 'outbound'
            ? strtolower((string) ($message['history_context']['status'] ?? 'sent'))
            : 'received';

        $stored = MessengerMessage::query()->create([
            'company_id' => $integration->company_id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => $direction,
            'external_id' => $externalId,
            'body' => $body,
            'attachments' => $attachments !== [] ? $attachments : null,
            'status' => $status !== '' ? $status : ($direction === 'outbound' ? 'sent' : 'received'),
            'sent_at' => $sentAt,
        ]);

        if ($attachments !== []) {
            $this->fetchAndStoreMessageMedia($integration, $stored, 0);
        }

        if (! $conversation->last_message_at || $sentAt->greaterThan($conversation->last_message_at)) {
            $conversation->update(['last_message_at' => $sentAt]);
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    protected function messageBody(array $message): string
    {
        $type = (string) ($message['type'] ?? 'text');

        if ($type === 'text') {
            return (string) ($message['text']['body'] ?? '');
        }

        $caption = '';
        $typed = $message[$type] ?? null;
        if (is_array($typed)) {
            $caption = trim((string) ($typed['caption'] ?? $typed['body'] ?? ''));
        }

        $label = match ($type) {
            'image', 'media_placeholder' => __('Фото'),
            'audio', 'voice' => __('Голосовое сообщение'),
            'video' => __('Видео'),
            'document' => __('Файл'),
            'sticker' => __('Стикер'),
            'location' => __('Геолокация'),
            'contacts' => __('Контакт'),
            'revoke' => __('Сообщение удалено'),
            'edit' => __('Сообщение изменено'),
            default => __('Сообщение'),
        };

        return $caption !== '' ? $label.': '.$caption : $label;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    protected function incomingCaption(array $message): string
    {
        $type = (string) ($message['type'] ?? '');
        $typed = $message[$type] ?? null;

        if (! is_array($typed)) {
            return '';
        }

        return trim((string) ($typed['caption'] ?? ''));
    }

    /**
     * @param  array<string, mixed>  $message
     * @return list<array{type: string, url: string, name: string, mime_type: ?string, media_id: string}>
     */
    protected function attachmentsFromIncomingMessage(array $message): array
    {
        $type = (string) ($message['type'] ?? '');
        $mapped = match ($type) {
            'audio', 'voice' => 'audio',
            'image', 'sticker' => 'image',
            'video' => 'video',
            'document' => 'file',
            default => null,
        };

        if ($mapped === null) {
            return [];
        }

        $payload = $message[$type] ?? null;
        if (! is_array($payload)) {
            return [];
        }

        $mediaId = trim((string) ($payload['id'] ?? ''));
        if ($mediaId === '') {
            return [];
        }

        $mime = trim((string) ($payload['mime_type'] ?? ''));
        $name = trim((string) ($payload['filename'] ?? ''));
        if ($name === '') {
            $name = match ($mapped) {
                'audio' => 'voice.ogg',
                'image' => $type === 'sticker' ? 'sticker.webp' : 'photo.jpg',
                'video' => 'video.mp4',
                default => 'file',
            };
        }

        return [[
            'type' => $mapped,
            'url' => '',
            'name' => $name,
            'mime_type' => $mime !== '' ? $mime : null,
            'media_id' => $mediaId,
        ]];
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

        $existing = (string) ($attachment['storage_path'] ?? '');
        if ($existing !== '' && $this->metaAttachments->resolveLocalStoragePath($existing) !== null) {
            return $existing;
        }

        $mediaId = trim((string) ($attachment['media_id'] ?? ''));
        if ($mediaId === '') {
            return null;
        }

        try {
            [$contents, $mime] = $this->downloadMediaBytes($integration, $mediaId);
        } catch (\Throwable $e) {
            Log::warning('WhatsApp media download failed', [
                'message_id' => $message->id,
                'media_id' => $mediaId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        $mime = $mime !== '' ? $mime : (string) ($attachment['mime_type'] ?? '');
        $stored = $this->metaAttachments->storeInboundBytes(
            (int) $integration->company_id,
            $contents,
            $this->extensionForMedia($mime, (string) ($attachment['name'] ?? ''), (string) ($attachment['type'] ?? 'file')),
        );

        $attachments[$index]['storage_path'] = $stored;
        $attachments[$index]['url'] = '';
        if ($mime !== '') {
            $attachments[$index]['mime_type'] = $mime;
        }

        $message->update(['attachments' => $attachments]);

        return $stored;
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function downloadMediaBytes(CompanyIntegration $integration, string $mediaId): array
    {
        $token = MetaMessagingSupport::normalizeAccessToken((string) $integration->api_token);
        $meta = MetaMessagingSupport::client($token)
            ->timeout(30)
            ->get(MetaMessagingSupport::graphUrl($mediaId));

        if (! $meta->successful()) {
            throw new \RuntimeException($this->describeSendError($meta->json()));
        }

        $url = trim((string) ($meta->json('url') ?? ''));
        if ($url === '' || ! str_starts_with($url, 'https://')) {
            throw new \RuntimeException(__('WhatsApp не отдал файл.'));
        }

        $file = Http::withToken($token)
            ->timeout(60)
            ->withHeaders(['User-Agent' => 'CRM-ErlanPro/1.0'])
            ->get($url);

        $contents = $file->body();
        if (! $file->successful() || $contents === '') {
            throw new \RuntimeException(__('Не удалось скачать файл WhatsApp.'));
        }

        if (strlen($contents) > 100 * 1024 * 1024) {
            throw new \RuntimeException(__('Файл слишком большой для WhatsApp.'));
        }

        return [$contents, trim((string) ($meta->json('mime_type') ?? ''))];
    }

    protected function extensionForMedia(string $mime, string $name, string $type): string
    {
        $fromName = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($fromName !== '' && strlen($fromName) <= 8 && preg_match('/^[a-z0-9]+$/', $fromName) === 1) {
            return $fromName;
        }

        $mime = strtolower(trim(explode(';', $mime)[0]));

        return match ($mime) {
            'audio/ogg', 'audio/opus' => 'ogg',
            'audio/mpeg' => 'mp3',
            'audio/mp4', 'audio/aac' => 'm4a',
            'audio/webm' => 'webm',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'video/mp4' => 'mp4',
            'application/pdf' => 'pdf',
            default => match ($type) {
                'audio' => 'ogg',
                'image' => 'jpg',
                'video' => 'mp4',
                default => 'bin',
            },
        };
    }

    /**
     * @return list<array{id: string, name: string, language: string, status: string, category: string, body: string, variables: list<string>}>
     */
    public function listTemplates(CompanyIntegration $integration): array
    {
        $wabaId = $this->wabaId($integration);
        $response = MetaMessagingSupport::client((string) $integration->api_token)->get(
            MetaMessagingSupport::graphUrl($wabaId.'/message_templates'),
            [
                'fields' => 'id,name,language,status,category,components',
                'limit' => 100,
            ],
        );

        if (! $response->successful()) {
            throw new \RuntimeException(MetaMessagingSupport::formatGraphError(
                $response->json(),
                __('Не удалось получить шаблоны WhatsApp.'),
            ));
        }

        $templates = [];
        foreach ($response->json('data') ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }

            $body = $this->templateBody($row);
            $templates[] = [
                'id' => (string) ($row['id'] ?? ''),
                'name' => (string) ($row['name'] ?? ''),
                'language' => (string) ($row['language'] ?? ''),
                'status' => strtoupper((string) ($row['status'] ?? '')),
                'category' => strtoupper((string) ($row['category'] ?? '')),
                'body' => $body,
                'variables' => $this->templateVariables($body),
            ];
        }

        return $templates;
    }

    /**
     * @param  array{name: string, language: string, category: string, body: string, examples?: list<string>}  $input
     * @return array{id: string, status: string}
     */
    public function createTemplate(CompanyIntegration $integration, array $input): array
    {
        $name = strtolower(trim($input['name']));
        $language = trim($input['language']);
        $category = strtoupper(trim($input['category']));
        $body = trim($input['body']);
        $variables = $this->templateVariables($body);
        $examples = array_values($input['examples'] ?? []);

        if ($variables !== [] && count($examples) < count($variables)) {
            throw new \RuntimeException(__('Для каждого поля шаблона нужен пример значения.'));
        }

        $component = [
            'type' => 'BODY',
            'text' => $body,
        ];

        if ($variables !== []) {
            $component['example'] = [
                'body_text' => [array_slice($examples, 0, count($variables))],
            ];
        }

        $response = MetaMessagingSupport::client((string) $integration->api_token)->post(
            MetaMessagingSupport::graphUrl($this->wabaId($integration).'/message_templates'),
            [
                'name' => $name,
                'language' => $language,
                'category' => $category,
                'components' => [$component],
            ],
        );

        if (! $response->successful()) {
            throw new \RuntimeException(MetaMessagingSupport::formatGraphError(
                $response->json(),
                __('Meta не приняла шаблон WhatsApp.'),
            ));
        }

        return [
            'id' => (string) ($response->json('id') ?? ''),
            'status' => strtoupper((string) ($response->json('status') ?? 'PENDING')),
        ];
    }

    /**
     * @param  list<string>  $parameters
     */
    public function sendTemplateMessage(
        CompanyIntegration $integration,
        MessengerConversation $conversation,
        string $name,
        string $language,
        array $parameters = [],
        string $preview = '',
    ): MessengerMessage {
        $phoneNumberId = (string) ($integration->metadata['phone_number_id'] ?? $integration->external_account_id ?? '');
        $recipient = $this->recipientFields($conversation);

        if ($phoneNumberId === '' || $recipient === []) {
            throw new \RuntimeException(__('WhatsApp не настроен: нет номера получателя.'));
        }

        $template = [
            'name' => $name,
            'language' => ['code' => $language],
        ];

        if ($parameters !== []) {
            $items = [];
            foreach ($parameters as $key => $value) {
                $item = [
                    'type' => 'text',
                    'text' => trim((string) $value),
                ];
                if (! is_int($key) && preg_match('/^[a-z_][a-z0-9_]*$/', (string) $key) === 1) {
                    $item['parameter_name'] = (string) $key;
                }
                $items[] = $item;
            }

            $template['components'] = [[
                'type' => 'body',
                'parameters' => $items,
            ]];
        }

        $response = MetaMessagingSupport::client((string) $integration->api_token)->post(
            MetaMessagingSupport::graphUrl($phoneNumberId.'/messages'),
            [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                ...$recipient,
                'type' => 'template',
                'template' => $template,
            ],
        );

        if (! $response->successful()) {
            $this->logSendFailure($response->json(), $phoneNumberId, isset($recipient['recipient']) ? 'bsuid' : 'phone');

            throw new \RuntimeException($this->describeSendError($response->json()));
        }

        $messageId = (string) ($response->json('messages.0.id') ?? '');
        $body = trim($preview) !== '' ? trim($preview) : $name;

        return MessengerMessage::query()->create([
            'company_id' => $integration->company_id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => 'outbound',
            'external_id' => $messageId !== '' ? $messageId : null,
            'body' => $body,
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }

    /**
     * @return list<string>
     */
    public function templateVariables(string $body): array
    {
        preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', $body, $matches);

        return array_values(array_unique($matches[1] ?? []));
    }

    protected function wabaId(CompanyIntegration $integration): string
    {
        $wabaId = trim((string) ($integration->metadata['business_account_id'] ?? ''));
        if ($wabaId === '') {
            throw new \RuntimeException(__('У подключённого WhatsApp нет ID бизнес-аккаунта для шаблонов.'));
        }

        return $wabaId;
    }

    /**
     * @param  array<string, mixed>  $template
     */
    protected function templateBody(array $template): string
    {
        foreach ($template['components'] ?? [] as $component) {
            if (is_array($component) && strtoupper((string) ($component['type'] ?? '')) === 'BODY') {
                return (string) ($component['text'] ?? '');
            }
        }

        return '';
    }
}
