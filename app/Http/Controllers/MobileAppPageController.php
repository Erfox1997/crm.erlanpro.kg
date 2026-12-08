<?php

namespace App\Http\Controllers;

use App\Support\MobileAppRelease;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MobileAppPageController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('MobileApp/Index', [
            'release' => MobileAppRelease::forFrontend(),
        ]);
    }

    public function download(): StreamedResponse
    {
        abort_unless(
            Storage::disk(MobileAppRelease::DISK)->exists(MobileAppRelease::PATH),
            404,
        );

        return Storage::disk(MobileAppRelease::DISK)->download(
            MobileAppRelease::PATH,
            MobileAppRelease::DOWNLOAD_NAME,
            ['Content-Type' => 'application/vnd.android.package-archive'],
        );
    }
}
