@props(['show' => false, 'title' => 'Are you sure?', 'confirm' => '', 'cancel' => 'closeModal', 'label' => 'Confirm', 'variant' => 'primary'])
<x-ui.modal :show="$show" :title="$title" :close="$cancel">
    {{ $slot }}
    <x-slot:footer>
        <x-ui.button wire:click="{{ $cancel }}">Cancel</x-ui.button>
        <x-ui.button :variant="$variant" wire:click="{{ $confirm }}" :loading="$confirm">{{ $label }}</x-ui.button>
    </x-slot:footer>
</x-ui.modal>
