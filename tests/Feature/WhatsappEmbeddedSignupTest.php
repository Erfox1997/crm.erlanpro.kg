<?php

namespace Tests\Feature;

use App\Enums\IntegrationProvider;
use App\Models\Company;
use App\Models\CompanyIntegration;
use App\Models\MessengerMessage;
use App\Models\Tariff;
use App\Services\Whatsapp\WhatsappCloudService;
use App\Services\Whatsapp\WhatsappEmbeddedSignupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsappEmbeddedSignupTest extends TestCase
{
    use RefreshDatabase;

    public function test_coexistence_signup_skips_phone_registration_and_starts_history_sync(): void
    {
        config()->set('services.meta.graph_version', 'v25.0');
        config()->set('services.instagram.app_id', '1515783786794898');
        config()->set('services.instagram.app_secret', 'app-secret');
        config()->set('services.whatsapp.embedded_signup_config_id', '1021429354367516');

        Http::fake([
            'https://graph.facebook.com/v25.0/oauth/access_token*' => Http::response([
                'access_token' => 'business-token',
                'token_type' => 'bearer',
            ]),
            'https://graph.facebook.com/v25.0/106540352242922*' => Http::response([
                'id' => '106540352242922',
                'display_phone_number' => '+996 702 300 339',
                'verified_name' => 'Erlan Pro',
                'is_on_biz_app' => true,
                'platform_type' => 'CLOUD_API',
            ]),
            'https://graph.facebook.com/v25.0/524126980791429/subscribed_apps' => Http::response([
                'success' => true,
            ]),
            'https://graph.facebook.com/v25.0/106540352242922/smb_app_data' => Http::response([
                'messaging_product' => 'whatsapp',
                'request_id' => 'sync-1',
            ]),
        ]);

        $company = $this->company();

        $connection = app(WhatsappEmbeddedSignupService::class)->connect($company->id, [
            'code' => 'exchange-code',
            'phone_number_id' => '106540352242922',
            'messaging_account_ids' => ['524126980791429'],
            'business_id' => '2729063490586005',
            'event' => 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING',
            'is_on_biz_app' => true,
        ]);

        $this->assertSame('embedded_signup_coexistence', $connection['metadata']['connected_via']);
        $this->assertSame('524126980791429', $connection['metadata']['business_account_id']);

        $this->assertDatabaseHas('company_integrations', [
            'company_id' => $company->id,
            'provider' => IntegrationProvider::Whatsapp->value,
            'external_account_id' => '106540352242922',
        ]);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/register'));
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_contains($request->url(), '/smb_app_data')
            && $request['sync_type'] === 'history');
    }

    public function test_history_and_phone_app_echoes_are_stored(): void
    {
        $company = $this->company();

        CompanyIntegration::upsertForCompany($company->id, IntegrationProvider::Whatsapp->value, [
            'api_token' => 'business-token',
            'metadata' => [
                'phone_number_id' => '106540352242922',
                'business_account_id' => '524126980791429',
                'display_phone_number' => '996702300339',
            ],
        ]);

        $response = $this->postJson('/webhooks/meta', [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '524126980791429',
                'changes' => [
                    [
                        'field' => 'history',
                        'value' => [
                            'messaging_product' => 'whatsapp',
                            'metadata' => [
                                'display_phone_number' => '996702300339',
                                'phone_number_id' => '106540352242922',
                            ],
                            'history' => [[
                                'metadata' => ['phase' => 0, 'chunk_order' => 1, 'progress' => 100],
                                'threads' => [[
                                    'id' => '996555112233',
                                    'messages' => [[
                                        'from' => '996555112233',
                                        'id' => 'wamid.history-in',
                                        'timestamp' => '1739230955',
                                        'type' => 'text',
                                        'text' => ['body' => 'Старое сообщение'],
                                    ]],
                                ]],
                            ]],
                        ],
                    ],
                    [
                        'field' => 'smb_message_echoes',
                        'value' => [
                            'messaging_product' => 'whatsapp',
                            'metadata' => [
                                'display_phone_number' => '996702300339',
                                'phone_number_id' => '106540352242922',
                            ],
                            'message_echoes' => [[
                                'from' => '996702300339',
                                'to' => '996555112233',
                                'id' => 'wamid.echo-out',
                                'timestamp' => '1739230960',
                                'type' => 'text',
                                'text' => ['body' => 'Ответ с телефона'],
                            ]],
                        ],
                    ],
                ],
            ]],
        ]);

        $response->assertOk();

        $this->assertSame(2, MessengerMessage::query()->count());
        $this->assertDatabaseHas('messenger_messages', [
            'external_id' => 'wamid.history-in',
            'direction' => 'inbound',
            'body' => 'Старое сообщение',
        ]);
        $this->assertDatabaseHas('messenger_messages', [
            'external_id' => 'wamid.echo-out',
            'direction' => 'outbound',
            'body' => 'Ответ с телефона',
        ]);

        $processed = app(WhatsappCloudService::class)->handleWebhookPayload([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '524126980791429',
                'changes' => [[
                    'field' => 'history',
                    'value' => [
                        'metadata' => ['phone_number_id' => '106540352242922'],
                        'history' => [[
                            'errors' => [[
                                'code' => 2593109,
                                'message' => 'History sync is turned off',
                            ]],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $this->assertSame(0, $processed);
    }

    protected function company(): Company
    {
        $tariff = Tariff::free();

        return Company::query()->create([
            'name' => 'Erlan Pro',
            'tariff_id' => $tariff->id,
            'is_active' => true,
        ]);
    }
}
