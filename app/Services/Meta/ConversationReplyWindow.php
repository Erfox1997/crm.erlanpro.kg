<?php

namespace App\Services\Meta;

use App\Models\MessengerConversation;
use App\Models\MessengerMessage;
use Illuminate\Support\Carbon;

class ConversationReplyWindow
{
    public static function lastInboundAt(MessengerConversation $conversation): ?Carbon
    {
        $sentAt = MessengerMessage::query()
            ->where('messenger_conversation_id', $conversation->id)
            ->where('direction', 'inbound')
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->value('sent_at');

        return $sentAt ? Carbon::parse($sentAt) : null;
    }

    public static function whatsappWindowOpen(MessengerConversation $conversation): bool
    {
        $lastInbound = self::lastInboundAt($conversation);

        return $lastInbound !== null && $lastInbound->greaterThan(now()->subDay());
    }

    public static function assertWhatsappWindowOpen(MessengerConversation $conversation): void
    {
        if (! self::whatsappWindowOpen($conversation)) {
            throw new \RuntimeException(__('Прошло больше суток после сообщения клиента. Сейчас можно отправить только одобренный шаблон WhatsApp.'));
        }
    }

    /**
     * @return array{messaging_type: string, tag?: string}
     */
    public static function instagramSendFields(MessengerConversation $conversation): array
    {
        $lastInbound = self::lastInboundAt($conversation);

        if ($lastInbound === null) {
            throw new \RuntimeException(__('Клиент ещё не писал в Instagram. Сначала он должен написать вам.'));
        }

        if ($lastInbound->greaterThan(now()->subDay())) {
            return ['messaging_type' => 'RESPONSE'];
        }

        if ($lastInbound->greaterThan(now()->subDays(7))) {
            return [
                'messaging_type' => 'MESSAGE_TAG',
                'tag' => 'HUMAN_AGENT',
            ];
        }

        throw new \RuntimeException(__('Прошло больше 7 дней после сообщения клиента. В Instagram можно ответить только после нового сообщения клиента.'));
    }

    /**
     * @return array{last_inbound_at: ?string, whatsapp_window_open: bool, instagram_reply: string}
     */
    public static function payload(MessengerConversation $conversation): array
    {
        $lastInbound = self::lastInboundAt($conversation);
        $instagramReply = 'closed';

        if ($lastInbound !== null && $lastInbound->greaterThan(now()->subDay())) {
            $instagramReply = 'open';
        } elseif ($lastInbound !== null && $lastInbound->greaterThan(now()->subDays(7))) {
            $instagramReply = 'human_agent';
        }

        return [
            'last_inbound_at' => $lastInbound?->toIso8601String(),
            'whatsapp_window_open' => $lastInbound !== null && $lastInbound->greaterThan(now()->subDay()),
            'instagram_reply' => $instagramReply,
        ];
    }
}
