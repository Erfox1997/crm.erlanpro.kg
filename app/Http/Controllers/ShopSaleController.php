<?php

namespace App\Http\Controllers;

use App\Models\MessengerConversation;
use App\Models\ShopSale;
use App\Models\ShopSaleDraft;
use App\Models\User;
use App\Services\Messenger\ChatDistributionService;
use App\Services\Shop\ShopIntegrationService;
use App\Services\Shop\ShopReceiptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ShopSaleController extends Controller
{
    public function __construct(
        private ShopIntegrationService $shop,
        private ShopReceiptService $receipts,
        private ChatDistributionService $chatDistribution,
    ) {}

    public function index(Request $request): Response
    {
        $companyId = (int) $request->user()->company_id;

        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $date = $validated['date'] ?? now()->toDateString();
        $dayStart = \Carbon\Carbon::createFromFormat('Y-m-d', $date)->startOfDay();
        $dayEnd = $dayStart->copy()->endOfDay();

        $salesQuery = ShopSale::query()
            ->where('company_id', $companyId)
            ->whereBetween('created_at', [$dayStart, $dayEnd]);

        $totalAmount = (clone $salesQuery)
            ->where('status', '!=', ShopSale::STATUS_CANCELLED)
            ->sum('total_amount');

        $sales = $salesQuery
            ->with(['user:id,name', 'client:id,name,phone', 'conversation:id,participant_name,channel'])
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (ShopSale $sale) => $this->serializeSale($sale));

        return Inertia::render('ShopSales/Index', [
            'sales' => $sales,
            'date' => $date,
            'totals' => [
                'total_amount' => round((float) $totalAmount, 2),
            ],
            'shopConnected' => $this->shop->isConnected($companyId),
            'pageTitle' => 'История продаж',
        ]);
    }

    public function report(Request $request): Response
    {
        $companyId = (int) $request->user()->company_id;

        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        $month = $validated['month'] ?? now()->format('Y-m');
        $start = \Carbon\Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $rows = ShopSale::query()
            ->where('company_id', $companyId)
            ->where('status', '!=', ShopSale::STATUS_CANCELLED)
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('user_id, COUNT(*) as sales_count, SUM(total_amount) as total_amount')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $responseStats = $this->averageResponseSecondsByManager($companyId, $start, $end);

        $userIds = $rows->keys()
            ->merge(collect($responseStats)->keys())
            ->unique()
            ->filter()
            ->values();

        $users = User::query()
            ->whereIn('id', $userIds)
            ->get(['id', 'name'])
            ->keyBy('id');

        $managers = $userIds->map(function ($userId) use ($rows, $users, $responseStats) {
            $saleRow = $rows->get($userId);
            $response = $responseStats[$userId] ?? null;

            return [
                'user_id' => (int) $userId,
                'name' => $users->get($userId)?->name ?? '—',
                'sales_count' => (int) ($saleRow->sales_count ?? 0),
                'total_amount' => (float) ($saleRow->total_amount ?? 0),
                'avg_response_seconds' => $response['avg_seconds'] ?? null,
                'response_count' => (int) ($response['count'] ?? 0),
            ];
        })->sortByDesc('total_amount')->values();

        $responseSeconds = $managers
            ->pluck('avg_response_seconds')
            ->filter(fn ($value) => $value !== null);

        $groupedDays = [];
        $daySales = ShopSale::query()
            ->where('company_id', $companyId)
            ->where('status', '!=', ShopSale::STATUS_CANCELLED)
            ->whereBetween('created_at', [$start, $end])
            ->get(['created_at', 'total_amount', 'payload']);

        foreach ($daySales as $sale) {
            $key = $sale->created_at?->toDateString();
            if (! $key) {
                continue;
            }

            if (! isset($groupedDays[$key])) {
                $groupedDays[$key] = [
                    'date' => $key,
                    'sales_count' => 0,
                    'total_amount' => 0.0,
                    'cash' => 0.0,
                    'card' => 0.0,
                ];
            }

            $payload = $sale->payload ?? [];
            $groupedDays[$key]['sales_count']++;
            $groupedDays[$key]['total_amount'] += (float) $sale->total_amount;
            $groupedDays[$key]['cash'] += (float) ($payload['payment_cash'] ?? 0);
            $groupedDays[$key]['card'] += (float) ($payload['payment_card'] ?? 0);
        }

        $lastDay = $end->copy()->startOfDay();
        $today = now()->startOfDay();
        if ($lastDay->gt($today)) {
            $lastDay = $today;
        }

        $days = [];
        $cursor = $start->copy()->startOfDay();
        if ($cursor->lte($lastDay)) {
            while ($cursor->lte($lastDay)) {
                $key = $cursor->toDateString();
                $row = $groupedDays[$key] ?? [
                    'date' => $key,
                    'sales_count' => 0,
                    'total_amount' => 0,
                    'cash' => 0,
                    'card' => 0,
                ];
                $row['total_amount'] = round((float) $row['total_amount'], 2);
                $row['cash'] = round((float) $row['cash'], 2);
                $row['card'] = round((float) $row['card'], 2);
                $days[] = $row;
                $cursor->addDay();
            }
        }

        return Inertia::render('ShopSales/Report', [
            'month' => $month,
            'managers' => $managers,
            'days' => $days,
            'totals' => [
                'sales_count' => $managers->sum('sales_count'),
                'total_amount' => round($managers->sum('total_amount'), 2),
                'avg_response_seconds' => $responseSeconds->isNotEmpty()
                    ? (int) round($responseSeconds->avg())
                    : null,
            ],
            'pageTitle' => 'Отчёт по менеджерам',
        ]);
    }

    /**
     * Average first-reply time after inbound messages, attributed to conversation assignee.
     *
     * @return array<int, array{avg_seconds: int, count: int}>
     */
    protected function averageResponseSecondsByManager(int $companyId, $start, $end): array
    {
        $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();

        $diffSql = $driver === 'sqlite'
            ? 'AVG((julianday(reply.sent_at) - julianday(inbound.sent_at)) * 86400)'
            : 'AVG(TIMESTAMPDIFF(SECOND, inbound.sent_at, reply.sent_at))';

        $rows = \Illuminate\Support\Facades\DB::table('messenger_messages as inbound')
            ->join('messenger_conversations as conversations', 'conversations.id', '=', 'inbound.messenger_conversation_id')
            ->join('messenger_messages as reply', function ($join) {
                $join->on('reply.messenger_conversation_id', '=', 'inbound.messenger_conversation_id')
                    ->where('reply.direction', '=', 'outbound')
                    ->whereColumn('reply.sent_at', '>', 'inbound.sent_at');
            })
            ->where('inbound.company_id', $companyId)
            ->where('inbound.direction', 'inbound')
            ->whereBetween('inbound.sent_at', [$start, $end])
            ->whereNotNull('conversations.assigned_user_id')
            ->whereRaw('reply.sent_at = (
                SELECT MIN(m2.sent_at)
                FROM messenger_messages AS m2
                WHERE m2.messenger_conversation_id = inbound.messenger_conversation_id
                  AND m2.direction = ?
                  AND m2.sent_at > inbound.sent_at
            )', ['outbound'])
            ->groupBy('conversations.assigned_user_id')
            ->selectRaw("conversations.assigned_user_id as user_id, {$diffSql} as avg_seconds, COUNT(*) as response_count")
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $userId = (int) $row->user_id;
            if ($userId < 1 || $row->avg_seconds === null) {
                continue;
            }

            $result[$userId] = [
                'avg_seconds' => max(0, (int) round((float) $row->avg_seconds)),
                'count' => (int) $row->response_count,
            ];
        }

        return $result;
    }

    public function catalog(Request $request): JsonResponse
    {
        $companyId = (int) $request->user()->company_id;
        $integration = $this->shop->integrationForCompany($companyId);

        if (! $integration || ! $this->shop->isConnected($companyId)) {
            return response()->json(['message' => __('Магазин не подключён. Откройте Интеграции → Магазин.')], 422);
        }

        try {
            $catalog = $this->shop->fetchCatalog($integration);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?: __('Не удалось загрузить каталог.'),
            ], 422);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => __('Ошибка загрузки каталога: :msg', ['msg' => $e->getMessage()]),
            ], 422);
        }

        return response()->json($catalog);
    }

    public function store(Request $request, MessengerConversation $conversation): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless($conversation->company_id === $companyId, 403);
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);

        $integration = $this->shop->integrationForCompany($companyId);
        if (! $integration || ! $this->shop->isConnected($companyId)) {
            return $this->shopSaleError($request, __('Магазин не подключён.'));
        }

        $data = $this->validatedSalePayload($request, requireFullPayment: true);
        $clientMeta = $this->clientMeta($conversation, $data);
        $sendReceipt = $this->rememberReceiptChoice($request, $conversation);

        try {
            $response = $this->shop->createSale($integration, array_merge($data, $clientMeta));
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => collect($e->errors())->flatten()->first() ?: __('Ошибка продажи.'),
                    'errors' => $e->errors(),
                ], 422);
            }

            return back()->withErrors($e->errors());
        }

        $saleData = $response['sale'] ?? [];
        $shopSale = ShopSale::query()->create([
            'company_id' => $companyId,
            'user_id' => $user->id,
            'conversation_id' => $conversation->id,
            'client_id' => $conversation->client_id,
            'shop_document_id' => (int) ($saleData['id'] ?? 0),
            'shop_document_number' => $saleData['number'] ?? null,
            'status' => ShopSale::STATUS_SOLD,
            'total_amount' => (float) ($saleData['total_amount'] ?? 0),
            'payload' => array_merge(
                $this->receipts->snapshotPayload($saleData, array_merge($data, $clientMeta)),
                ['receipt_sent' => $sendReceipt],
            ),
        ]);

        ShopSaleDraft::query()
            ->where('company_id', $companyId)
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $user->id)
            ->delete();

        if (! $sendReceipt) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'sale_id' => $shopSale->id,
                    'send_receipt' => false,
                ]);
            }

            return redirect()
                ->route('messenger.index', ['conversation' => $conversation->id]);
        }

        try {
            $this->receipts->sendSaleReceipts(
                $conversation,
                $saleData,
                'new',
                ['shop_name' => $integration->metadata['shop_name'] ?? null],
            );
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'sale_id' => $shopSale->id,
                    'warning' => __('Продажа создана, но чек не отправлен: :msg', ['msg' => $e->getMessage()]),
                ]);
            }

            return redirect()
                ->route('messenger.index', ['conversation' => $conversation->id])
                ->with('success', __('Продажа создана, но чек не отправлен: :msg', ['msg' => $e->getMessage()]));
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'sale_id' => $shopSale->id,
                'send_receipt' => true,
            ]);
        }

        return redirect()
            ->route('messenger.index', ['conversation' => $conversation->id]);
    }

    public function storeManual(Request $request, MessengerConversation $conversation): JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless($conversation->company_id === $companyId, 403);
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.amount' => ['required', 'numeric', 'min:0.01'],
            'payment_cash' => ['nullable', 'numeric', 'min:0'],
            'payment_card' => ['nullable', 'numeric', 'min:0'],
        ]);

        $items = [];
        $total = 0.0;
        foreach ($data['items'] as $item) {
            $amount = round((float) $item['amount'], 2);
            $items[] = [
                'name' => trim((string) $item['name']),
                'amount' => $amount,
            ];
            $total += $amount;
        }
        $total = round($total, 2);

        $cash = round((float) ($data['payment_cash'] ?? 0), 2);
        $card = round((float) ($data['payment_card'] ?? 0), 2);
        $paid = round($cash + $card, 2);

        if (abs($paid - $total) > 0.009) {
            throw ValidationException::withMessages([
                'payments' => __('Оформление в долг недоступно. Оплатите полную сумму: :total (сейчас :paid).', [
                    'total' => number_format($total, 0, '.', ' '),
                    'paid' => number_format($paid, 0, '.', ' '),
                ]),
            ]);
        }

        $clientMeta = $this->clientMeta($conversation, []);
        $sendReceipt = $this->rememberReceiptChoice($request, $conversation);
        $shopSale = ShopSale::query()->create([
            'company_id' => $companyId,
            'user_id' => $user->id,
            'conversation_id' => $conversation->id,
            'client_id' => $conversation->client_id,
            'shop_document_id' => null,
            'shop_document_number' => null,
            'status' => ShopSale::STATUS_SOLD,
            'total_amount' => $total,
            'payload' => [
                'manual' => true,
                'items' => $items,
                'payment_cash' => $cash,
                'payment_card' => $card,
                'client_name' => $clientMeta['client_name'],
                'client_phone' => $clientMeta['client_phone'],
                'receipt_sent' => $sendReceipt,
            ],
        ]);

        if (! $sendReceipt) {
            return response()->json([
                'ok' => true,
                'sale_id' => $shopSale->id,
                'send_receipt' => false,
            ]);
        }

        try {
            $this->receipts->sendToConversation(
                $conversation,
                $this->receipts->formatManualSaleText($items, $total, $cash, $card),
            );
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => true,
                'sale_id' => $shopSale->id,
                'send_receipt' => true,
                'warning' => __('Продажа создана, но чек не отправлен: :msg', ['msg' => $e->getMessage()]),
            ]);
        }

        return response()->json([
            'ok' => true,
            'sale_id' => $shopSale->id,
            'send_receipt' => true,
        ]);
    }

    /**
     * Send a text-only quote (not a sale, no image, no shop document).
     */
    public function quote(Request $request, MessengerConversation $conversation): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless($conversation->company_id === $companyId, 403);
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
        ]);

        $total = 0.0;
        foreach ($data['items'] as $item) {
            $total += round(((float) $item['quantity']) * ((float) $item['price']), 2);
        }
        $total = round($total, 2);

        try {
            $this->receipts->sendToConversation(
                $conversation,
                $this->receipts->formatQuoteText($data['items'], $total),
            );
        } catch (\Throwable $e) {
            return $this->shopSaleError(
                $request,
                __('Не удалось отправить расчёт: :msg', ['msg' => $e->getMessage()]),
                'quote',
            );
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()
            ->route('messenger.index', ['conversation' => $conversation->id]);
    }

    protected function shopSaleError(
        Request $request,
        string $message,
        string $key = 'shop',
    ): RedirectResponse|JsonResponse {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'errors' => [$key => [$message]],
            ], 422);
        }

        return back()->withErrors([$key => $message]);
    }

    public function showDraft(Request $request, MessengerConversation $conversation): JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless($conversation->company_id === $companyId, 403);
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);

        $draft = ShopSaleDraft::query()
            ->where('company_id', $companyId)
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $user->id)
            ->first();

        return response()->json([
            'draft' => $draft?->payload,
            'updated_at' => $draft?->updated_at?->toIso8601String(),
        ]);
    }

    public function saveDraft(Request $request, MessengerConversation $conversation): JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless($conversation->company_id === $companyId, 403);
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);

        $data = $request->validate([
            'warehouse_id' => ['nullable', 'integer'],
            'client_name' => ['nullable', 'string', 'max:255'],
            'client_phone' => ['nullable', 'string', 'max:50'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.name' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
            'items.*.unit_type' => ['nullable', 'in:primary,secondary'],
            'cash_account_id' => ['nullable', 'integer'],
            'cashless_account_id' => ['nullable', 'integer'],
            'payment_cash' => ['nullable', 'numeric', 'min:0'],
            'payment_card' => ['nullable', 'numeric', 'min:0'],
        ]);

        $draft = ShopSaleDraft::query()->updateOrCreate(
            [
                'company_id' => $companyId,
                'conversation_id' => $conversation->id,
                'user_id' => $user->id,
            ],
            ['payload' => $data],
        );

        return response()->json([
            'ok' => true,
            'updated_at' => $draft->updated_at?->toIso8601String(),
        ]);
    }

    public function destroyDraft(Request $request, MessengerConversation $conversation): JsonResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless($conversation->company_id === $companyId, 403);
        abort_unless($this->chatDistribution->userCanViewConversation($user, $conversation), 403);

        ShopSaleDraft::query()
            ->where('company_id', $companyId)
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $user->id)
            ->delete();

        return response()->json(['ok' => true]);
    }

    public function update(Request $request, ShopSale $shopSale): RedirectResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless($shopSale->company_id === $companyId, 403);
        abort_if($shopSale->isCancelled(), 422, __('Продажа уже отменена.'));
        abort_unless($shopSale->shop_document_id, 422, __('Эту продажу нельзя изменить.'));

        $integration = $this->shop->integrationForCompany($companyId);
        abort_unless($integration && $this->shop->isConnected($companyId), 422, __('Магазин не подключён.'));

        $data = $this->validatedSalePayload($request, requireFullPayment: true);
        $clientMeta = [
            'client_name' => $data['client_name'] ?? ($shopSale->payload['client_name'] ?? $shopSale->client?->name),
            'client_phone' => $data['client_phone'] ?? ($shopSale->payload['client_phone'] ?? $shopSale->client?->phone),
        ];

        try {
            $response = $this->shop->updateSale(
                $integration,
                (int) $shopSale->shop_document_id,
                array_merge($data, $clientMeta),
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        $saleData = $response['sale'] ?? [];
        $shopSale->update([
            'shop_document_number' => $saleData['number'] ?? $shopSale->shop_document_number,
            'status' => ShopSale::STATUS_UPDATED,
            'total_amount' => (float) ($saleData['total_amount'] ?? 0),
            'payload' => $this->receipts->snapshotPayload($saleData, array_merge($data, $clientMeta)),
        ]);

        if ($shopSale->conversation && $shopSale->conversation->send_receipt) {
            try {
                $this->receipts->sendSaleReceipts(
                    $shopSale->conversation,
                    $saleData,
                    'updated',
                    ['shop_name' => $integration->metadata['shop_name'] ?? ($shopSale->payload['shop_name'] ?? null)],
                );
            } catch (\Throwable $e) {
                return back()->with('success', __('Продажа изменена, но чек не отправлен: :msg', ['msg' => $e->getMessage()]));
            }
        }

        if (! $shopSale->conversation?->send_receipt) {
            return back()->with('success', __('Продажа изменена.'));
        }

        return back()->with('success', __('Продажа изменена, чек переотправлен.'));
    }

    public function destroy(Request $request, ShopSale $shopSale): RedirectResponse
    {
        $user = $request->user();
        $companyId = (int) $user->company_id;
        abort_unless($shopSale->company_id === $companyId, 403);
        abort_if($shopSale->isCancelled(), 422, __('Продажа уже отменена.'));

        if ($shopSale->shop_document_id === null) {
            return $this->cancelManualSale($shopSale);
        }

        $integration = $this->shop->integrationForCompany($companyId);
        abort_unless($integration && $this->shop->isConnected($companyId), 422, __('Магазин не подключён.'));

        try {
            $this->shop->deleteSale($integration, (int) $shopSale->shop_document_id);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        $shopSale->update(['status' => ShopSale::STATUS_CANCELLED]);

        if ($this->clientShouldHearAboutSale($shopSale) && $shopSale->conversation) {
            try {
                $this->receipts->sendToConversation(
                    $shopSale->conversation,
                    $this->receipts->receiptTextForSale($shopSale->fresh(), 'cancelled'),
                );
            } catch (\Throwable $e) {
                return back()->with('success', __('Продажа отменена, но сообщение не отправлено: :msg', ['msg' => $e->getMessage()]));
            }
        }

        if (! $this->clientShouldHearAboutSale($shopSale)) {
            return back()->with('success', __('Продажа удалена.'));
        }

        return back()->with('success', __('Продажа отменена, клиенту отправлено уведомление.'));
    }

    protected function cancelManualSale(ShopSale $shopSale): RedirectResponse
    {
        $shopSale->update(['status' => ShopSale::STATUS_CANCELLED]);

        if ($this->clientShouldHearAboutSale($shopSale) && $shopSale->conversation) {
            $amount = number_format((float) $shopSale->total_amount, 0, '.', ' ');

            try {
                $this->receipts->sendToConversation(
                    $shopSale->conversation,
                    "Продажа отменена\nСумма: {$amount} сом",
                );
            } catch (\Throwable $e) {
                return back()->with('success', __('Продажа отменена, но сообщение не отправлено: :msg', ['msg' => $e->getMessage()]));
            }
        }

        if (! $this->clientShouldHearAboutSale($shopSale)) {
            return back()->with('success', __('Продажа удалена.'));
        }

        return back()->with('success', __('Продажа отменена, клиенту отправлено уведомление.'));
    }

    protected function rememberReceiptChoice(Request $request, MessengerConversation $conversation): bool
    {
        $send = $request->exists('send_receipt')
            ? $request->boolean('send_receipt')
            : (bool) $conversation->send_receipt;

        if ((bool) $conversation->send_receipt !== $send) {
            $conversation->forceFill(['send_receipt' => $send])->save();
        }

        return $send;
    }

    protected function clientShouldHearAboutSale(ShopSale $shopSale): bool
    {
        $payload = is_array($shopSale->payload) ? $shopSale->payload : [];
        if (array_key_exists('receipt_sent', $payload)) {
            return (bool) $payload['receipt_sent'];
        }

        return (bool) ($shopSale->conversation?->send_receipt ?? true);
    }

    /**
     * @return array<string, mixed>
     */
    protected function validatedSalePayload(Request $request, bool $requireFullPayment = false): array
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer'],
            'client_name' => ['nullable', 'string', 'max:255'],
            'client_phone' => ['nullable', 'string', 'max:50'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
            'items.*.unit_type' => ['nullable', 'in:primary,secondary'],
            'payments' => ['required', 'array', 'min:1'],
            'payments.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        if ($requireFullPayment) {
            $itemsTotal = 0.0;
            foreach ($data['items'] as $item) {
                $itemsTotal += round(((float) $item['quantity']) * ((float) $item['price']), 2);
            }
            $itemsTotal = round($itemsTotal, 2);

            $paid = 0.0;
            foreach ($data['payments'] as $amount) {
                $paid += (float) ($amount ?? 0);
            }
            $paid = round($paid, 2);

            if ($paid + 0.009 < $itemsTotal) {
                throw ValidationException::withMessages([
                    'payments' => __('Оформление в долг недоступно. Оплатите полную сумму: :total (сейчас :paid).', [
                        'total' => number_format($itemsTotal, 0, '.', ' '),
                        'paid' => number_format($paid, 0, '.', ' '),
                    ]),
                ]);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{client_name: ?string, client_phone: ?string}
     */
    protected function clientMeta(MessengerConversation $conversation, array $data): array
    {
        $client = $conversation->client;
        $phone = $data['client_phone']
            ?? $client?->phone
            ?? (preg_match('/^\+?\d[\d\s\-()]{6,}$/', (string) $conversation->participant_id)
                ? $conversation->participant_id
                : null);

        return [
            'client_name' => $data['client_name'] ?? $client?->name ?? $conversation->participant_name,
            'client_phone' => $phone,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeSale(ShopSale $sale): array
    {
        return [
            'id' => $sale->id,
            'shop_document_id' => $sale->shop_document_id,
            'number' => $sale->shop_document_number ?: ($sale->shop_document_id ? null : (string) $sale->id),
            'manual' => $sale->shop_document_id === null,
            'status' => $sale->status,
            'status_label' => match ($sale->status) {
                ShopSale::STATUS_UPDATED => 'Изменена',
                ShopSale::STATUS_CANCELLED => 'Отменена',
                default => 'Продана',
            },
            'total_amount' => (float) $sale->total_amount,
            'created_at' => $sale->created_at?->format('d.m.Y H:i'),
            'manager' => $sale->user?->name,
            'client' => $sale->client?->name ?? $sale->conversation?->participant_name,
            'payload' => $sale->payload,
            'can_edit' => ! $sale->isCancelled() && $sale->shop_document_id !== null,
            'can_cancel' => ! $sale->isCancelled(),
        ];
    }
}
