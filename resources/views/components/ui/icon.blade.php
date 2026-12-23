@props(['name'])
@php
    $paths = [
        'home' => 'M3 11.5 12 4l9 7.5M5.5 10v9.5h13V10',
        'users' => 'M16 19v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 17.5V19M10 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM20 19v-1.5a3.5 3.5 0 0 0-2.5-3.35M15.5 5.2a3 3 0 0 1 0 5.6',
        'user' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4.5 20a7.5 7.5 0 0 1 15 0',
        'shield' => 'M12 3 5 6v5.5c0 4.2 3 7.7 7 9.5 4-1.8 7-5.3 7-9.5V6l-7-3zM9 12l2 2 4-4',
        'key' => 'M15 7a4 4 0 1 0-3.8 4L4 18.5V21h3v-2h2v-2h2l1.6-1.6A4 4 0 0 0 15 7zM16.5 7.5h.01',
        'clipboard' => 'M9 4h6v3H9zM7 5.5H5.5v15h13v-15H17M8.5 12h7M8.5 16h5',
        'cog' => 'M4 7h9M17 7h3M4 17h3M11 17h9M15 5v4M9 15v4',
        'lock' => 'M6.5 11V8a5.5 5.5 0 0 1 11 0v3M5 11h14v9.5H5z',
        'sun' => 'M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6 7 7M17 17l1.4 1.4M5.6 18.4 7 17M17 7l1.4-1.4',
        'moon' => 'M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5z',
        'monitor' => 'M4 5h16v11H4zM9 20h6M12 16v4',
        'logout' => 'M10 4H5v16h5M15 8l4 4-4 4M19 12H9',
        'menu' => 'M4 6h16M4 12h16M4 18h16',
        'x' => 'M6 6l12 12M18 6 6 18',
        'search' => 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4-4',
        'plus' => 'M12 5v14M5 12h14',
        'chevron-down' => 'M6 9l6 6 6-6',
        'chevron-up' => 'M6 15l6-6 6 6',
        'chevron-left' => 'M15 6l-6 6 6 6',
        'chevron-right' => 'M9 6l6 6-6 6',
        'chevrons-left' => 'M11 7l-5 5 5 5M18 7l-5 5 5 5',
        'eye' => 'M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12zM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
        'eye-off' => 'M4 4l16 16M9.9 6A9.6 9.6 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a16 16 0 0 1-3 3.8M6.3 7.7A15.6 15.6 0 0 0 2.5 12S6 18.5 12 18.5c1.4 0 2.7-.3 3.8-.8M10 10a2.5 2.5 0 0 0 3.5 3.5',
        'check' => 'M5 12.5l4.5 4.5L19 7.5',
        'alert' => 'M12 4 2.5 20h19L12 4zM12 10v4.5M12 17.5v.01',
        'info' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 11v5M12 8v.01',
        'check-circle' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM8.5 12.5l2.5 2.5 4.5-5',
        'x-circle' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9.5 9.5l5 5M14.5 9.5l-5 5',
        'dots' => 'M12 5.5v1M12 11.5v1M12 17.5v1',
        'pencil' => 'M4 20h4L19 9l-4-4L4 16v4zM13.5 6.5l4 4',
        'columns' => 'M4 5h16v14H4zM9.5 5v14M15 5v14',
        'ban' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM5.6 5.6l12.8 12.8',
        'refresh' => 'M20 11a8 8 0 0 0-14.5-3.5M4 4v4h4M4 13a8 8 0 0 0 14.5 3.5M20 20v-4h-4',
        'trash' => 'M5 7h14M10 7V4.5h4V7M7 7l1 13h8l1-13M10.5 11v6M13.5 11v6',
        'inbox' => 'M4 13l2.5-7h11L20 13v6H4v-6zM4 13h5l1 2h4l1-2h5',
        'camera' => 'M4 8h3.5L9 6h6l1.5 2H20v11H4zM12 16.5a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
    ];
@endphp
<svg {{ $attributes->class(['inline-block shrink-0']) }} xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="{{ $paths[$name] ?? $paths['info'] }}" />
</svg>
