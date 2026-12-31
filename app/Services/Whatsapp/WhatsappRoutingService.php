<?php

namespace App\Services\Whatsapp;

use App\Enums\IntegrationProvider;
use App\Models\Company;
use App\Models\CompanyIntegration;
use App\Models\MessengerConversation;

class WhatsappRoutingService
{
    public const CHAT_KEY = 'whatsapp_chat_channel';

    public const BROADCAST_KEY = 'whatsapp_broadcast_channel';

    /**
     * @return list<string>
     */
    public function family(): array
    {
        return [
            IntegrationProvider::Wappi->value,
            IntegrationProvider::WappiErfox->value,
            IntegrationProvider::Whatsapp->value,
        ];
    }

    public function isFamily(?string $channel): bool
    {
        return in_array((string) $channel, $this->family(), true);
    }

    /**
     * @return list<string>
     */
    public function connectedChannels(int $companyId): array
    {
        return array_values(array_filter(
            $this->family(),
            fn (string $channel) => $this->isConnected($companyId, $channel),
        ));
    }

    public function isConnected(int $companyId, string $channel): bool
    {
        $record = CompanyIntegration::query()
            ->where('company_id', $companyId)
            ->where('provider', $channel)
            ->orderByDesc('id')
            ->get()
            ->first(fn (CompanyIntegration $integration) => $integration->hasUsableApiToken());

        if (! $record) {
            return false;
        }

        if (in_array($channel, [IntegrationProvider::Wappi->value, IntegrationProvider::WappiErfox->value], true)) {
            return filled($record->safeMetadata()['profile_id'] ?? null);
        }

        return true;
    }

    public function chatChannel(int $companyId): ?string
    {
        return $this->resolvedChannel($companyId, self::CHAT_KEY, $this->defaultChatChannel($companyId));
    }

    public function broadcastChannel(int $companyId): ?string
    {
        return $this->resolvedChannel($companyId, self::BROADCAST_KEY, $this->defaultBroadcastChannel($companyId));
    }

    public function defaultChatChannel(int $companyId): ?string
    {
        foreach ([
            IntegrationProvider::Wappi->value,
            IntegrationProvider::WappiErfox->value,
            IntegrationProvider::Whatsapp->value,
        ] as $channel) {
            if ($this->isConnected($companyId, $channel)) {
                return $channel;
            }
        }

        return null;
    }

    public function defaultBroadcastChannel(int $companyId): ?string
    {
        if ($this->isConnected($companyId, IntegrationProvider::Whatsapp->value)) {
            return IntegrationProvider::Whatsapp->value;
        }

        return $this->defaultChatChannel($companyId);
    }

    /**
     * @param  list<string>  $otherChannels
     * @return list<string>
     */
    public function messengerChannels(int $companyId, array $otherChannels): array
    {
        $channels = array_values(array_filter($otherChannels));
        $chatChannel = $this->chatChannel($companyId);

        if ($chatChannel !== null) {
            $channels[] = $chatChannel;
        }

        return array_values(array_unique($channels));
    }

    public function conversationAllowedInChat(MessengerConversation $conversation): bool
    {
        if (! $this->isFamily($conversation->channel)) {
            return true;
        }

        return $conversation->channel === $this->chatChannel((int) $conversation->company_id);
    }

    public function otherWappiProvider(IntegrationProvider $provider): ?IntegrationProvider
    {
        return match ($provider) {
            IntegrationProvider::Wappi => IntegrationProvider::WappiErfox,
            IntegrationProvider::WappiErfox => IntegrationProvider::Wappi,
            default => null,
        };
    }

    public function save(Company $company, ?string $chatChannel, ?string $broadcastChannel): void
    {
        $settings = $company->settings ?? [];
        $settings[self::CHAT_KEY] = $chatChannel;
        $settings[self::BROADCAST_KEY] = $broadcastChannel;
        $company->update(['settings' => $settings]);
    }

    /**
     * @return array{
     *     chat_channel: string|null,
     *     broadcast_channel: string|null,
     *     connected: list<array{value: string, label: string}>
     * }
     */
    public function payload(int $companyId): array
    {
        $connected = collect($this->connectedChannels($companyId))
            ->map(fn (string $channel) => [
                'value' => $channel,
                'label' => IntegrationProvider::tryFrom($channel)?->label() ?? $channel,
            ])
            ->values()
            ->all();

        return [
            'chat_channel' => $this->chatChannel($companyId),
            'broadcast_channel' => $this->broadcastChannel($companyId),
            'connected' => $connected,
        ];
    }

    protected function resolvedChannel(int $companyId, string $key, ?string $fallback): ?string
    {
        $company = Company::query()->find($companyId);
        $stored = is_array($company?->settings) ? ($company->settings[$key] ?? null) : null;

        if (is_string($stored) && $this->isConnected($companyId, $stored)) {
            return $stored;
        }

        return $fallback;
    }
}
