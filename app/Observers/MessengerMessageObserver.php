<?php

namespace App\Observers;

use App\Models\MessengerMessage;
use App\Services\Messenger\MessengerFunnelService;
use App\Services\Push\FcmPushService;
use App\Services\Push\WebPushService;
use App\Services\Telegram\ManagerTelegramBotService;

class MessengerMessageObserver
{
    public function __construct(
        private ManagerTelegramBotService $managerBot,
        private FcmPushService $fcm,
        private WebPushService $webPush,
        private MessengerFunnelService $messengerFunnel,
    ) {}

    public function creating(MessengerMessage $message): bool
    {
        $conversation = $message->messenger_conversation_id
            ? $message->conversation()->first()
            : null;

        if ($conversation && $conversation->skipsRestoredMessage($message->sent_at)) {
            return false;
        }

        return true;
    }

    public function created(MessengerMessage $message): void
    {
        if ($message->direction !== 'inbound') {
            return;
        }

        try {
            $conversation = $message->conversation;
            if ($conversation) {
                $this->messengerFunnel->ensureClientAndDeal($conversation);
            }
        } catch (\Throwable) {
            // Never break inbound webhook processing because of client sync.
        }

        try {
            $this->managerBot->notifyNewInboundMessage($message);
        } catch (\Throwable) {
            // Never break inbound webhook processing because of manager notify.
        }

        try {
            $this->fcm->notifyNewInboundMessage($message);
        } catch (\Throwable) {
            // Never break inbound webhook processing because of FCM.
        }

        try {
            $this->webPush->notifyNewInboundMessage($message);
        } catch (\Throwable) {
            // Never break inbound webhook processing because of web push.
        }
    }
}
