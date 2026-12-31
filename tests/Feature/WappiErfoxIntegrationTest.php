<?php

namespace Tests\Feature;

use App\Enums\IntegrationProvider;
use App\Models\Company;
use App\Models\CompanyIntegration;
use App\Models\MessengerConversation;
use App\Models\MessengerMessage;
use App\Models\Tariff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WappiErfoxIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_integrations(): void
    {
        $this->get(route('integrations.index'))
            ->assertRedirect(route('login'));
    }

    public function test_owner_can_connect_wappi_erfox_without_changing_existing_wappi(): void
    {
        config()->set('services.wappi.base_url', 'https://wappi.pro');
        config()->set('services.wappi_erfox.base_url', 'https://wappi.erfox.kg');

        Http::preventStrayRequests();
        Http::fake([
            'https://wappi.erfox.kg/api/v1/profiles/843b8144-6d6d-4992-b250-1ec473b96f0c' => Http::response([
                'data' => [
                    'profile_id' => '843b8144-6d6d-4992-b250-1ec473b96f0c',
                    'name' => 'ErlanPro',
                    'phone' => '996702300339',
                    'status' => 'connected',
                ],
            ]),
            'https://wappi.erfox.kg/api/v1/webhook' => Http::response([
                'data' => [
                    'profile_id' => '843b8144-6d6d-4992-b250-1ec473b96f0c',
                    'webhook_url' => 'https://crm.example.test/webhooks/wappi-erfox',
                ],
            ]),
        ]);

        [$company, $user] = $this->companyWithOwner();

        CompanyIntegration::upsertForCompany($company->id, IntegrationProvider::Wappi->value, [
            'api_token' => 'legacy-wappi-token',
            'metadata' => [
                'profile_id' => 'legacy-profile',
                'profile_name' => 'Old Wappi',
            ],
        ]);

        $this->actingAs($user)
            ->from(route('integrations.index'))
            ->put(route('integrations.update', 'wappi_erfox'), [
                'api_token' => 'wk_test_erfox_key',
                'profile_id' => '843b8144-6d6d-4992-b250-1ec473b96f0c',
            ])
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHasNoErrors();

        $erfox = CompanyIntegration::query()
            ->where('company_id', $company->id)
            ->where('provider', IntegrationProvider::WappiErfox->value)
            ->first();

        $this->assertNotNull($erfox);
        $this->assertSame('wk_test_erfox_key', $erfox->api_token);
        $this->assertSame('843b8144-6d6d-4992-b250-1ec473b96f0c', $erfox->metadata['profile_id']);
        $this->assertSame('ErlanPro', $erfox->metadata['profile_name']);

        $legacy = CompanyIntegration::query()
            ->where('company_id', $company->id)
            ->where('provider', IntegrationProvider::Wappi->value)
            ->first();

        $this->assertNotNull($legacy);
        $this->assertSame('legacy-wappi-token', $legacy->api_token);
        $this->assertSame('legacy-profile', $legacy->metadata['profile_id']);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://wappi.erfox.kg/api/v1/profiles/843b8144-6d6d-4992-b250-1ec473b96f0c'
                && $request->hasHeader('Authorization', 'Bearer wk_test_erfox_key');
        });

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://wappi.erfox.kg/api/v1/webhook'
                && $request['profile_id'] === '843b8144-6d6d-4992-b250-1ec473b96f0c'
                && $request['webhook_url'] === route('webhooks.wappi-erfox.handle');
        });

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'wappi.pro'));
    }

    public function test_saving_legacy_wappi_still_talks_to_wappi_pro(): void
    {
        config()->set('services.wappi.base_url', 'https://wappi.pro');
        config()->set('services.wappi_erfox.base_url', 'https://wappi.erfox.kg');

        Http::preventStrayRequests();
        Http::fake([
            'https://wappi.pro/api/sync/get/status*' => Http::response([
                'app_status' => 'online',
                'name' => 'Old Wappi',
            ]),
            'https://wappi.pro/api/webhook/url/set*' => Http::response(['status' => 'done']),
            'https://wappi.pro/api/webhook/types/set*' => Http::response(['status' => 'done']),
        ]);

        [$company, $user] = $this->companyWithOwner();

        $this->actingAs($user)
            ->from(route('integrations.index'))
            ->put(route('integrations.update', 'wappi'), [
                'api_token' => 'legacy-wappi-token',
                'profile_id' => 'legacy-profile',
            ])
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHasNoErrors();

        $legacy = CompanyIntegration::query()
            ->where('company_id', $company->id)
            ->where('provider', IntegrationProvider::Wappi->value)
            ->first();

        $this->assertNotNull($legacy);
        $this->assertSame('legacy-profile', $legacy->metadata['profile_id']);

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://wappi.pro/api/sync/get/status'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'wappi.erfox.kg'));
    }

    public function test_connect_requires_profile_id(): void
    {
        [$company, $user] = $this->companyWithOwner();

        $this->actingAs($user)
            ->from(route('integrations.index'))
            ->put(route('integrations.update', 'wappi_erfox'), [
                'api_token' => 'wk_test_erfox_key',
            ])
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHasErrors('profile_id');

        $this->assertDatabaseMissing('company_integrations', [
            'company_id' => $company->id,
            'provider' => IntegrationProvider::WappiErfox->value,
        ]);
    }

    public function test_incoming_webhook_stores_text_message(): void
    {
        [$company] = $this->companyWithOwner();
        $this->connectErfox($company);

        $this->postJson(route('webhooks.wappi-erfox.handle'), [
            'event' => 'message',
            'profile_id' => '843b8144-6d6d-4992-b250-1ec473b96f0c',
            'chat_id' => '996555112233@s.whatsapp.net',
            'phone' => '996555112233',
            'name' => 'Клиент',
            'message' => [
                'id' => 'wamid.in-1',
                'body' => 'Здравствуйте',
                'type' => 'text',
                'timestamp' => 1739230955,
            ],
        ])->assertOk();

        $conversation = MessengerConversation::query()
            ->where('company_id', $company->id)
            ->where('channel', IntegrationProvider::WappiErfox->value)
            ->first();

        $this->assertNotNull($conversation);
        $this->assertSame('996555112233', $conversation->participant_id);

        $this->assertDatabaseHas('messenger_messages', [
            'company_id' => $company->id,
            'messenger_conversation_id' => $conversation->id,
            'external_id' => 'wamid.in-1',
            'body' => 'Здравствуйте',
            'direction' => 'inbound',
        ]);
    }

    public function test_missed_call_webhook_message_is_stored(): void
    {
        [$company] = $this->companyWithOwner();
        $this->connectErfox($company);

        $this->postJson(route('webhooks.wappi-erfox.handle'), [
            'event' => 'message',
            'profile_id' => '843b8144-6d6d-4992-b250-1ec473b96f0c',
            'chat_id' => '996555112233@s.whatsapp.net',
            'phone' => '996555112233',
            'name' => 'Клиент',
            'message' => [
                'id' => 'wamid.call-1',
                'body' => 'Пропущенный аудиозвонок',
                'type' => 'call',
                'timestamp' => 1739230955,
            ],
        ])->assertOk();

        $this->assertDatabaseHas('messenger_messages', [
            'company_id' => $company->id,
            'external_id' => 'wamid.call-1',
            'body' => 'Пропущенный аудиозвонок',
            'direction' => 'inbound',
        ]);
    }

    public function test_webhook_for_unknown_profile_does_not_create_chat(): void
    {
        [$company] = $this->companyWithOwner();
        $this->connectErfox($company);

        $this->postJson(route('webhooks.wappi-erfox.handle'), [
            'event' => 'message',
            'profile_id' => '00000000-0000-0000-0000-000000000000',
            'chat_id' => '996555112233@s.whatsapp.net',
            'phone' => '996555112233',
            'name' => 'Чужой',
            'message' => [
                'id' => 'wamid.other',
                'body' => 'Нет',
                'type' => 'text',
                'timestamp' => 1739230955,
            ],
        ])->assertOk();

        $this->assertDatabaseMissing('messenger_conversations', [
            'company_id' => $company->id,
            'channel' => IntegrationProvider::WappiErfox->value,
        ]);
    }

    public function test_legacy_wappi_webhook_does_not_create_erfox_chat(): void
    {
        [$company] = $this->companyWithOwner();
        $this->connectErfox($company);

        CompanyIntegration::upsertForCompany($company->id, IntegrationProvider::Wappi->value, [
            'api_token' => 'legacy-wappi-token',
            'metadata' => [
                'profile_id' => 'legacy-profile',
            ],
        ]);

        $this->postJson(route('webhooks.wappi.handle'), [
            'messages' => [[
                'wh_type' => 'incoming_message',
                'profile_id' => 'legacy-profile',
                'id' => 'legacy-1',
                'chatId' => '996700111111',
                'type' => 'chat',
                'body' => 'Старый канал',
                'from' => '996700111111',
            ]],
        ])->assertOk();

        $this->assertDatabaseMissing('messenger_conversations', [
            'company_id' => $company->id,
            'channel' => IntegrationProvider::WappiErfox->value,
        ]);
    }

    public function test_owner_can_send_text_through_wappi_erfox(): void
    {
        config()->set('services.wappi_erfox.base_url', 'https://wappi.erfox.kg');

        Http::preventStrayRequests();
        Http::fake([
            'https://wappi.erfox.kg/api/v1/messages' => Http::response([
                'data' => [
                    'id' => 'wamid.out-1',
                    'chat_id' => '996555112233@s.whatsapp.net',
                    'body' => 'Ответ',
                    'status' => 'sent',
                ],
            ]),
        ]);

        [$company, $user] = $this->companyWithOwner();
        $integration = $this->connectErfox($company);

        $conversation = MessengerConversation::query()->create([
            'company_id' => $company->id,
            'company_integration_id' => $integration->id,
            'channel' => IntegrationProvider::WappiErfox->value,
            'external_id' => '996555112233@s.whatsapp.net',
            'participant_id' => '996555112233',
            'participant_name' => 'Клиент',
            'participant_username' => '996555112233',
        ]);

        $this->actingAs($user)
            ->postJson(route('messenger.send', $conversation), [
                'body' => 'Ответ',
            ])
            ->assertOk();

        $this->assertDatabaseHas('messenger_messages', [
            'company_id' => $company->id,
            'messenger_conversation_id' => $conversation->id,
            'external_id' => 'wamid.out-1',
            'body' => 'Ответ',
            'direction' => 'outbound',
        ]);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://wappi.erfox.kg/api/v1/messages'
                && $request->hasHeader('Authorization', 'Bearer wk_test_erfox_key')
                && $request['profile_id'] === '843b8144-6d6d-4992-b250-1ec473b96f0c'
                && $request['chat_id'] === '996555112233@s.whatsapp.net'
                && $request['body'] === 'Ответ';
        });
    }

    public function test_owner_can_send_photo_through_wappi_erfox(): void
    {
        Storage::fake('public');
        config()->set('services.wappi_erfox.base_url', 'https://wappi.erfox.kg');

        Http::preventStrayRequests();
        Http::fake([
            'https://wappi.erfox.kg/api/v1/messages' => Http::response([
                'data' => [
                    'id' => 'wamid.image-1',
                    'chat_id' => '996555112233@s.whatsapp.net',
                    'type' => 'image',
                    'body' => 'Фото заказа',
                    'status' => 'sent',
                    'has_media' => true,
                ],
            ]),
        ]);

        [$company, $user] = $this->companyWithOwner();
        $integration = $this->connectErfox($company);
        $conversation = $this->erfoxConversation($company, $integration);

        $this->actingAs($user)
            ->post(route('messenger.send', $conversation), [
                'body' => 'Фото заказа',
                'image' => UploadedFile::fake()->image('photo.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $message = MessengerMessage::query()
            ->where('messenger_conversation_id', $conversation->id)
            ->where('external_id', 'wamid.image-1')
            ->first();

        $this->assertNotNull($message);
        $this->assertSame('Фото заказа', $message->body);
        $this->assertSame('image', $message->attachments[0]['type'] ?? null);
        $this->assertNotSame('', (string) ($message->attachments[0]['storage_path'] ?? ''));

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://wappi.erfox.kg/api/v1/messages'
                && $request->isMultipart()
                && $request->hasHeader('Authorization', 'Bearer wk_test_erfox_key');
        });
    }

    public function test_owner_can_send_file_through_wappi_erfox(): void
    {
        Storage::fake('public');
        config()->set('services.wappi_erfox.base_url', 'https://wappi.erfox.kg');

        Http::preventStrayRequests();
        Http::fake([
            'https://wappi.erfox.kg/api/v1/messages' => Http::response([
                'data' => [
                    'id' => 'wamid.file-1',
                    'chat_id' => '996555112233@s.whatsapp.net',
                    'type' => 'document',
                    'body' => 'invoice.pdf',
                    'status' => 'sent',
                    'has_media' => true,
                ],
            ]),
        ]);

        [$company, $user] = $this->companyWithOwner();
        $integration = $this->connectErfox($company);
        $conversation = $this->erfoxConversation($company, $integration);

        $this->actingAs($user)
            ->post(route('messenger.send', $conversation), [
                'file' => UploadedFile::fake()->create('invoice.pdf', 20, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $message = MessengerMessage::query()
            ->where('external_id', 'wamid.file-1')
            ->first();

        $this->assertNotNull($message);
        $this->assertSame('file', $message->attachments[0]['type'] ?? null);
    }

    public function test_owner_can_send_voice_through_wappi_erfox(): void
    {
        Storage::fake('public');
        config()->set('services.wappi_erfox.base_url', 'https://wappi.erfox.kg');

        Http::preventStrayRequests();
        Http::fake([
            'https://wappi.erfox.kg/api/v1/messages' => Http::response([
                'data' => [
                    'id' => 'wamid.voice-1',
                    'chat_id' => '996555112233@s.whatsapp.net',
                    'type' => 'audio',
                    'body' => 'Голосовое сообщение',
                    'status' => 'sent',
                    'has_media' => true,
                ],
            ]),
        ]);

        [$company, $user] = $this->companyWithOwner();
        $integration = $this->connectErfox($company);
        $conversation = $this->erfoxConversation($company, $integration);

        $this->actingAs($user)
            ->post(route('messenger.send', $conversation), [
                'audio' => UploadedFile::fake()->create('voice.webm', 20, 'audio/webm'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $message = MessengerMessage::query()
            ->where('external_id', 'wamid.voice-1')
            ->first();

        $this->assertNotNull($message);
        $this->assertSame('audio', $message->attachments[0]['type'] ?? null);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://wappi.erfox.kg/api/v1/messages'
                && $request->isMultipart();
        });
    }

    public function test_incoming_photo_webhook_stores_attachment(): void
    {
        Storage::fake('public');
        config()->set('services.wappi_erfox.base_url', 'https://wappi.erfox.kg');

        Http::preventStrayRequests();
        Http::fake([
            'https://wappi.erfox.kg/api/v1/media*' => Http::response('jpeg-bytes', 200, [
                'Content-Type' => 'image/jpeg',
            ]),
        ]);

        [$company] = $this->companyWithOwner();
        $this->connectErfox($company);

        $this->postJson(route('webhooks.wappi-erfox.handle'), [
            'event' => 'message',
            'profile_id' => '843b8144-6d6d-4992-b250-1ec473b96f0c',
            'chat_id' => '996555112233@s.whatsapp.net',
            'phone' => '996555112233',
            'name' => 'Клиент',
            'message' => [
                'id' => 'wamid.image-in-1',
                'body' => 'Фото',
                'type' => 'image',
                'mime' => 'image/jpeg',
                'file_name' => 'photo.jpg',
                'has_media' => true,
                'timestamp' => 1739230955,
            ],
        ])->assertOk();

        $message = MessengerMessage::query()
            ->where('external_id', 'wamid.image-in-1')
            ->first();

        $this->assertNotNull($message);
        $this->assertSame('image', $message->attachments[0]['type'] ?? null);
        $this->assertNotSame('', (string) ($message->attachments[0]['storage_path'] ?? ''));
    }

    public function test_failed_photo_send_returns_error(): void
    {
        Storage::fake('public');
        config()->set('services.wappi_erfox.base_url', 'https://wappi.erfox.kg');

        Http::preventStrayRequests();
        Http::fake([
            'https://wappi.erfox.kg/api/v1/messages' => Http::response([
                'message' => 'WhatsApp не подключён',
            ], 409),
        ]);

        [$company, $user] = $this->companyWithOwner();
        $integration = $this->connectErfox($company);
        $conversation = $this->erfoxConversation($company, $integration);

        $this->actingAs($user)
            ->post(route('messenger.send', $conversation), [
                'image' => UploadedFile::fake()->image('photo.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'WhatsApp не подключён');

        $this->assertDatabaseMissing('messenger_messages', [
            'messenger_conversation_id' => $conversation->id,
            'direction' => 'outbound',
        ]);
    }

    public function test_sending_to_another_company_conversation_returns_forbidden(): void
    {
        [$company, $user] = $this->companyWithOwner();
        $this->connectErfox($company);

        [$otherCompany] = $this->companyWithOwner();
        $otherIntegration = $this->connectErfox($otherCompany, '11111111-1111-1111-1111-111111111111');

        $conversation = MessengerConversation::query()->create([
            'company_id' => $otherCompany->id,
            'company_integration_id' => $otherIntegration->id,
            'channel' => IntegrationProvider::WappiErfox->value,
            'external_id' => '996555112233@s.whatsapp.net',
            'participant_id' => '996555112233',
        ]);

        $this->actingAs($user)
            ->postJson(route('messenger.send', $conversation), [
                'body' => 'Чужой чат',
            ])
            ->assertForbidden();
    }

    /**
     * @return array{0: Company, 1: User}
     */
    protected function companyWithOwner(): array
    {
        $company = Company::query()->create([
            'name' => 'Erlan Pro',
            'tariff_id' => Tariff::free()->id,
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'company_role' => 'owner',
        ]);

        return [$company, $user];
    }

    protected function erfoxConversation(Company $company, CompanyIntegration $integration): MessengerConversation
    {
        return MessengerConversation::query()->create([
            'company_id' => $company->id,
            'company_integration_id' => $integration->id,
            'channel' => IntegrationProvider::WappiErfox->value,
            'external_id' => '996555112233@s.whatsapp.net',
            'participant_id' => '996555112233',
            'participant_name' => 'Клиент',
            'participant_username' => '996555112233',
        ]);
    }

    protected function connectErfox(Company $company, string $profileId = '843b8144-6d6d-4992-b250-1ec473b96f0c'): CompanyIntegration
    {
        return CompanyIntegration::upsertForCompany($company->id, IntegrationProvider::WappiErfox->value, [
            'api_token' => 'wk_test_erfox_key',
            'metadata' => [
                'profile_id' => $profileId,
                'profile_name' => 'ErlanPro',
                'profile_phone' => '996702300339',
            ],
        ]);
    }
}
