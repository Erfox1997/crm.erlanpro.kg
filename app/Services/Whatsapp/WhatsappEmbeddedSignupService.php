<?php

namespace App\Services\Whatsapp;

use App\Enums\IntegrationProvider;
use App\Models\CompanyIntegration;
use App\Services\Meta\MetaMessagingSupport;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsappEmbeddedSignupService
{
    public function ready(): bool
    {
        return $this->appId() !== ''
            && $this->appSecret() !== ''
            && $this->configId() !== '';
    }

    /**
     * @return array{ready: bool, app_id: string, config_id: string, graph_version: string}
     */
    public function frontendConfig(): array
    {
        return [
            'ready' => $this->ready(),
            'app_id' => $this->appId(),
            'config_id' => $this->configId(),
            'graph_version' => MetaMessagingSupport::graphVersion(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{api_token: string, metadata: array<string, mixed>}
     */
    public function connect(int $companyId, array $input): array
    {
        if (! $this->ready()) {
            throw new \RuntimeException(__('В .env не заполнены INSTAGRAM_APP_ID, INSTAGRAM_APP_SECRET и WHATSAPP_EMBEDDED_SIGNUP_CONFIG_ID.'));
        }

        $code = trim((string) ($input['code'] ?? ''));
        if ($code === '') {
            throw new \RuntimeException(__('Meta не вернула код подключения WhatsApp.'));
        }

        $token = $this->exchangeCode($code);
        $wabaId = $this->resolveMessagingAccountId($input, $token);
        $phoneNumberId = $this->resolvePhoneNumberId($input, $token, $wabaId);
        $phone = $this->fetchPhone($token, $phoneNumberId);

        $coexistence = $this->isCoexistence($input, $phone);

        $this->subscribeWebhooks($token, $wabaId);

        $pin = null;
        if (! $coexistence) {
            $pin = $this->registerPhone($token, $phoneNumberId);
        }

        $connection = [
            'api_token' => $token,
            'metadata' => [
                'phone_number_id' => $phoneNumberId,
                'business_account_id' => $wabaId,
                'business_id' => trim((string) ($input['business_id'] ?? '')),
                'display_phone_number' => (string) ($phone['display_phone_number'] ?? ''),
                'verified_name' => (string) ($phone['verified_name'] ?? ''),
                'is_on_biz_app' => (bool) ($phone['is_on_biz_app'] ?? $coexistence),
                'platform_type' => (string) ($phone['platform_type'] ?? ''),
                'connected_via' => $coexistence ? 'embedded_signup_coexistence' : 'embedded_signup',
                'register_pin' => $pin,
            ],
        ];

        CompanyIntegration::upsertForCompany($companyId, IntegrationProvider::Whatsapp->value, $connection);

        if ($coexistence) {
            $this->startBusinessAppSync($token, $phoneNumberId);
        }

        return $connection;
    }

    protected function exchangeCode(string $code): string
    {
        $response = Http::acceptJson()
            ->timeout(30)
            ->get(MetaMessagingSupport::graphUrl('oauth/access_token'), [
                'client_id' => $this->appId(),
                'client_secret' => $this->appSecret(),
                'code' => $code,
            ]);

        $token = MetaMessagingSupport::normalizeAccessToken((string) ($response->json('access_token') ?? ''));

        if (! $response->successful() || $token === '') {
            throw new \RuntimeException(MetaMessagingSupport::formatGraphError(
                $response->json(),
                __('Meta не выдала доступ к WhatsApp. Повторите подключение.'),
            ));
        }

        return $token;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    protected function resolveMessagingAccountId(array $input, string $token): string
    {
        $wabaId = trim((string) ($input['waba_id'] ?? ''));
        if ($wabaId !== '') {
            return $wabaId;
        }

        $ids = $input['messaging_account_ids'] ?? [];
        if (is_array($ids)) {
            foreach ($ids as $id) {
                $id = trim((string) $id);
                if ($id !== '') {
                    return $id;
                }
            }
        }

        $fromToken = $this->messagingAccountIdFromToken($token);
        if ($fromToken !== '') {
            return $fromToken;
        }

        throw new \RuntimeException(__('Meta не вернула аккаунт WhatsApp. Повторите подключение.'));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    protected function resolvePhoneNumberId(array $input, string $token, string $wabaId): string
    {
        $phoneNumberId = trim((string) ($input['phone_number_id'] ?? ''));
        if ($phoneNumberId !== '') {
            return $phoneNumberId;
        }

        $response = MetaMessagingSupport::client($token)->get(
            MetaMessagingSupport::graphUrl($wabaId.'/phone_numbers'),
            ['fields' => 'id,display_phone_number,verified_name,is_on_biz_app,platform_type'],
        );

        if (! $response->successful()) {
            throw new \RuntimeException(MetaMessagingSupport::formatGraphError(
                $response->json(),
                __('Не удалось получить номер WhatsApp после подключения.'),
            ));
        }

        $numbers = $response->json('data');
        if (! is_array($numbers) || $numbers === []) {
            throw new \RuntimeException(__('В аккаунте WhatsApp нет номера для подключения.'));
        }

        foreach ($numbers as $number) {
            if (is_array($number) && ! empty($number['is_on_biz_app']) && filled($number['id'] ?? null)) {
                return (string) $number['id'];
            }
        }

        $first = $numbers[0] ?? null;
        if (is_array($first) && filled($first['id'] ?? null)) {
            return (string) $first['id'];
        }

        throw new \RuntimeException(__('В аккаунте WhatsApp нет номера для подключения.'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function fetchPhone(string $token, string $phoneNumberId): array
    {
        $response = MetaMessagingSupport::client($token)->get(
            MetaMessagingSupport::graphUrl($phoneNumberId),
            ['fields' => 'display_phone_number,verified_name,is_on_biz_app,platform_type'],
        );

        if (! $response->successful()) {
            $response = MetaMessagingSupport::client($token)->get(
                MetaMessagingSupport::graphUrl($phoneNumberId),
                ['fields' => 'display_phone_number,verified_name'],
            );
        }

        if (! $response->successful()) {
            throw new \RuntimeException(MetaMessagingSupport::formatGraphError(
                $response->json(),
                __('Meta не приняла номер WhatsApp.'),
            ));
        }

        $phone = $response->json();

        return is_array($phone) ? $phone : [];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $phone
     */
    protected function isCoexistence(array $input, array $phone): bool
    {
        $event = (string) ($input['event'] ?? '');

        return $event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING'
            || filter_var($input['is_on_biz_app'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || filter_var($phone['is_on_biz_app'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    protected function subscribeWebhooks(string $token, string $wabaId): void
    {
        $response = MetaMessagingSupport::client($token)->post(
            MetaMessagingSupport::graphUrl($wabaId.'/subscribed_apps'),
        );

        if (! $response->successful()) {
            throw new \RuntimeException(MetaMessagingSupport::formatGraphError(
                $response->json(),
                __('Не удалось подписать приложение на события WhatsApp.'),
            ));
        }
    }

    protected function registerPhone(string $token, string $phoneNumberId): string
    {
        $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $response = MetaMessagingSupport::client($token)->post(
            MetaMessagingSupport::graphUrl($phoneNumberId.'/register'),
            [
                'messaging_product' => 'whatsapp',
                'pin' => $pin,
            ],
        );

        if ($response->successful()) {
            return $pin;
        }

        $phone = $this->fetchPhone($token, $phoneNumberId);
        if (! empty($phone['is_on_biz_app']) || ($phone['platform_type'] ?? '') === 'CLOUD_API') {
            return '';
        }

        throw new \RuntimeException(MetaMessagingSupport::formatGraphError(
            $response->json(),
            __('Не удалось зарегистрировать номер WhatsApp.'),
        ));
    }

    protected function startBusinessAppSync(string $token, string $phoneNumberId): void
    {
        foreach (['smb_app_state_sync', 'history'] as $syncType) {
            $response = MetaMessagingSupport::client($token)->post(
                MetaMessagingSupport::graphUrl($phoneNumberId.'/smb_app_data'),
                [
                    'messaging_product' => 'whatsapp',
                    'sync_type' => $syncType,
                ],
            );

            if (! $response->successful()) {
                Log::warning('WhatsApp Business app sync request failed', [
                    'phone_number_id' => $phoneNumberId,
                    'sync_type' => $syncType,
                    'error' => $response->json('error.message'),
                ]);
            }
        }
    }

    protected function messagingAccountIdFromToken(string $token): string
    {
        $response = Http::acceptJson()
            ->timeout(30)
            ->get(MetaMessagingSupport::graphUrl('debug_token'), [
                'input_token' => $token,
                'access_token' => $this->appId().'|'.$this->appSecret(),
            ]);

        $scopes = $response->json('data.granular_scopes');
        if (! is_array($scopes)) {
            return '';
        }

        foreach ($scopes as $scope) {
            if (! is_array($scope) || ($scope['scope'] ?? '') !== 'whatsapp_business_management') {
                continue;
            }

            foreach ($scope['target_ids'] ?? [] as $id) {
                $id = trim((string) $id);
                if ($id !== '') {
                    return $id;
                }
            }
        }

        return '';
    }

    protected function appId(): string
    {
        return MetaMessagingSupport::normalizeAppId((string) config('services.instagram.app_id'));
    }

    protected function appSecret(): string
    {
        return trim((string) config('services.instagram.app_secret'));
    }

    protected function configId(): string
    {
        return trim((string) config('services.whatsapp.embedded_signup_config_id'));
    }
}
