{{-- Livewire tabs: sets the component property named by `model`. --}}
@props(['tabs', 'active', 'model' => 'tab'])
<div role="tablist" class="mb-4 flex gap-1 overflow-x-auto border-b border-line">
    @foreach ($tabs as $key => $label)
        <button type="button" role="tab" aria-selected="{{ $active === $key ? 'true' : 'false' }}" wire:click="$set('{{ $model }}', '{{ $key }}')"
                class="whitespace-nowrap border-b-2 px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-brand {{ $active === $key ? 'border-brand font-medium text-brand' : 'border-transparent text-muted hover:border-muted hover:text-ink' }}">{{ $label }}</button>
    @endforeach
</div>
