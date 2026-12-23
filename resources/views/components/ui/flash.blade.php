{{-- Session flash messages (success / warning / error / status) rendered as toasts. --}}
@php
    $flashes = collect(['success' => 'success', 'status' => 'success', 'warning' => 'warning', 'error' => 'error', 'info' => 'info'])
        ->map(fn ($type, $key) => session($key) ? ['type' => $type, 'message' => session($key)] : null)->filter()->values();
@endphp
@if ($flashes->isNotEmpty())
    <div x-data x-init='@json($flashes).forEach(m => $store.toasts.push(m))'></div>
@endif
