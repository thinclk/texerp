@props(['name', 'autocomplete' => 'current-password'])
<div x-data="{ show: false }" class="relative">
    <input :type="show ? 'text' : 'password'" name="{{ $name }}" id="{{ $name }}" autocomplete="{{ $autocomplete }}" aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}"
           {{ $attributes->class(['w-full rounded border bg-surface py-1.5 pl-2.5 pr-9 text-sm focus:outline-none focus:ring-1', 'border-line focus:border-brand focus:ring-brand' => ! $errors->has($name), 'border-danger focus:border-danger focus:ring-danger' => $errors->has($name)]) }}>
    <button type="button" x-on:click="show = ! show" class="absolute right-1.5 top-1/2 -translate-y-1/2 rounded p-1 text-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-brand" :aria-label="show ? 'Hide password' : 'Show password'" :aria-pressed="show.toString()">
        <x-ui.icon name="eye" class="size-4" x-show="! show" />
        <x-ui.icon name="eye-off" class="size-4" x-show="show" x-cloak />
    </button>
</div>
