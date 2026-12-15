<?php

namespace App\Services\Whatsapp;

use App\Enums\IntegrationProvider;
use App\Models\CompanyIntegration;
use App\Models\MessengerConversation;
use App\Models\MessengerMessage;
use App\Services\Messenger\ChatDistributionService;
use App\Services\Meta\MetaMessagingSupport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class WhatsappCloudService
{
    public function __construct(
        private ChatDistributionService $chatDistribution,
    ) {}

    public function integrationForCompany(int $companyId): ?CompanyIntegration
    {
        return CompanyIntegration::query()
            ->where('company_id', $companyId)
            ->where('provider', IntegrationProvider::Whatsapp->value)
            ->whereNotNull('api_token')
            ->orderBy('id')
            ->first();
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
        $phoneNumberId = (string) ($integration->metadata['phone_number_id'] ?? $integration->external_account_id ?? '');
        $to = preg_replace('/\D+/', '', (string) $conversation->participant_id) ?? '';

        if ($phoneNumberId === '' || $to === '') {
            throw new \RuntimeException(__('WhatsApp не настроен: нет номера получателя.'));
        }

        $response = MetaMessagingSupport::client((string) $integration->api_token)->post(
            MetaMessagingSupport::graphUrl($phoneNumberId.'/messages'),
            [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => 'text',
                'text' => [
                    'preview_url' => false,
                    'body' => $text,
                ],
            ],
        );

        if (! $response->successful()) {
            $code = (int) ($response->json('error.code') ?? 0);
            if ($code === 131047) {
                throw new \RuntimeException(__('Клиент давно не писал на этот номер. Официальный WhatsApp принимает свободный текст только 24 часа после его сообщения.'));
            }

            throw new \RuntimeException(MetaMessagingSupport::formatGraphError(
                $response->json(),
                __('WhatsApp не принял сообщение.'),
            ));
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

            foreach ($entry['changes'] ?? [] as $change) {
                if (! is_array($change) || ($change['field'] ?? '') !== 'messages') {
                    continue;
                }

                $value = $change['value'] ?? null;
                if (! is_array($value)) {
                    continue;
                }

                $phoneNumberId = (string) ($value['metadata']['phone_number_id'] ?? '');
                $integration = $this->findIntegrationByPhoneNumberId($phoneNumberId);
                if (! $integration) {
                    Log::info('WhatsApp webhook ignored: no integration for phone number', [
                        'phone_number_id' => $phoneNumberId,
                    ]);

                    continue;
                }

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
        $from = preg_replace('/\D+/', '', (string) ($message['from'] ?? '')) ?? '';

        if ($externalId === '' || $from === '') {
            return false;
        }

        $name = null;
        foreach ($contacts as $contact) {
            if (! is_array($contact)) {
                continue;
            }

            $waId = preg_replace('/\D+/', '', (string) ($contact['wa_id'] ?? '')) ?? '';
            if ($waId === $from) {
                $name = trim((string) ($contact['profile']['name'] ?? ''));
                break;
            }
        }

        $conversation = MessengerConversation::query()->firstOrCreate(
            [
                'company_id' => $integration->company_id,
                'channel' => IntegrationProvider::Whatsapp->value,
                'company_integration_id' => $integration->id,
                'participant_id' => $from,
            ],
            [
                'participant_name' => $name !== '' ? $name : null,
                'participant_username' => $from,
            ],
        );

        if ($name !== '' && blank($conversation->participant_name)) {
            $conversation->update([
                'participant_name' => $name,
                'participant_username' => $from,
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

        $sentAt = isset($message['timestamp'])
            ? Carbon::createFromTimestamp((int) $message['timestamp'])
            : now();

        MessengerMessage::query()->create([
            'company_id' => $integration->company_id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => 'inbound',
            'external_id' => $externalId,
            'body' => $this->messageBody($message),
            'status' => 'received',
            'sent_at' => $sentAt,
        ]);

        $conversation->update(['last_message_at' => $sentAt]);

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
            'image' => __('Фото'),
            'audio', 'voice' => __('Голосовое сообщение'),
            'video' => __('Видео'),
            'document' => __('Файл'),
            'sticker' => __('Стикер'),
            'location' => __('Геолокация'),
            'contacts' => __('Контакт'),
            default => __('Сообщение'),
        };

        return $caption !== '' ? $label.': '.$caption : $label;
    }
}
