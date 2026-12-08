<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Deal;
use App\Models\ShopSale;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $user->loadMissing('company.tariff');

        if ($user->is_platform_admin && $user->company_id === null) {
            return Inertia::render('Dashboard', [
                'isPlatformAdmin' => true,
                'company' => null,
                'range' => null,
                'stats' => null,
                'salesByDay' => [],
                'stages' => [],
                'managers' => [],
                'recent' => [],
            ]);
        }

        $days = (int) $request->integer('days', 7);
        if (! in_array($days, [7, 30, 90], true)) {
            $days = 7;
        }

        $end = now()->endOfDay();
        $start = now()->startOfDay()->subDays($days - 1);
        $prevEnd = $start->copy()->subSecond();
        $prevStart = $start->copy()->subDays($days);

        $companyId = (int) $user->company_id;

        $clientsTotal = Client::query()->where('company_id', $companyId)->count();
        $clientsBefore = Client::query()
            ->where('company_id', $companyId)
            ->where('created_at', '<', $start)
            ->count();

        $dealsTotal = Deal::query()->where('company_id', $companyId)->count();
        $dealsBefore = Deal::query()
            ->where('company_id', $companyId)
            ->where('created_at', '<', $start)
            ->count();

        $revenue = $this->periodRevenue($companyId, $start, $end);
        $revenuePrev = $this->periodRevenue($companyId, $prevStart, $prevEnd);

        $dealsPeriod = $this->dealsCreated($companyId, $start, $end);
        $dealsPrev = $this->dealsCreated($companyId, $prevStart, $prevEnd);
        $wonPeriod = $this->wonDeals($companyId, $start, $end);
        $wonPrev = $this->wonDeals($companyId, $prevStart, $prevEnd);

        $conversion = $dealsPeriod > 0 ? round($wonPeriod / $dealsPeriod * 100, 1) : 0.0;
        $conversionPrev = $dealsPrev > 0 ? round($wonPrev / $dealsPrev * 100, 1) : 0.0;

        return Inertia::render('Dashboard', [
            'isPlatformAdmin' => false,
            'company' => $user->company ? [
                'id' => $user->company->id,
                'name' => $user->company->name,
                'tariff' => $user->company->tariff?->only(['id', 'name', 'slug']),
            ] : null,
            'range' => [
                'days' => $days,
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
            ],
            'stats' => [
                'clients_count' => $clientsTotal,
                'clients_added' => max(0, $clientsTotal - $clientsBefore),
                'clients_delta' => $this->percentChange($clientsTotal - $clientsBefore, $clientsBefore),
                'deals_count' => $dealsTotal,
                'deals_added' => max(0, $dealsTotal - $dealsBefore),
                'deals_delta' => $this->percentChange($dealsTotal - $dealsBefore, $dealsBefore),
                'revenue' => $revenue,
                'revenue_delta' => $this->percentChange($revenue, $revenuePrev),
                'conversion' => $conversion,
                'conversion_delta' => round($conversion - $conversionPrev, 1),
            ],
            'salesByDay' => $this->salesByDay($companyId, $start, $end),
            'stages' => $this->stages($companyId, $dealsTotal),
            'managers' => $this->managers($companyId, $start, $end),
            'recent' => $this->recent($companyId, $start, $end),
        ]);
    }

    private function percentChange(float|int $current, float|int $previous): ?float
    {
        if ((float) $previous === 0.0) {
            return (float) $current === 0.0 ? 0.0 : null;
        }

        return round(((float) $current - (float) $previous) / (float) $previous * 100, 1);
    }

    private function periodRevenue(int $companyId, Carbon $start, Carbon $end): float
    {
        $deals = (float) Deal::query()
            ->where('company_id', $companyId)
            ->whereBetween('closed_at', [$start, $end])
            ->whereHas('stage', fn ($q) => $q->where('outcome', 'won'))
            ->sum('amount');

        $sales = (float) ShopSale::query()
            ->where('company_id', $companyId)
            ->where('status', '!=', ShopSale::STATUS_CANCELLED)
            ->whereBetween('created_at', [$start, $end])
            ->sum('total_amount');

        return round($deals + $sales, 2);
    }

    private function dealsCreated(int $companyId, Carbon $start, Carbon $end): int
    {
        return Deal::query()
            ->where('company_id', $companyId)
            ->whereBetween('created_at', [$start, $end])
            ->count();
    }

    private function wonDeals(int $companyId, Carbon $start, Carbon $end): int
    {
        return Deal::query()
            ->where('company_id', $companyId)
            ->whereBetween('closed_at', [$start, $end])
            ->whereHas('stage', fn ($q) => $q->where('outcome', 'won'))
            ->count();
    }

    /**
     * @return list<array{date: string, amount: float}>
     */
    private function salesByDay(int $companyId, Carbon $start, Carbon $end): array
    {
        $days = [];
        $cursor = $start->copy()->startOfDay();
        $last = $end->copy()->startOfDay();
        while ($cursor->lte($last)) {
            $days[$cursor->toDateString()] = 0.0;
            $cursor->addDay();
        }

        $won = Deal::query()
            ->where('company_id', $companyId)
            ->whereBetween('closed_at', [$start, $end])
            ->whereHas('stage', fn ($q) => $q->where('outcome', 'won'))
            ->selectRaw('DATE(closed_at) as day, SUM(amount) as total')
            ->groupByRaw('DATE(closed_at)')
            ->get();

        foreach ($won as $row) {
            $key = substr((string) $row->day, 0, 10);
            if (array_key_exists($key, $days)) {
                $days[$key] += (float) $row->total;
            }
        }

        $sales = ShopSale::query()
            ->where('company_id', $companyId)
            ->where('status', '!=', ShopSale::STATUS_CANCELLED)
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('DATE(created_at) as day, SUM(total_amount) as total')
            ->groupByRaw('DATE(created_at)')
            ->get();

        foreach ($sales as $row) {
            $key = substr((string) $row->day, 0, 10);
            if (array_key_exists($key, $days)) {
                $days[$key] += (float) $row->total;
            }
        }

        $points = [];
        foreach ($days as $date => $amount) {
            $points[] = [
                'date' => $date,
                'amount' => round($amount, 2),
            ];
        }

        return $points;
    }

    /**
     * @return list<array{name: string, color: string, count: int, percent: int, outcome: ?string}>
     */
    private function stages(int $companyId, int $dealsTotal): array
    {
        $rows = Deal::query()
            ->where('deals.company_id', $companyId)
            ->join('stages', 'stages.id', '=', 'deals.stage_id')
            ->selectRaw('stages.name as name, stages.color as color, stages.outcome as outcome, stages.sort_order as sort_order, COUNT(*) as deals_count')
            ->groupBy('stages.id', 'stages.name', 'stages.color', 'stages.outcome', 'stages.sort_order')
            ->orderBy('stages.sort_order')
            ->get();

        $buckets = [];
        foreach ($rows as $row) {
            $name = trim((string) $row->name);
            $key = mb_strtolower($name);
            if ($key === '') {
                continue;
            }

            $count = (int) $row->deals_count;
            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'name' => $name,
                    'name_count' => 0,
                    'count' => 0,
                    'outcome' => $row->outcome,
                    'sort' => (int) $row->sort_order,
                    'colors' => [],
                ];
            }

            $buckets[$key]['count'] += $count;
            if ($count > $buckets[$key]['name_count']) {
                $buckets[$key]['name'] = $name;
                $buckets[$key]['name_count'] = $count;
                $buckets[$key]['sort'] = (int) $row->sort_order;
            }
            if ($row->outcome === 'won' || $row->outcome === 'lost') {
                $buckets[$key]['outcome'] = $row->outcome;
            }
            if (is_string($row->color) && str_starts_with($row->color, '#')) {
                $buckets[$key]['colors'][$row->color] = ($buckets[$key]['colors'][$row->color] ?? 0) + $count;
            }
        }

        uasort($buckets, function (array $a, array $b) {
            $rank = ['won' => 1, 'lost' => 2];
            $left = $rank[$a['outcome']] ?? 0;
            $right = $rank[$b['outcome']] ?? 0;

            return $left <=> $right ?: $a['sort'] <=> $b['sort'] ?: strcmp($a['name'], $b['name']);
        });

        $palette = ['#3b82f6', '#22c55e', '#f59e0b', '#a855f7', '#f43f5e', '#06b6d4', '#64748b'];
        $outcomeColors = [
            'won' => '#22c55e',
            'lost' => '#ef4444',
        ];

        $stages = [];
        foreach (array_values($buckets) as $index => $bucket) {
            $color = $outcomeColors[$bucket['outcome']] ?? null;
            if ($color === null && $bucket['colors'] !== []) {
                arsort($bucket['colors']);
                $color = (string) array_key_first($bucket['colors']);
            }

            $stages[] = [
                'name' => $bucket['name'],
                'color' => $color ?? $palette[$index % count($palette)],
                'count' => $bucket['count'],
                'percent' => $dealsTotal > 0 ? (int) round($bucket['count'] / $dealsTotal * 100) : 0,
                'outcome' => $bucket['outcome'],
            ];
        }

        return $stages;
    }

    /**
     * @return list<array{name: string, deals: int, revenue: float, conversion: ?float}>
     */
    private function managers(int $companyId, Carbon $start, Carbon $end): array
    {
        $dealRows = Deal::query()
            ->where('company_id', $companyId)
            ->whereBetween('created_at', [$start, $end])
            ->whereNotNull('user_id')
            ->selectRaw('user_id, COUNT(*) as deals_count')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $wonRows = Deal::query()
            ->where('company_id', $companyId)
            ->whereBetween('closed_at', [$start, $end])
            ->whereNotNull('user_id')
            ->whereHas('stage', fn ($q) => $q->where('outcome', 'won'))
            ->selectRaw('user_id, COUNT(*) as won_count, SUM(amount) as revenue')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $saleRows = ShopSale::query()
            ->where('company_id', $companyId)
            ->where('status', '!=', ShopSale::STATUS_CANCELLED)
            ->whereBetween('created_at', [$start, $end])
            ->whereNotNull('user_id')
            ->selectRaw('user_id, COUNT(*) as sales_count, SUM(total_amount) as revenue')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $ids = $dealRows->keys()
            ->merge($wonRows->keys())
            ->merge($saleRows->keys())
            ->unique()
            ->filter()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $names = User::query()->whereIn('id', $ids)->pluck('name', 'id');

        return $ids->map(function ($id) use ($dealRows, $wonRows, $saleRows, $names) {
            $deals = (int) ($dealRows[$id]->deals_count ?? 0) + (int) ($saleRows[$id]->sales_count ?? 0);
            $won = (int) ($wonRows[$id]->won_count ?? 0) + (int) ($saleRows[$id]->sales_count ?? 0);
            $revenue = (float) ($wonRows[$id]->revenue ?? 0) + (float) ($saleRows[$id]->revenue ?? 0);

            return [
                'name' => (string) ($names[$id] ?? ''),
                'deals' => $deals,
                'revenue' => round($revenue, 2),
                'conversion' => $deals > 0 ? round($won / $deals * 100) : null,
            ];
        })->sortByDesc('revenue')->take(8)->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recent(int $companyId, Carbon $start, Carbon $end): array
    {
        $deals = Deal::query()
            ->with(['stage:id,name,outcome', 'client:id,name'])
            ->where('company_id', $companyId)
            ->whereBetween('created_at', [$start, $end])
            ->latest()
            ->limit(8)
            ->get()
            ->map(function (Deal $deal) {
                $outcome = $deal->stage?->outcome;

                return [
                    'kind' => 'deal',
                    'title' => $deal->title,
                    'subtitle' => $deal->client?->name,
                    'document_number' => null,
                    'amount' => (float) $deal->amount,
                    'status' => $outcome === 'won' ? 'won' : ($outcome === 'lost' ? 'lost' : 'open'),
                    'status_label' => $deal->stage?->name,
                    'at' => $deal->created_at?->toIso8601String(),
                ];
            });

        $sales = ShopSale::query()
            ->with(['client:id,name', 'conversation:id,channel'])
            ->where('company_id', $companyId)
            ->where('status', '!=', ShopSale::STATUS_CANCELLED)
            ->whereBetween('created_at', [$start, $end])
            ->latest()
            ->limit(8)
            ->get()
            ->map(function (ShopSale $sale) {
                return [
                    'kind' => 'sale',
                    'title' => null,
                    'subtitle' => $sale->client?->name ?: $this->channelLabel($sale->conversation?->channel),
                    'document_number' => $sale->shop_document_number,
                    'amount' => (float) $sale->total_amount,
                    'status' => $sale->status === ShopSale::STATUS_UPDATED ? 'updated' : 'sold',
                    'status_label' => null,
                    'at' => $sale->created_at?->toIso8601String(),
                ];
            });

        return $deals->concat($sales)
            ->sortByDesc('at')
            ->take(6)
            ->values()
            ->all();
    }

    private function channelLabel(?string $channel): ?string
    {
        return match ($channel) {
            'whatsapp' => 'WhatsApp',
            'telegram' => 'Telegram',
            'instagram' => 'Instagram',
            'facebook' => 'Facebook',
            default => null,
        };
    }
}
