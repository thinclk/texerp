{{-- One form control from a field definition. Expects $field, $options (select), $disabled, $model (wire:model path prefix). --}}
@php $name = $field['name']; $path = $model.'.'.$name; $required = $field['required'] ?? false; @endphp
@if ($field['type'] === 'checkbox')
    <div class="{{ ($field['wide'] ?? false) ? 'sm:col-span-2' : '' }}">
        <x-form.checkbox wire:model="{{ $path }}" :label="$field['label']" :disabled="$disabled" />
        <x-form.error :name="$path" />
    </div>
@else
    <x-form.field :label="$field['label']" :name="$path" :required="$required" :hint="$field['hint'] ?? null" class="{{ ($field['wide'] ?? false) ? 'sm:col-span-2' : '' }}">
        @if ($field['type'] === 'select')
            <x-form.select :name="$path" :create="$name === 'parent_id' ? $m::key() : App\Support\CreateLink::keyFor($name)" wire:model="{{ $path }}" :disabled="$disabled">
                <option value="">{{ $required ? 'Select…' : '—' }}</option>
                @foreach ($options[$name] ?? [] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </x-form.select>
        @elseif ($field['type'] === 'textarea')
            <textarea name="{{ $path }}" id="{{ $path }}" rows="3" wire:model="{{ $path }}" @disabled($disabled)
                class="w-full rounded border border-line bg-surface px-2.5 py-1.5 text-sm focus:border-brand focus:outline-none focus:ring-1 focus:ring-brand disabled:opacity-60"></textarea>
        @else
            <x-form.input :name="$path" :type="in_array($field['type'], ['date', 'time', 'number']) ? $field['type'] : 'text'" wire:model="{{ $path }}" :disabled="$disabled" autocomplete="off" />
        @endif
    </x-form.field>
@endif
