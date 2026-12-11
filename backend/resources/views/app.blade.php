<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') === 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{--
            Giao diện sáng, tối hoặc theo hệ điều hành (cookie "appearance", xem HandleAppearance và useAppearance).
            Chọn Tối thì máy chủ đã gắn lớp .dark; chọn Tự động thì đoạn mã dưới hỏi hệ điều hành trước khi vẽ trang.
            Màu nền đặt ngay từ đầu để trang không nháy trắng trước khi CSS tải xong.
        --}}
        <script>
            (function () {
                var appearance = @js($appearance ?? 'system');

                try {
                    var saved = localStorage.getItem('appearance');

                    if (saved === 'light' || saved === 'dark' || saved === 'system') {
                        appearance = saved;
                    }
                } catch (e) {}

                var dark = appearance === 'dark'
                    || (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);

                document.documentElement.classList.toggle('dark', dark);
            })();
        </script>

        <style>
            html {
                background-color: #F3F6F4;
            }

            html.dark {
                background-color: #0E1412;
                color-scheme: dark;
            }
        </style>

        {{-- Biểu tượng lá của CRM và khai báo ứng dụng web (PWA) để cài CRM như ứng dụng. --}}
        <link rel="icon" href="/favicon.ico" sizes="32x32">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="#0d8558">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="{{ config('app.name', 'ClaudeMarket') }}">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
