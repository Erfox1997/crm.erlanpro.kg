<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        <title inertia>{{ config('app.name', 'Laravel') }}</title>
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="#0195FE">
        <link rel="apple-touch-icon" href="/images/pwa-192.png">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
        <link href="https://fonts.bunny.net/css?family=manrope:400,500,600,700,800|source-serif-4:500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @if (
            (! empty($page['component']) && (
                str_starts_with($page['component'], 'TelegramMiniApp/')
                || $page['component'] === 'Messenger/Index'
            ))
            || request()->session()->get('telegram_mini_app')
            || request()->cookie('crm_tma')
            || request()->cookie('crm_mobile')
            || request()->boolean('mini')
            || request()->query('app') === 'android'
        )
            <script src="https://telegram.org/js/telegram-web-app.js"></script>
        @endif
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased {{ request()->session()->get('telegram_mini_app') || request()->cookie('crm_tma') || request()->cookie('crm_mobile') || request()->boolean('mini') || request()->query('app') === 'android' ? 'tma-app' : '' }}">
        @inertia
    </body>
</html>
