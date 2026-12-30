<?php

namespace Tests\Feature;

use App\Enums\IntegrationProvider;
use App\Models\Company;
use App\Models\CompanyIntegration;
use App\Models\MessengerConversation;
use App\Models\MessengerMessage;
use App\Models\Tariff;
use App\Models\User;
use App\Services\Meta\MetaAttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WhatsappInboundMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_incoming_voice_is_downloaded_and_can_be_played(): void
    {
        config()->set('services.meta.graph_version', 'v25.0');

        $ogg = 'OggS'.str_repeat('a', 320);

        Http::fake([
            'https://graph.facebook.com/v25.0/media-voice-1' => Http::response([
                'url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=media-voice-1',
                'mime_type' => 'audio/ogg',
                'id' => 'media-voice-1',
            ]),
            'https://lookaside.fbsbx.com/*' => Http::response($ogg, 200, [
                'Content-Type' => 'audio/ogg',
            ]),
        ]);

        [$company, $user] = $this->companyWithOwner();
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory(storage_path('app/public/messenger/inbound/'.$company->id)));

        CompanyIntegration::upsertForCompany($company->id, IntegrationProvider::Whatsapp->value, [
            'api_token' => 'business-token',
            'metadata' => [
                'phone_number_id' => '106540352242922',
                'business_account_id' => '524126980791429',
                'display_phone_number' => '996702300339',
            ],
        ]);

        $this->postJson('/webhooks/meta', [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '524126980791429',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'metadata' => [
                            'display_phone_number' => '996702300339',
                            'phone_number_id' => '106540352242922',
                        ],
                        'contacts' => [[
                            'profile' => ['name' => 'Клиент'],
                            'wa_id' => '996555112233',
                        ]],
                        'messages' => [[
                            'from' => '996555112233',
                            'id' => 'wamid.voice-in',
                            'timestamp' => '1739230955',
                            'type' => 'audio',
                            'audio' => [
                                'id' => 'media-voice-1',
                                'mime_type' => 'audio/ogg; codecs=opus',
                                'voice' => true,
                            ],
                        ]],
                    ],
                ]],
            ]],
        ])->assertOk();

        $message = MessengerMessage::query()->where('external_id', 'wamid.voice-in')->first();
        $this->assertNotNull($message);
        $this->assertSame('', (string) $message->body);
        $this->assertSame('audio', $message->attachments[0]['type'] ?? null);
        $this->assertNotEmpty($message->attachments[0]['storage_path'] ?? null);

        $stored = app(MetaAttachmentService::class)->resolveLocalStoragePath(
            (string) $message->attachments[0]['storage_path'],
        );
        $this->assertNotNull($stored);
        $this->assertSame($ogg, file_get_contents($stored));

        $this->actingAs($user)
            ->get(route('messenger.attachment', ['message' => $message->id, 'index' => 0]))
            ->assertOk()
            ->assertHeader('content-type', 'audio/ogg');
    }

    public function test_outbound_whatsapp_voice_file_is_served(): void
    {
        [$company, $user] = $this->companyWithOwner();
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory(storage_path('app/public/messenger/sent/'.$company->id)));
        $conversation = MessengerConversation::query()->create([
            'company_id' => $company->id,
            'channel' => IntegrationProvider::Whatsapp->value,
            'participant_id' => '996555112233',
        ]);

        $ogg = 'OggS'.str_repeat('b', 320);
        $path = 'messenger/sent/'.$company->id.'/voice.ogg';
        Storage::disk('public')->put($path, $ogg);

        $message = MessengerMessage::query()->create([
            'company_id' => $company->id,
            'messenger_conversation_id' => $conversation->id,
            'direction' => 'outbound',
            'external_id' => 'wamid.voice-out',
            'body' => '',
            'attachments' => [[
                'type' => 'audio',
                'url' => '',
                'name' => 'voice.ogg',
                'mime_type' => 'audio/ogg',
                'storage_path' => 'public/'.$path,
            ]],
            'status' => 'delivered',
            'sent_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('messenger.attachment', ['message' => $message->id, 'index' => 0]))
            ->assertOk()
            ->assertHeader('content-type', 'audio/ogg');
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
}
