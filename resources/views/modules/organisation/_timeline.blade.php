{{-- Activity timeline of one record (shown only to users with core.audit.view). --}}
@if ($activity !== null)
    <section class="mt-6" aria-labelledby="activity-heading">
        <h2 id="activity-heading" class="mb-3 text-base font-semibold">Activity</h2>
        <ol class="relative space-y-4 border-l border-line pl-5 text-sm">
            @forelse ($activity as $entry)
                @foreach (App\Modules\Core\Support\AuditSentence::lines($entry, auth()->user()) as $line)
                    <li wire:key="act-{{ $entry->id }}-{{ $loop->index }}" class="relative">
                        <span class="absolute -left-[1.6rem] top-1.5 size-2 rounded-full bg-muted" aria-hidden="true"></span>
                        <span class="text-ink">{{ $line }}</span>
                        <span class="text-muted"> · <time datetime="{{ $entry->created_at->toIso8601String() }}" title="{{ $entry->created_at->format('j M Y H:i:s') }}">{{ $entry->created_at->diffForHumans() }}</time></span>
                    </li>
                @endforeach
            @empty
                <li class="text-muted">No activity recorded.</li>
            @endforelse
        </ol>
        @if ($hasMoreActivity)<x-ui.button size="sm" class="mt-3" wire:click="showMoreActivity">Show more</x-ui.button>@endif
    </section>
@endif
