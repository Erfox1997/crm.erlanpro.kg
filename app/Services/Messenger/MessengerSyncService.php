<?php

namespace App\Services\Messenger;

use App\Enums\IntegrationProvider;
use App\Models\Company;
use App\Models\CompanyIntegration;
use App\Services\Facebook\FacebookMessengerService;
use App\Services\Instagram\InstagramMessengerService;
use App\Services\Telegram\TelegramMessengerService;
use App\Services\Wappi\WappiMessengerService;
use App\Services\WappiErfox\WappiErfoxMessengerService;

class MessengerSyncService
{
    public function __construct(
        private InstagramMessengerService $instagram,
        private FacebookMessengerService $facebook,
        private WappiMessengerService $wappi,
        private WappiErfoxMessengerService $wappiErfox,
        private TelegramMessengerService $telegram,
    ) {}

    /**
     * @return array{synced: int, errors: list<string>, company_id: int, company_name: ?string}
     */
    public function syncQuickForCompany(int $companyId): array
    {
        return $this->syncForCompany($companyId, hours: 8, maxConversations: 12);
    }

    /**
     * @return array{synced: int, errors: list<string>, company_id: int, company_name: ?string}
     */
    public function syncForCompany(
        int $companyId,
        int $days = 1,
        ?int $hours = null,
        ?int $maxConversations = null,
    ): array {
        $company = Company::query()->find($companyId);
        $instagramIntegrations = $this->instagram->integrationsForCompany($companyId);
        $facebookIntegrations = $this->facebook->integrationsForCompany($companyId);
        $wappiIntegration = $this->wappi->integrationForCompany($companyId);
        $wappiErfoxIntegration = $this->wappiErfox->integrationForCompany($companyId);
        $telegramIntegration = $this->telegram->integrationForCompany($companyId);

        if (
            $instagramIntegrations->isEmpty()
            && $facebookIntegrations->isEmpty()
            && ! $wappiIntegration
            && ! $wappiErfoxIntegration
            && ! $telegramIntegration
        ) {
            return [
                'synced' => 0,
                'errors' => [__('Подключите Instagram, Facebook, WhatsApp или Telegram в разделе «Интеграции».')],
                'company_id' => $companyId,
                'company_name' => $company?->name,
            ];
        }

        $priorityIds = app(MessengerUnreadService::class)->unreadExternalConversationIds($companyId);
        $errors = [];
        $synced = 0;

        foreach ($instagramIntegrations as $instagramIntegration) {
            if (! ($instagramIntegration->metadata['instagram_user_id'] ?? null)) {
                $instagramIntegration = $this->instagram->refreshIntegrationMetadata($instagramIntegration);
            }

            $result = $this->instagram->syncConversations(
                $instagramIntegration,
                $days,
                $maxConversations,
                $hours,
                $priorityIds,
            );
            $synced += $result['synced'];
            $errors = array_merge($errors, $result['errors']);
        }

        foreach ($facebookIntegrations as $facebookIntegration) {
            if (! ($facebookIntegration->metadata['page_id'] ?? null)) {
                $facebookIntegration = $this->facebook->refreshIntegrationMetadata($facebookIntegration);
            }

            $result = $this->facebook->syncConversations(
                $facebookIntegration,
                $days,
                $maxConversations,
                $hours,
                $priorityIds,
            );
            $synced += $result['synced'];
            $errors = array_merge($errors, $result['errors']);
        }

        if ($wappiIntegration) {
            $result = $this->wappi->syncConversations(
                $wappiIntegration,
                $days,
                $maxConversations,
                $hours,
                $priorityIds,
            );
            $synced += $result['synced'];
            $errors = array_merge($errors, $result['errors']);
        }

        if ($wappiErfoxIntegration) {
            $result = $this->wappiErfox->syncConversations(
                $wappiErfoxIntegration,
                $days,
                $maxConversations,
                $hours,
                $priorityIds,
            );
            $synced += $result['synced'];
            $errors = array_merge($errors, $result['errors']);
        }

        return [
            'synced' => $synced,
            'errors' => $errors,
            'company_id' => $companyId,
            'company_name' => $company?->name,
        ];
    }

    /**
     * @return list<int>
     */
    public function companyIdsWithMessengerIntegrations(): array
    {
        return CompanyIntegration::query()
            ->whereIn('provider', [
                IntegrationProvider::Instagram->value,
                IntegrationProvider::Facebook->value,
                IntegrationProvider::Wappi->value,
                IntegrationProvider::WappiErfox->value,
                IntegrationProvider::Telegram->value,
            ])
            ->whereNotNull('api_token')
            ->distinct()
            ->orderBy('company_id')
            ->pluck('company_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int, name: ?string}>
     */
    public function companiesWithMessengerIntegrations(): array
    {
        $companyIds = $this->companyIdsWithMessengerIntegrations();

        if ($companyIds === []) {
            return [];
        }

        return Company::query()
            ->whereIn('id', $companyIds)
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (Company $company) => [
                'id' => $company->id,
                'name' => $company->name,
            ])
            ->all();
    }
}
