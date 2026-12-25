{{-- Workspace title block. Actions (shortcut buttons) go in the slot. --}}
@props(['workspace'])
<x-ui.page-header :title="$workspace->label" :subtitle="$workspace->description"
    :breadcrumbs="\App\Modules\Core\Navigation\Breadcrumbs::for($workspace->key)">
    <x-slot:actions>{{ $slot }}</x-slot:actions>
</x-ui.page-header>
