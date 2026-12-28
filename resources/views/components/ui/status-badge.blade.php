@props(['status'])
<x-ui.badge :variant="$status->variant()" {{ $attributes }}>{{ $status->label() }}</x-ui.badge>
