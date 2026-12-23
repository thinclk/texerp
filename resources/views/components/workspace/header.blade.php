{{-- Workspace title block. Actions (shortcut buttons) go in the slot. --}}
@props(['workspace'])
<x-ui.page-header :title="$workspace->label" :subtitle="$workspace->description"
    :breadcrumbs="['Home' => route('core.home'), $workspace->label => null]">
    <x-slot:actions>{{ $slot }}</x-slot:actions>
</x-ui.page-header>
