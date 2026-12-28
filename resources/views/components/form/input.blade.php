@props(['name', 'type' => 'text'])
<input type="{{ $type }}" name="{{ $name }}" id="{{ $name }}" aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}"
       {{ $attributes->class(['w-full rounded border bg-surface px-2.5 py-1.5 text-sm placeholder:text-muted focus:outline-none focus:ring-1 disabled:opacity-60', 'border-line focus:border-brand focus:ring-brand' => ! $errors->has($name), 'border-danger focus:border-danger focus:ring-danger' => $errors->has($name)]) }}>
