<?php

namespace App\Http\Controllers;

use App\Models\CommercialProposal;
use App\Models\Company;
use App\Services\ChatGpt\ChatGptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->map(fn (CommercialProposal $proposal) => $this->payload($proposal));

        $openId = (int) $request->query('proposal', 0);

        return Inertia::render('Proposals/Index', [
            'profile' => $profile,
            'proposals' => $proposals,
            'openId' => $openId > 0 ? $openId : null,
            'chatGptConnected' => $this->chatGpt->integrationForCompany((int) $company->id) !== null,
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
        $company = Company::query()->findOrFail($companyId);

        $validated = $request->validate([
            'counterparty_name' => 'nullable|string|max:180',
            'photo' => 'required|file|mimes:jpeg,jpg,png,webp,gif|max:16384',
        ]);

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
        $total = 0.0;
        foreach ($lines as $line) {
            $sum = round($line['qty'] * $line['price'], 2);
            $total += $sum;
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
            'number' => 'черновик',
            'counterparty_name' => trim((string) ($validated['counterparty_name'] ?? '')) ?: null,
            'items' => $items,
            'total_amount' => round($total, 2),
        ]);

        $proposal->update([
            'number' => 'КП-'.$proposal->created_at->format('ymd').'-'.$proposal->id,
        ]);

        return redirect()
            ->route('proposals.index', ['proposal' => $proposal->id])
            ->with('success', __('Коммерческое предложение составлено.'));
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
        return [
            'id' => $proposal->id,
            'number' => $proposal->number,
            'counterparty_name' => $proposal->counterparty_name,
            'items' => $proposal->items ?? [],
            'total_amount' => (float) $proposal->total_amount,
            'created_at' => $proposal->created_at?->format('d.m.Y'),
        ];
    }
}
