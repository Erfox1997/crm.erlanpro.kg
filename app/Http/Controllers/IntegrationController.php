<?php

namespace App\Http\Controllers;

use App\Enums\IntegrationProvider;
use App\Models\Company;
use App\Models\CompanyIntegration;
use App\Services\ChatGpt\ChatGptService;
use App\Services\Facebook\FacebookMessengerService;
use App\Services\Instagram\InstagramMessengerService;
use App\Services\Meta\MetaMessagingSupport;
use App\Services\Shop\ShopIntegrationService;
use App\Services\Telegram\TelegramMessengerService;
use App\Services\Wappi\WappiMessengerService;
use App\Services\WappiErfox\WappiErfoxMessengerService;
use App\Services\Whatsapp\WhatsappCloudService;
use App\Services\Whatsapp\WhatsappEmbeddedSignupService;
use App\Services\Whatsapp\WhatsappRoutingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationController extends Controller
{
    public function index(Request $request): Response
    {
        try {
            return $this->renderIndex($request);
        } catch (\Throwable $e) {
            report($e);

            return Inertia::render('Integrations/Index', [
                'integrations' => [],
                'pageTitle' => 'Интеграции',
                'wappiWebhookUrl' => route('webhooks.wappi.handle'),
                'wappiErfoxWebhookUrl' => route('webhooks.wappi-erfox.handle'),
                'chatGptModels' => array_values(app(ChatGptService::class)->preferredModels()),
                'whatsappRouting' => [
                    'chat_channel' => null,
                    'broadcast_channel' => null,
                    'connected' => [],
                ],
                'loadError' => config('app.debug')
                    ? $e->getMessage()
                    : __('Не удалось загрузить интеграции. Обновите страницу или переподключите токены.'),
            ]);
        }
    }

    protected function renderIndex(Request $request): Response
    {
        $companyId = (int) $request->user()->company_id;

        $stored = CompanyIntegration::query()
            ->where('company_id', $companyId)
            ->orderBy('id')
            ->get()
            ->groupBy('provider');

        $providers = [
            IntegrationProvider::Facebook,
            IntegrationProvider::Instagram,
            IntegrationProvider::Wappi,
            IntegrationProvider::WappiErfox,
            IntegrationProvider::Whatsapp,
            IntegrationProvider::Telegram,
            IntegrationProvider::Google,
            IntegrationProvider::ChatGpt,
            IntegrationProvider::Shop,
        ];

        $integrations = collect($providers)->map(function (IntegrationProvider $provider) use ($stored, $companyId) {
            $records = $stored->get($provider->value, collect());
            $record = $records->first();
            $metadata = $record?->safeMetadata() ?? [];
            $isMeta = in_array($provider, [IntegrationProvider::Instagram, IntegrationProvider::Facebook], true);

            $hasToken = match ($provider) {
                IntegrationProvider::Wappi, IntegrationProvider::WappiErfox => $record !== null
                    && $record->hasUsableApiToken()
                    && filled($metadata['profile_id'] ?? null),
                IntegrationProvider::Telegram => $record !== null
                    && $record->hasUsableApiToken()
                    && filled($metadata['bot_id'] ?? null),
                IntegrationProvider::Shop => $record !== null
                    && $record->hasUsableApiToken()
                    && filled($metadata['shop_url'] ?? null),
                IntegrationProvider::Google => $record !== null
                    && $record->hasUsableApiToken()
                    && filled($metadata['refresh_token'] ?? null),
                IntegrationProvider::Instagram, IntegrationProvider::Facebook, IntegrationProvider::Whatsapp => $records->contains(
                    fn (CompanyIntegration $item) => $item->hasUsableApiToken(),
                ),
                default => $record !== null && $record->hasUsableApiToken(),
            };

            $item = [
                'provider' => $provider->value,
                'name' => $provider->label(),
                'description' => $provider->description(),
                'has_token' => $hasToken,
            ];

            if ($isMeta) {
                $item['oauth_url'] = route("integrations.{$provider->value}.oauth");
                $item['connections'] = $records
                    ->filter(fn (CompanyIntegration $row) => $row->hasUsableApiToken())
                    ->map(function (CompanyIntegration $row) use ($provider) {
                        $meta = $row->safeMetadata();

                        return [
                            'id' => $row->id,
                            'label' => $provider === IntegrationProvider::Instagram
                                ? (! empty($meta['username']) ? '@'.$meta['username'] : ($meta['page_name'] ?? $meta['name'] ?? '#'.$row->id))
                                : ($meta['page_name'] ?? $meta['page_id'] ?? '#'.$row->id),
                            'page_name' => $meta['page_name'] ?? null,
                            'username' => $meta['username'] ?? null,
                            'connected_via' => $meta['connected_via'] ?? 'manual',
                        ];
                    })
                    ->values()
                    ->all();

                // Backward-compatible single account label for first connection.
                if ($item['connections'] !== []) {
                    $first = $item['connections'][0];
                    $item['account'] = [
                        'username' => $first['username'] ?? null,
                        'name' => $first['label'] ?? null,
                        'page_name' => $first['page_name'] ?? null,
                        'connected_via' => $first['connected_via'] ?? 'manual',
                    ];
                }
            }

            if ($provider === IntegrationProvider::Whatsapp) {
                $item['env_ready'] = app(WhatsappCloudService::class)->envReady();
                $item['embedded_signup'] = app(WhatsappEmbeddedSignupService::class)->frontendConfig();
                $item['connections'] = $records
                    ->filter(fn (CompanyIntegration $row) => $row->hasUsableApiToken())
                    ->sortByDesc('id')
                    ->map(function (CompanyIntegration $row) {
                        $meta = $row->safeMetadata();
                        $phone = (string) ($meta['display_phone_number'] ?? '');
                        $digits = preg_replace('/\D+/', '', $phone) ?? '';
                        $isTest = ($meta['connected_via'] ?? '') === 'cloud_api'
                            || str_starts_with($digits, '1555');

                        return [
                            'id' => $row->id,
                            'phone' => $phone !== '' ? $phone : ($meta['phone_number_id'] ?? '#'.$row->id),
                            'name' => $meta['verified_name'] ?? null,
                            'is_test' => $isTest,
                        ];
                    })
                    ->values()
                    ->all();

                $item['has_real_number'] = collect($item['connections'])->contains(
                    fn (array $connection) => ! $connection['is_test'],
                );

                if ($item['connections'] !== []) {
                    $item['account'] = [
                        'name' => $item['connections'][0]['phone'],
                    ];
                }
            }

            if ($provider === IntegrationProvider::Wappi || $provider === IntegrationProvider::WappiErfox) {
                $item['profile_id'] = $hasToken ? ($metadata['profile_id'] ?? null) : null;
                $other = app(WhatsappRoutingService::class)->otherWappiProvider($provider);
                $item['blocked_by'] = $other && app(WhatsappRoutingService::class)->isConnected($companyId, $other->value)
                    ? $other->value
                    : null;

                if ($hasToken) {
                    $item['account'] = [
                        'name' => $metadata['profile_name'] ?? null,
                        'profile_id' => $metadata['profile_id'] ?? null,
                    ];
                    $item['key_hint'] = $this->maskSecret($record?->api_token);
                }
            }

            if ($provider === IntegrationProvider::Telegram && $hasToken) {
                $item['account'] = [
                    'username' => $metadata['bot_username'] ?? null,
                    'name' => $metadata['bot_name'] ?? null,
                ];
                $item['webhook_url'] = filled($metadata['webhook_secret'] ?? null)
                    ? route('webhooks.telegram.handle', ['secret' => $metadata['webhook_secret']])
                    : null;
            }

            if ($provider === IntegrationProvider::ChatGpt) {
                $item['model'] = $metadata['model']
                    ?? config('services.openai.model', 'gpt-4.1-mini');

                if ($hasToken) {
                    $item['account'] = [
                        'name' => $item['model'],
                    ];
                    $item['key_hint'] = $this->maskSecret($record?->api_token);
                }
            }

            if ($provider === IntegrationProvider::Shop) {
                $item['shop_url'] = $hasToken ? ($metadata['shop_url'] ?? '') : '';

                if ($hasToken) {
                    $item['account'] = [
                        'name' => $metadata['shop_name'] ?? $item['shop_url'],
                    ];
                    $item['key_hint'] = $this->maskSecret($record?->api_token);
                }
            }

            if ($provider === IntegrationProvider::Google) {
                $item['oauth_url'] = route('integrations.google.oauth');

                if ($hasToken) {
                    $item['account'] = [
                        'email' => $metadata['email'] ?? null,
                        'name' => $metadata['name'] ?? ($metadata['email'] ?? null),
                    ];
                }
            }

            return $item;
        })->values();

        return Inertia::render('Integrations/Index', [
            'integrations' => $integrations->values()->all(),
            'pageTitle' => 'Интеграции',
            'wappiWebhookUrl' => route('webhooks.wappi.handle'),
            'wappiErfoxWebhookUrl' => route('webhooks.wappi-erfox.handle'),
            'chatGptModels' => array_values(app(ChatGptService::class)->preferredModels()),
            'whatsappRouting' => app(WhatsappRoutingService::class)->payload($companyId),
            'loadError' => null,
        ]);
    }

    public function updateWhatsappRouting(Request $request): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        $routing = app(WhatsappRoutingService::class);
        $connected = $routing->connectedChannels($companyId);

        $validated = $request->validate([
            'chat_channel' => ['required', 'string', 'in:'.implode(',', $routing->family())],
            'broadcast_channel' => ['required', 'string', 'in:'.implode(',', $routing->family())],
        ]);

        if (! in_array($validated['chat_channel'], $connected, true)) {
            return back()->withErrors([
                'chat_channel' => __('Этот канал WhatsApp не подключён.'),
            ]);
        }

        if (! in_array($validated['broadcast_channel'], $connected, true)) {
            return back()->withErrors([
                'broadcast_channel' => __('Этот канал WhatsApp не подключён.'),
            ]);
        }

        $company = Company::query()->findOrFail($companyId);
        $routing->save($company, $validated['chat_channel'], $validated['broadcast_channel']);

        return back()->with('success', __('Настройка WhatsApp сохранена.'));
    }

    public function update(Request $request, string $provider): RedirectResponse
    {
        $integrationProvider = IntegrationProvider::tryFromSlug($provider);
        abort_unless($integrationProvider !== null, 404);

        $companyId = (int) $request->user()->company_id;

        $rules = [
            'api_token' => 'required|string|max:2000',
        ];

        if ($integrationProvider === IntegrationProvider::ChatGpt) {
            $rules = [
                'api_token' => 'nullable|string|max:2000',
                'model' => 'nullable|string|max:100',
            ];
        }

        if ($integrationProvider === IntegrationProvider::Wappi) {
            $rules['api_token'] = 'nullable|string|max:2000';
            $rules['profile_id'] = 'required|string|max:255';
        }

        if ($integrationProvider === IntegrationProvider::WappiErfox) {
            $rules['api_token'] = 'nullable|string|max:2000';
            $rules['profile_id'] = 'required|uuid';
        }

        if ($integrationProvider === IntegrationProvider::Shop) {
            $rules = [
                'api_token' => 'required|string|max:2000',
                'shop_url' => 'required|url|max:500',
            ];
        }

        if ($integrationProvider === IntegrationProvider::Google) {
            return redirect()
                ->route('integrations.google.oauth');
        }

        $validated = $request->validate($rules);

        $otherWappi = app(WhatsappRoutingService::class)->otherWappiProvider($integrationProvider);
        if ($otherWappi && app(WhatsappRoutingService::class)->isConnected($companyId, $otherWappi->value)) {
            return back()->withErrors([
                'api_token' => __('Сначала отключите :name. Одновременно можно использовать только один Wappi.', [
                    'name' => $otherWappi->label(),
                ]),
            ]);
        }

        $apiToken = (string) ($validated['api_token'] ?? '');
        $attributes = ['api_token' => $apiToken];

        if ($integrationProvider === IntegrationProvider::Wappi || $integrationProvider === IntegrationProvider::WappiErfox) {
            $existing = CompanyIntegration::query()
                ->where('company_id', $companyId)
                ->where('provider', $integrationProvider->value)
                ->first();

            $apiToken = trim($apiToken);
            if ($apiToken === '') {
                $apiToken = (string) ($existing?->api_token ?? '');
            }

            if ($apiToken === '') {
                return back()->withErrors([
                    'api_token' => __('Укажите токен API.'),
                ]);
            }

            $metadata = $existing?->metadata ?? [];
            $metadata['profile_id'] = trim($validated['profile_id']);

            $attributes['api_token'] = $apiToken;
            $attributes['metadata'] = $metadata;
        }

        if ($integrationProvider === IntegrationProvider::Instagram) {
            $apiToken = InstagramMessengerService::normalizeAccessToken($apiToken);

            try {
                $connection = app(InstagramMessengerService::class)->connectAccountFromManualToken($apiToken);
            } catch (\Throwable $e) {
                return back()->withErrors([
                    'api_token' => __('Instagram API отклонил маркер: :msg', [
                        'msg' => $e->getMessage(),
                    ]),
                ]);
            }

            $attributes = [
                'api_token' => $connection['api_token'],
                'metadata' => $connection['metadata'],
            ];
        }

        if ($integrationProvider === IntegrationProvider::Facebook) {
            $apiToken = MetaMessagingSupport::normalizeAccessToken($apiToken);

            try {
                $connection = app(FacebookMessengerService::class)->connectAccountFromManualToken($apiToken);
            } catch (\Throwable $e) {
                return back()->withErrors([
                    'api_token' => __('Facebook API отклонил маркер: :msg', [
                        'msg' => $e->getMessage(),
                    ]),
                ]);
            }

            $attributes = [
                'api_token' => $connection['api_token'],
                'metadata' => $connection['metadata'],
            ];
        }

        if ($integrationProvider === IntegrationProvider::Telegram) {
            $existing = CompanyIntegration::query()
                ->where('company_id', $companyId)
                ->where('provider', $integrationProvider->value)
                ->first();

            try {
                $connection = app(TelegramMessengerService::class)->connectFromToken(
                    $apiToken,
                    $existing?->metadata,
                );
            } catch (\Throwable $e) {
                return back()->withErrors([
                    'api_token' => __('Telegram API отклонил токен: :msg', [
                        'msg' => $e->getMessage(),
                    ]),
                ]);
            }

            $attributes = [
                'api_token' => $connection['api_token'],
                'metadata' => $connection['metadata'],
            ];
        }

        if ($integrationProvider === IntegrationProvider::ChatGpt) {
            $existing = CompanyIntegration::query()
                ->where('company_id', $companyId)
                ->where('provider', $integrationProvider->value)
                ->first();

            $apiToken = trim((string) ($validated['api_token'] ?? ''));
            if ($apiToken === '') {
                $apiToken = (string) ($existing?->api_token ?? '');
            }

            if ($apiToken === '') {
                return back()->withErrors([
                    'api_token' => __('Укажите API-ключ OpenAI.'),
                ]);
            }

            try {
                $connection = app(ChatGptService::class)->connectFromToken(
                    $apiToken,
                    $existing?->metadata,
                    $validated['model'] ?? null,
                );
            } catch (\Throwable $e) {
                return back()->withErrors([
                    'api_token' => __('OpenAI отклонил ключ: :msg', [
                        'msg' => $e->getMessage(),
                    ]),
                ]);
            }

            $attributes = [
                'api_token' => $connection['api_token'],
                'metadata' => $connection['metadata'],
            ];
        }

        if ($integrationProvider === IntegrationProvider::Shop) {
            try {
                $connection = app(ShopIntegrationService::class)->connectFromCredentials(
                    (string) $validated['shop_url'],
                    (string) $validated['api_token'],
                );
            } catch (ValidationException $e) {
                return back()->withErrors($e->errors());
            }

            $attributes = [
                'api_token' => $connection['api_token'],
                'metadata' => $connection['metadata'],
            ];
        }

        $existingWappi = null;
        if ($integrationProvider === IntegrationProvider::Wappi || $integrationProvider === IntegrationProvider::WappiErfox) {
            $existingWappi = CompanyIntegration::query()
                ->where('company_id', $companyId)
                ->where('provider', $integrationProvider->value)
                ->first();
        }

        $integration = CompanyIntegration::upsertForCompany(
            $companyId,
            $integrationProvider->value,
            $attributes,
        );

        if ($integrationProvider === IntegrationProvider::Wappi) {
            try {
                app(WappiMessengerService::class)->connectIntegration($integration);
            } catch (\Throwable $e) {
                $this->forgetFailedWappiConnect($existingWappi, $integration);

                return back()->withErrors([
                    'api_token' => __('Wappi: :msg', ['msg' => $e->getMessage()]),
                ]);
            }
        }

        if ($integrationProvider === IntegrationProvider::WappiErfox) {
            try {
                app(WappiErfoxMessengerService::class)->connectIntegration($integration);
            } catch (\Throwable $e) {
                $this->forgetFailedWappiConnect($existingWappi, $integration);

                return back()->withErrors([
                    'api_token' => __('Wappi Erfox: :msg', ['msg' => $e->getMessage()]),
                ]);
            }
        }

        if ($integrationProvider === IntegrationProvider::Telegram) {
            try {
                app(TelegramMessengerService::class)->connectIntegration($integration);
            } catch (\Throwable $e) {
                return back()->withErrors([
                    'api_token' => __('Telegram: :msg', ['msg' => $e->getMessage()]),
                ]);
            }
        }

        $message = match ($integrationProvider) {
            IntegrationProvider::Wappi => __('Интеграция :name сохранена. Webhook настроен автоматически.', ['name' => $integrationProvider->label()]),
            IntegrationProvider::WappiErfox => __('Интеграция :name сохранена. Webhook настроен автоматически.', ['name' => $integrationProvider->label()]),
            IntegrationProvider::Telegram => __('Интеграция :name сохранена. Webhook настроен автоматически.', ['name' => $integrationProvider->label()]),
            default => __('Токен :name сохранён.', ['name' => $integrationProvider->label()]),
        };

        return back()->with('success', $message);
    }

    public function connectWhatsapp(Request $request): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;

        try {
            $connection = app(WhatsappCloudService::class)->connectFromConfig();
        } catch (\Throwable $e) {
            return back()->withErrors([
                'api_token' => $e->getMessage(),
            ]);
        }

        CompanyIntegration::upsertForCompany($companyId, IntegrationProvider::Whatsapp->value, $connection);

        return back()->with('success', __('Официальный WhatsApp подключён. Номер в приложении WhatsApp Business не менялся.'));
    }

    public function completeWhatsappEmbeddedSignup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
            'waba_id' => ['nullable', 'string'],
            'phone_number_id' => ['nullable', 'string'],
            'business_id' => ['nullable', 'string'],
            'event' => ['nullable', 'string'],
            'is_on_biz_app' => ['nullable', 'boolean'],
            'messaging_account_ids' => ['nullable', 'array'],
            'messaging_account_ids.*' => ['string'],
        ]);

        $companyId = (int) $request->user()->company_id;

        try {
            $connection = app(WhatsappEmbeddedSignupService::class)->connect($companyId, $validated);
        } catch (\Throwable $e) {
            return back()->withErrors([
                'api_token' => $e->getMessage(),
            ]);
        }

        $phone = (string) ($connection['metadata']['display_phone_number'] ?? '');
        $coexistence = ($connection['metadata']['connected_via'] ?? '') === 'embedded_signup_coexistence';

        return back()->with('success', $coexistence
            ? __('WhatsApp :phone подключён. Номер остаётся в приложении WhatsApp Business на телефоне.', ['phone' => $phone !== '' ? $phone : ''])
            : __('WhatsApp :phone подключён.', ['phone' => $phone !== '' ? $phone : '']));
    }

    public function destroy(Request $request, string $provider): RedirectResponse
    {
        $integrationProvider = IntegrationProvider::tryFromSlug($provider);
        abort_unless($integrationProvider !== null, 404);

        $companyId = (int) $request->user()->company_id;
        $integrationId = $request->integer('integration_id') ?: null;

        $query = CompanyIntegration::query()
            ->where('company_id', $companyId)
            ->where('provider', $integrationProvider->value);

        if (
            $integrationId
            && in_array($integrationProvider, [IntegrationProvider::Instagram, IntegrationProvider::Facebook, IntegrationProvider::Whatsapp], true)
        ) {
            $query->whereKey($integrationId);
        }

        $integrations = $query->get();

        foreach ($integrations as $integration) {
            if ($integrationProvider === IntegrationProvider::Telegram) {
                app(TelegramMessengerService::class)->disconnectIntegration($integration);
            }

            $integration->delete();
        }

        return back()->with('success', __('Интеграция :name отключена.', [
            'name' => $integrationProvider->label(),
        ]));
    }

    public function whatsappTemplates(Request $request): JsonResponse
    {
        $integration = $this->whatsappIntegrationForTemplates($request);
        if (! $integration) {
            return response()->json(['message' => __('Официальный WhatsApp не подключён.')], 422);
        }

        try {
            return response()->json([
                'templates' => app(WhatsappCloudService::class)->listTemplates($integration),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function storeWhatsappTemplate(Request $request): JsonResponse
    {
        $integration = $this->whatsappIntegrationForTemplates($request);
        if (! $integration) {
            return response()->json(['message' => __('Официальный WhatsApp не подключён.')], 422);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/'],
            'language' => 'required|string|max:15',
            'category' => 'required|in:UTILITY,MARKETING',
            'body' => 'required|string|max:1024',
            'examples' => 'nullable|array',
            'examples.*' => 'nullable|string|max:200',
        ]);

        try {
            $created = app(WhatsappCloudService::class)->createTemplate($integration, [
                'name' => $validated['name'],
                'language' => $validated['language'],
                'category' => $validated['category'],
                'body' => $validated['body'],
                'examples' => array_map(fn ($value) => trim((string) $value), $validated['examples'] ?? []),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($created);
    }

    protected function whatsappIntegrationForTemplates(Request $request): ?CompanyIntegration
    {
        $companyId = (int) $request->user()->company_id;
        $integrationId = (int) $request->integer('integration_id');
        $query = CompanyIntegration::query()
            ->where('company_id', $companyId)
            ->where('provider', IntegrationProvider::Whatsapp->value)
            ->whereNotNull('api_token');

        if ($integrationId > 0) {
            $query->whereKey($integrationId);
        }

        return $query->orderByDesc('id')->first();
    }

    protected function forgetFailedWappiConnect(?CompanyIntegration $existing, CompanyIntegration $integration): void
    {
        if ($existing !== null) {
            return;
        }

        $integration->delete();
    }

    protected function maskSecret(mixed $secret): ?string
    {
        try {
            $value = trim((string) $secret);
        } catch (\Throwable) {
            return null;
        }

        if ($value === '') {
            return null;
        }

        return '••••'.mb_substr($value, -4);
    }
}
