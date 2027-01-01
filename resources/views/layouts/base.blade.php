@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth
        <meta name="theme-url" content="{{ route('core.account.theme.update') }}">
    @endauth
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>

    {{-- Apply the theme before first paint to avoid a light/dark flash. A signed-in user's saved preference wins. --}}
    <script>
        (function () {
            var server = @json(auth()->user()?->preferred_theme?->value);
            if (server) { localStorage.setItem('tex-theme', server); }
            var p = localStorage.getItem('tex-theme') || 'system';
            if (p === 'dark' || (p === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-canvas text-ink">
    {{ $slot }}

    <x-ui.toasts />
    <x-ui.leave-dialog />
    @livewireScriptConfig
</body>
</html>
