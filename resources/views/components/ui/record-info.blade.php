{{-- Compact "about this record" card used on every record page. Extra rows (e.g. last login) go in the slot. --}}
@props(['record', 'title' => 'Record'])
<x-ui.card :title="$title" {{ $attributes }}>
    <dl class="space-y-3 text-sm">
        {{ $slot }}
        <div><dt class="text-xs text-muted">Created</dt><dd><time datetime="{{ $record->created_at->toIso8601String() }}" title="{{ $record->created_at->format('j M Y H:i:s') }}">{{ $record->created_at->format('j M Y H:i') }}</time> <span class="text-muted">· {{ $record->created_at->diffForHumans() }}</span></dd></div>
        <div><dt class="text-xs text-muted">Last updated</dt><dd><time datetime="{{ $record->updated_at->toIso8601String() }}" title="{{ $record->updated_at->format('j M Y H:i:s') }}">{{ $record->updated_at->format('j M Y H:i') }}</time> <span class="text-muted">· {{ $record->updated_at->diffForHumans() }}</span></dd></div>
    </dl>
</x-ui.card>
