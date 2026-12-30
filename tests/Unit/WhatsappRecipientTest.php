<?php

namespace Tests\Unit;

use App\Models\MessengerConversation;
use App\Services\Whatsapp\WhatsappCloudService;
use ReflectionMethod;
use Tests\TestCase;

class WhatsappRecipientTest extends TestCase
{
    public function test_phone_chat_is_sent_with_to(): void
    {
        $fields = $this->recipientFields(new MessengerConversation([
            'participant_id' => '996555112233',
        ]));

        $this->assertSame(['to' => '996555112233'], $fields);
    }

    public function test_username_chat_is_sent_with_recipient_and_keeps_bsuid(): void
    {
        $service = app(WhatsappCloudService::class);
        $participantId = $this->invoke($service, 'participantId', ['', 'KG.13491208655302741918']);

        $this->assertSame('KG.13491208655302741918', $participantId);

        $fields = $this->recipientFields(new MessengerConversation([
            'participant_id' => $participantId,
        ]));

        $this->assertSame(['recipient' => 'KG.13491208655302741918'], $fields);
        $this->assertArrayNotHasKey('to', $fields);
    }

    public function test_first_message_error_is_written_in_plain_language(): void
    {
        $message = app(WhatsappCloudService::class)->describeSendError([
            'error' => [
                'message' => '(#100) Invalid parameter',
                'code' => 100,
                'error_data' => ['details' => 'Invalid parameter'],
            ],
        ]);

        $this->assertStringContainsString('Сначала клиент должен написать', $message);
        $this->assertStringNotContainsString('(#100)', $message);
    }

    public function test_bsuid_is_not_cut_down_to_digits(): void
    {
        $service = app(WhatsappCloudService::class);

        $this->assertSame(
            'KG.13491208655302741918',
            $this->invoke($service, 'participantId', ['KG.13491208655302741918', '']),
        );
    }

    /**
     * @return array{to?: string, recipient?: string}
     */
    private function recipientFields(MessengerConversation $conversation): array
    {
        return $this->invoke(app(WhatsappCloudService::class), 'recipientFields', [$conversation]);
    }

    private function invoke(object $service, string $method, array $arguments): mixed
    {
        $reflection = new ReflectionMethod($service, $method);

        return $reflection->invoke($service, ...$arguments);
    }
}
