<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Support\MobileAppRelease;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class MobileAppReleaseController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('Admin/MobileApp/Edit', [
            'release' => MobileAppRelease::current(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $current = MobileAppRelease::current();
        $uploadError = $this->apkUploadError($request);
        if ($uploadError !== null) {
            return back()->withErrors(['apk' => $uploadError])->withInput();
        }

        $validated = $request->validate([
            'version_name' => ['required', 'string', 'max:32'],
            'version_code' => ['required', 'integer', 'min:1', 'max:2000000000'],
            'apk' => [$current['has_file'] ? 'nullable' : 'required', 'file', 'max:153600'],
        ], [
            'apk.required' => 'Загрузите файл приложения (.apk).',
            'apk.uploaded' => $this->apkUploadError($request) ?? 'Сервер не принял файл.',
            'apk.max' => 'Файл больше 150 МБ.',
        ]);

        $file = $request->file('apk');
        if ($file !== null) {
            $extension = strtolower($file->getClientOriginalExtension());
            if ($extension !== 'apk') {
                return back()->withErrors([
                    'apk' => 'Нужен файл с расширением .apk.',
                ])->withInput();
            }

            Storage::disk(MobileAppRelease::DISK)->putFileAs(
                'mobile-app',
                $file,
                'erlanpro-messenger.apk',
            );
        }

        PlatformSetting::setValue(MobileAppRelease::SETTING_KEY, [
            'version_name' => trim($validated['version_name']),
            'version_code' => (int) $validated['version_code'],
            'updated_at' => now()->toIso8601String(),
        ]);

        return redirect()
            ->route('admin.mobile-app.edit')
            ->with('success', 'Версия приложения сохранена. Клиенты со старой сборкой должны скачать эту.');
    }

    private function apkUploadError(Request $request): ?string
    {
        $file = $request->file('apk');
        if ($file === null || $file->isValid()) {
            return null;
        }

        $limits = 'Сейчас лимит файла '.ini_get('upload_max_filesize').', лимит запроса '.ini_get('post_max_size').'.';

        return match ($file->getError()) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Файл больше лимита сервера. '.$limits.' Для APK нужно минимум 64M.',
            UPLOAD_ERR_PARTIAL => 'Файл загрузился не до конца. Попробуйте ещё раз.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Сервер не смог сохранить файл во временную папку.',
            default => 'Сервер не принял файл. '.$limits,
        };
    }
}
