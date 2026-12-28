{{-- Quick-action button (a NavItem registered with shortcut: true). --}}
@props(['item'])
<x-ui.button :href="route($item->route)" :icon="$item->icon">{{ $item->label }}</x-ui.button>
