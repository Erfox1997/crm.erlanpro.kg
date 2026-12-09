<?php

namespace App\Http\Controllers;

use App\Models\CompanyExpense;
use App\Models\ShopSale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class CompanyExpenseController extends Controller
{
    public function index(Request $request): Response
    {
        $companyId = (int) $request->user()->company_id;
        $from = $this->dateOr($request->query('from'), now()->startOfMonth());
        $to = $this->dateOr($request->query('to'), now());

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        $expenses = CompanyExpense::query()
            ->where('company_id', $companyId)
            ->whereDate('spent_on', '>=', $from->toDateString())
            ->whereDate('spent_on', '<=', $to->toDateString())
            ->orderByDesc('spent_on')
            ->orderByDesc('id')
            ->get();

        $byTitle = [];
        foreach ($expenses as $expense) {
            $key = trim($expense->title);
            $byTitle[$key] = ($byTitle[$key] ?? 0) + (float) $expense->amount;
        }

        arsort($byTitle);

        $groups = [];
        foreach ($byTitle as $title => $amount) {
            $groups[] = [
                'title' => $title,
                'amount' => round($amount, 2),
            ];
        }

        $salesTotal = (float) ShopSale::query()
            ->where('company_id', $companyId)
            ->where('status', '!=', ShopSale::STATUS_CANCELLED)
            ->whereDate('created_at', '>=', $from->toDateString())
            ->whereDate('created_at', '<=', $to->toDateString())
            ->sum('total_amount');

        return Inertia::render('Expenses/Index', [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'total' => round((float) $expenses->sum(fn (CompanyExpense $expense) => (float) $expense->amount), 2),
            'salesTotal' => round($salesTotal, 2),
            'groups' => $groups,
            'expenses' => $expenses->map(fn (CompanyExpense $expense) => [
                'id' => $expense->id,
                'title' => $expense->title,
                'amount' => (float) $expense->amount,
                'spent_on' => $expense->spent_on?->format('d.m.Y'),
                'note' => $expense->note,
            ])->values(),
            'pageTitle' => 'Расходы',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:120',
            'amount' => 'required|numeric|min:0.01|max:999999999',
            'spent_on' => 'required|date',
            'note' => 'nullable|string|max:255',
        ]);

        CompanyExpense::query()->create([
            'company_id' => (int) $request->user()->company_id,
            'user_id' => $request->user()->id,
            'title' => trim($validated['title']),
            'amount' => $validated['amount'],
            'spent_on' => $validated['spent_on'],
            'note' => trim((string) ($validated['note'] ?? '')) ?: null,
        ]);

        return back()->with('success', __('Расход записан.'));
    }

    public function destroy(Request $request, CompanyExpense $expense): RedirectResponse
    {
        abort_unless((int) $expense->company_id === (int) $request->user()->company_id, 403);
        $expense->delete();

        return back()->with('success', __('Расход удалён.'));
    }

    private function dateOr(mixed $value, Carbon $fallback): Carbon
    {
        if (! is_string($value) || $value === '') {
            return $fallback->copy();
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return $fallback->copy();
        }
    }
}
