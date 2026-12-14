<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientFieldDefinition;
use App\Services\Client\ClientFieldService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class ClientSourceReportController extends Controller
{
    public function __construct(
        private ClientFieldService $clientFields,
    ) {}

    public function index(Request $request): Response
    {
        $companyId = (int) $request->user()->company_id;
        $this->clientFields->ensureDefaultFields($companyId);

        $month = (string) $request->query('month', now()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = now()->format('Y-m');
        }

        $start = Carbon::createFromFormat('Y-m', $month);
        if (! $start) {
            $start = now();
            $month = $start->format('Y-m');
        }
        $start = $start->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $definition = ClientFieldDefinition::query()
            ->where('company_id', $companyId)
            ->where('key', ClientFieldService::DEFAULT_SOURCE_KEY)
            ->first();

        $options = array_values(array_filter(
            is_array($definition?->options) ? $definition->options : ClientFieldService::defaultSourceOptions(),
            fn ($option) => is_string($option) && trim($option) !== '',
        ));

        $counts = [];
        foreach ($options as $option) {
            $counts[$option] = 0;
        }

        $unspecified = 0;
        $clients = Client::query()
            ->where('company_id', $companyId)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<=', $end)
            ->get(['id', 'custom_fields']);

        foreach ($clients as $client) {
            $fields = is_array($client->custom_fields) ? $client->custom_fields : [];
            $source = trim((string) ($fields[ClientFieldService::DEFAULT_SOURCE_KEY] ?? ''));
            if ($source === '') {
                $unspecified++;

                continue;
            }

            $counts[$source] = ($counts[$source] ?? 0) + 1;
        }

        $total = $clients->count();
        $rows = [];
        foreach ($counts as $source => $count) {
            $rows[] = [
                'source' => $source,
                'count' => $count,
                'percent' => $total > 0 ? round($count / $total * 100, 1) : 0,
            ];
        }

        usort($rows, function (array $a, array $b) {
            if ($a['count'] === $b['count']) {
                return strcmp($a['source'], $b['source']);
            }

            return $b['count'] <=> $a['count'];
        });

        if ($unspecified > 0 || $rows === []) {
            $rows[] = [
                'source' => 'Не указан',
                'count' => $unspecified,
                'percent' => $total > 0 ? round($unspecified / $total * 100, 1) : 0,
            ];
        }

        return Inertia::render('ClientSources/Index', [
            'month' => $month,
            'monthLabel' => $start->copy()->locale('ru')->translatedFormat('F Y'),
            'total' => $total,
            'rows' => $rows,
            'pageTitle' => 'Откуда пришли клиенты',
        ]);
    }
}
