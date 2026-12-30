<?php

namespace Tests\Unit;

use App\Services\Whatsapp\WhatsappCloudService;
use Tests\TestCase;

class ConversationReplyWindowTest extends TestCase
{
    public function test_template_variables_keep_order(): void
    {
        $variables = app(WhatsappCloudService::class)->templateVariables(
            'Здравствуйте, {{1}}. Заказ {{order_number}} готов.',
        );

        $this->assertSame(['1', 'order_number'], $variables);
    }
}
