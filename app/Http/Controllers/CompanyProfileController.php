<?php

namespace App\Http\Controllers;

use App\Support\CompanyKnowledge;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CompanyProfileController extends Controller
{
    public function index(Request $request): Response
    {
        $company = $request->user()->company()->firstOrFail();

        return Inertia::render('CompanyProfile/Index', [
            'knowledge' => CompanyKnowledge::fromCompany($company),
            'companyName' => $company->name,
            'pageTitle' => 'О компании',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $company = $request->user()->company()->firstOrFail();

        $validated = $request->validate([
            'about' => 'nullable|string|max:8000',
            'products' => 'nullable|string|max:8000',
            'promotions' => 'nullable|string|max:8000',
            'services' => 'nullable|string|max:8000',
            'notes' => 'nullable|string|max:8000',
        ]);

        $settings = is_array($company->settings) ? $company->settings : [];
        $settings['knowledge'] = CompanyKnowledge::normalize($validated);
        $company->update(['settings' => $settings]);

        return back()->with('success', __('Сведения о компании сохранены.'));
    }
}
