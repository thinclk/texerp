{{-- One HR form control. Expects $label, $path (wire:model path); optional $type, $options, $required, $hint, $disabled, $wide, $live, $blank, $rows. --}}
@php $type = $type ?? 'text'; $disabled = $disabled ?? false; $live = $live ?? false; @endphp
<x-form.field :label="$label" :name="$path" :required="$required ?? false" :hint="$hint ?? null" class="{{ ($wide ?? false) ? 'sm:col-span-2' : '' }}">
    @if ($type === 'select')
        @if ($live)
            <x-form.select :name="$path" :create="App\Support\CreateLink::keyFor($path)" wire:model.live="{{ $path }}" :disabled="$disabled">
                <option value="">{{ $blank ?? (($required ?? false) ? 'Select…' : '—') }}</option>
                @foreach ($options as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
            </x-form.select>
        @else
            <x-form.select :name="$path" :create="App\Support\CreateLink::keyFor($path)" wire:model="{{ $path }}" :disabled="$disabled">
                <option value="">{{ $blank ?? (($required ?? false) ? 'Select…' : '—') }}</option>
                @foreach ($options as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
            </x-form.select>
        @endif
    @elseif ($type === 'textarea')
        <textarea name="{{ $path }}" id="{{ $path }}" rows="{{ $rows ?? 2 }}" wire:model="{{ $path }}" @disabled($disabled)
            class="w-full rounded border border-line bg-surface px-2.5 py-1.5 text-sm focus:border-brand focus:outline-none focus:ring-1 focus:ring-brand disabled:opacity-60"></textarea>
    @elseif ($live)
        <x-form.input :name="$path" :type="$type" wire:model.live="{{ $path }}" :disabled="$disabled" autocomplete="off" />
    @else
        <x-form.input :name="$path" :type="$type" wire:model="{{ $path }}" :disabled="$disabled" autocomplete="off" />
    @endif
</x-form.field>
