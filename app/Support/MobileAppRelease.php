<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Storage;

class MobileAppRelease
{
    public const SETTING_KEY = 'mobile_app';

    public const DISK = 'local';

    public const PATH = 'mobile-app/erlanpro-messenger.apk';

    public const DOWNLOAD_NAME = 'ErlanPro-Messenger.apk';

    /**
     * @return array{version_name: string, version_code: int, has_file: bool, size: int|null, updated_at: string|null}
     */
    public static function current(): array
    {
        $stored = PlatformSetting::getValue(self::SETTING_KEY, []);
        $stored = is_array($stored) ? $stored : [];
        $hasFile = Storage::disk(self::DISK)->exists(self::PATH);

        return [
            'version_name' => (string) ($stored['version_name'] ?? ''),
            'version_code' => (int) ($stored['version_code'] ?? 0),
            'has_file' => $hasFile,
            'size' => $hasFile ? (int) Storage::disk(self::DISK)->size(self::PATH) : null,
            'updated_at' => isset($stored['updated_at']) ? (string) $stored['updated_at'] : null,
        ];
    }

    /**
     * @return array{version_name: string, version_code: int, available: bool, download_url: string, updated_at: string|null}
     */
    public static function forFrontend(): array
    {
        $current = self::current();

        return [
            'version_name' => $current['version_name'],
            'version_code' => $current['version_code'],
            'available' => $current['has_file'] && $current['version_code'] > 0 && $current['version_name'] !== '',
            'download_url' => route('mobile-app.download', [], false),
            'updated_at' => $current['updated_at'],
        ];
    }
}
