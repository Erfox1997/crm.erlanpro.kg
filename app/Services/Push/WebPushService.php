<?php

namespace App\Services\Push;

use App\Models\MessengerConversation;
use App\Models\MessengerMessage;
use App\Models\User;
use App\Models\WebPushSubscription;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class WebPushService
{
    public function __construct(
        private FcmPushService $fcm,
    ) {}

    public function isConfigured(): bool
    {
        return trim((string) config('services.webpush.public_key')) !== ''
            && trim((string) config('services.webpush.private_key')) !== '';
    }

    public function notifyNewInboundMessage(MessengerMessage $message): void
    {
        if (! $this->isConfigured() || $message->direction !== 'inbound') {
            return;
        }

        $conversation = $message->conversation()->first();
        if (! $conversation instanceof MessengerConversation) {
            return;
        }

        if (! app(\App\Services\Whatsapp\WhatsappRoutingService::class)->conversationAllowedInChat($conversation)) {
            return;
        }

        if ($conversation->isArchived()) {
            return;
        }

        $recipients = $this->fcm->recipientsForConversation($conversation);
        if ($recipients->isEmpty()) {
            return;
        }

        $name = $conversation->participant_name
            ?: $conversation->participant_username
            ?: $conversation->participant_id
            ?: 'Клиент';

        $preview = $message->previewLabel();
        if (mb_strlen($preview) > 120) {
            $preview = mb_substr($preview, 0, 117).'...';
        }

        foreach ($recipients as $user) {
            $this->sendToUser(
                $user,
                'Новое сообщение',
                "{$name}: {$preview}",
                [
                    'conversation_id' => (string) $conversation->id,
                    'url' => '/messenger?conversation='.$conversation->id,
                ],
            );
        }
    }

    /**
     * @param  array<string, string>  $data
     */
    public function sendToUser(User $user, string $title, string $body, array $data = []): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        $subscriptions = WebPushSubscription::query()
            ->where('user_id', $user->id)
            ->get();

        if ($subscriptions->isEmpty()) {
            return;
        }

        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => (string) config('services.webpush.subject', 'https://crm.erlanpro.kg'),
                    'publicKey' => (string) config('services.webpush.public_key'),
                    'privateKey' => (string) config('services.webpush.private_key'),
                ],
            ]);
            $webPush->setReuseVAPIDHeaders(true);

            $payload = json_encode([
                'title' => $title,
                'body' => $body,
                'conversation_id' => $data['conversation_id'] ?? '',
                'url' => $data['url'] ?? '/messenger',
            ], JSON_UNESCAPED_UNICODE);

            foreach ($subscriptions as $subscription) {
                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $subscription->endpoint,
                        'publicKey' => $subscription->public_key,
                        'authToken' => $subscription->auth_token,
                        'contentEncoding' => $subscription->content_encoding ?: 'aes128gcm',
                    ]),
                    $payload ?: '{}',
                );
            }

            foreach ($webPush->flush() as $report) {
                if ($report->isSuccess()) {
                    continue;
                }

                if ($report->isSubscriptionExpired()) {
                    WebPushSubscription::query()
                        ->where('endpoint', $report->getEndpoint())
                        ->delete();
                } else {
                    Log::warning('Web push send failed', [
                        'reason' => $report->getReason(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Web push send exception', ['error' => $e->getMessage()]);
        }
    }
}
