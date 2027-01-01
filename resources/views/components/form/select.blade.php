@props(['name', 'create' => null])
@php $link = $attributes->get('disabled') ? null : App\Support\CreateLink::for($create); @endphp
<select name="{{ $name }}" id="{{ $name }}" aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}"
        {{ $attributes->class(['w-full rounded border bg-surface px-2.5 py-1.5 text-sm focus:outline-none focus:ring-1 disabled:opacity-60', 'border-line focus:border-brand focus:ring-brand' => ! $errors->has($name), 'border-danger' => $errors->has($name)]) }}>
    {{ $slot }}
    @if ($link)<option value="__create" data-create-url="{{ $link['url'] }}">+ Create new {{ $link['noun'] }}…</option>@endif
</select>
