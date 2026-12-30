<?php

namespace App\Http\Controllers;

use App\Models\CommercialProposal;
use App\Models\Company;
use App\Models\User;
use App\Services\ChatGpt\ChatGptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CommercialProposalController extends Controller
{
    public function __construct(
        private ChatGptService $chatGpt,
    ) {}

    public function index(Request $request): Response
    {
        $company = Company::query()->findOrFail((int) $request->user()->company_id);
        $profile = $this->profile($company);

        $proposals = CommercialProposal::query()
            ->where('company_id', $company->id)
            ->with('manager:id,name')
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->map(fn (CommercialProposal $proposal) => $this->payload($proposal));

        $openId = (int) $request->query('proposal', 0);
        $managers = User::query()
            ->where('company_id', $company->id)
            ->whereNull('dismissed_at')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
            ])
            ->values();

        return Inertia::render('Proposals/Index', [
            'profile' => $profile,
            'proposals' => $proposals,
            'openId' => $openId > 0 ? $openId : null,
            'chatGptConnected' => $this->chatGpt->integrationForCompany((int) $company->id) !== null,
            'managers' => $managers,
            'defaultManagerId' => $request->user()->id,
            'today' => now()->toDateString(),
            'pageTitle' => 'Коммерческое предложение',
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'legal_name' => 'nullable|string|max:180',
            'phone' => 'nullable|string|max:64',
            'email' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:255',
            'logo' => 'nullable|image|mimes:jpeg,jpg,png,webp,gif|max:4096',
        ]);

        $company = Company::query()->findOrFail((int) $request->user()->company_id);
        if ($request->hasFile('logo')) {
            $company->storeLogo($request->file('logo'));
            $company->refresh();
        }
        $settings = $company->settings ?? [];
        $settings['proposal_profile'] = [
            'legal_name' => trim((string) ($validated['legal_name'] ?? '')),
            'phone' => trim((string) ($validated['phone'] ?? '')),
            'email' => trim((string) ($validated['email'] ?? '')),
            'address' => trim((string) ($validated['address'] ?? '')),
        ];
        $company->update(['settings' => $settings]);

        return back()->with('success', __('Данные организации сохранены.'));
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;

        $validated = $request->validate([
            'counterparty_name' => 'nullable|string|max:180',
            'photo' => 'required|file|mimes:jpeg,jpg,png,webp,gif|max:16384',
            'discount_percent' => 'nullable|numeric|min:0|max:500',
            'adjustment_type' => 'nullable|in:discount,markup',
            'manager_user_id' => 'required|integer',
            'issued_on' => 'required|date',
        ]);
        $manager = $this->managerForCompany($companyId, (int) $validated['manager_user_id']);
        $adjustmentType = $this->adjustmentType($validated['adjustment_type'] ?? 'discount');
        $discount = $this->adjustmentPercent($adjustmentType, $validated['discount_percent'] ?? 0);
        $issuedOn = Carbon::parse($validated['issued_on'])->startOfDay();

        $integration = $this->chatGpt->integrationForCompany($companyId);
        if (! $integration) {
            return back()->withErrors([
                'photo' => __('Подключите ChatGPT в разделе «Интеграции».'),
            ]);
        }

        $photo = $request->file('photo');
        $binary = file_get_contents($photo->getRealPath() ?: '');
        if (! is_string($binary) || $binary === '') {
            return back()->withErrors(['photo' => __('Не удалось прочитать фото.')]);
        }

        $mime = $photo->getMimeType() ?: 'image/jpeg';
        if (! str_starts_with($mime, 'image/')) {
            $mime = 'image/jpeg';
        }

        try {
            $lines = $this->chatGpt->extractQuoteItems($integration, $binary, $mime);
        } catch (\Throwable $e) {
            return back()->withErrors(['photo' => $e->getMessage()]);
        }

        $items = [];
        foreach ($lines as $line) {
            $sum = round($line['qty'] * $line['price'], 2);
            $items[] = [
                'name' => $line['name'],
                'unit' => $line['unit'],
                'qty' => $line['qty'],
                'price' => $line['price'],
                'sum' => $sum,
            ];
        }

        $proposal = CommercialProposal::query()->create([
            'company_id' => $companyId,
            'user_id' => $request->user()->id,
            'manager_user_id' => $manager->id,
            'number' => 'черновик',
            'counterparty_name' => trim((string) ($validated['counterparty_name'] ?? '')) ?: null,
            'items' => $items,
            'total_amount' => $this->adjustedTotal($items, $discount, $adjustmentType),
            'discount_percent' => $discount,
            'adjustment_type' => $adjustmentType,
            'issued_on' => $issuedOn->toDateString(),
        ]);

        $proposal->update([
            'number' => 'КП-'.$issuedOn->format('ymd').'-'.$proposal->id,
        ]);

        return redirect()
            ->route('proposals.index', ['proposal' => $proposal->id])
            ->with('success', __('Коммерческое предложение составлено.'));
    }

    public function update(Request $request, CommercialProposal $proposal): RedirectResponse
    {
        $companyId = (int) $request->user()->company_id;
        abort_unless((int) $proposal->company_id === $companyId, 404);

        $validated = $request->validate([
            'discount_percent' => 'required|numeric|min:0|max:500',
            'adjustment_type' => 'required|in:discount,markup',
            'manager_user_id' => 'required|integer',
            'issued_on' => 'required|date',
        ]);

        $manager = $this->managerForCompany($companyId, (int) $validated['manager_user_id']);
        $adjustmentType = $this->adjustmentType($validated['adjustment_type']);
        $discount = $this->adjustmentPercent($adjustmentType, $validated['discount_percent']);

        $proposal->update([
            'discount_percent' => $discount,
            'adjustment_type' => $adjustmentType,
            'manager_user_id' => $manager->id,
            'issued_on' => Carbon::parse($validated['issued_on'])->toDateString(),
            'total_amount' => $this->adjustedTotal($proposal->items ?? [], $discount, $adjustmentType),
        ]);

        return back()->with('success', __('Коммерческое предложение обновлено.'));
    }

    private function managerForCompany(int $companyId, int $userId): User
    {
        $manager = User::query()
            ->where('company_id', $companyId)
            ->whereKey($userId)
            ->first();

        if (! $manager) {
            throw ValidationException::withMessages([
                'manager_user_id' => __('Выберите менеджера компании.'),
            ]);
        }

        return $manager;
    }

    private function adjustmentType(mixed $type): string
    {
        return $type === 'markup' ? 'markup' : 'discount';
    }

    private function adjustmentPercent(string $type, mixed $percent): float
    {
        $value = round(max(0, (float) $percent), 2);
        $max = $type === 'markup' ? 500 : 100;

        if ($value > $max) {
            throw ValidationException::withMessages([
                'discount_percent' => $type === 'markup'
                    ? __('Надбавка не может быть больше 500%.')
                    : __('Скидка не может быть больше 100%.'),
            ]);
        }

        return $value;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function adjustedTotal(array $items, float $percent, string $type): float
    {
        $safe = max(0, $percent);
        $factor = $type === 'markup'
            ? (100 + min(500, $safe)) / 100
            : (100 - min(100, $safe)) / 100;
        $total = 0.0;

        foreach ($items as $item) {
            $price = round(((float) ($item['price'] ?? 0)) * $factor, 2);
            $qty = (float) ($item['qty'] ?? 0);
            $total += round($price * $qty, 2);
        }

        return round($total, 2);
    }

    /**
     * @return array{legal_name: string, phone: string, email: string, address: string, logo_url: ?string}
     */
    private function profile(Company $company): array
    {
        $stored = is_array($company->settings['proposal_profile'] ?? null)
            ? $company->settings['proposal_profile']
            : [];

        return [
            'legal_name' => (string) ($stored['legal_name'] ?? $company->name),
            'phone' => (string) ($stored['phone'] ?? ''),
            'email' => (string) ($stored['email'] ?? ''),
            'address' => (string) ($stored['address'] ?? ''),
            'logo_url' => $company->logo_url,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(CommercialProposal $proposal): array
    {
        $issued = $proposal->issued_on ?? $proposal->created_at;

        return [
            'id' => $proposal->id,
            'number' => $proposal->number,
            'counterparty_name' => $proposal->counterparty_name,
            'items' => $proposal->items ?? [],
            'total_amount' => (float) $proposal->total_amount,
            'discount_percent' => (float) $proposal->discount_percent,
            'adjustment_type' => $proposal->adjustment_type === 'markup' ? 'markup' : 'discount',
            'manager_user_id' => $proposal->manager_user_id,
            'manager_name' => $proposal->manager?->name ?? '',
            'issued_on' => $issued?->format('Y-m-d'),
            'issued_on_label' => $issued?->format('d.m.Y'),
            'created_at' => $proposal->created_at?->format('d.m.Y'),
        ];
    }
}
