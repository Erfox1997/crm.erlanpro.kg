<?php

namespace App\Http\Controllers;

use App\Services\WappiErfox\WappiErfoxMessengerService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class WappiErfoxWebhookController extends Controller
{
    public function __construct(
        private WappiErfoxMessengerService $wappiErfox,
    ) {}

    public function handle(Request $request): Response
    {
        $payload = $request->all();

        try {
            $this->wappiErfox->handleWebhookPayload($payload);
        } catch (\Throwable $e) {
            Log::warning('Wappi Erfox webhook processing failed', [
                'message' => $e->getMessage(),
            ]);
        }

        return response('OK', 200);
    }
}
