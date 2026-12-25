{{-- One employee/date. Expects $s (ResolvedSchedule), $compact. Meaning is carried by text as well as colour. --}}
@php
    [$text, $tone] = match ($s->status) {
        'working' => [$s->shiftCode, $s->overnight ? 'bg-accent/25 text-ink' : 'bg-brand/10 text-brand'],
        'holiday_work' => [$s->shiftCode, 'bg-success/15 text-success ring-2 ring-success'],
        'weekly_off' => ['Off', 'bg-surface-muted text-muted'],
        'public_holiday' => ['PH', 'bg-danger/15 text-danger'],
        'company_holiday' => ['CH', 'bg-warning/20 text-warning'],
        'rest_day' => ['Rest', 'bg-surface-muted text-muted'],
        'unassigned' => ['?', 'border border-dashed border-muted text-muted'],
        default => ['—', 'text-muted'],
    };
    if ($compact && $text !== null) { $text = mb_substr($text, 0, $s->isScheduled() ? 1 : 4); }
@endphp
<span class="flex min-h-7 w-full items-center justify-center gap-0.5 rounded px-1 text-xs font-medium {{ $tone }}">
    @if ($s->overnight && $s->isScheduled())<span aria-hidden="true">☾</span>@endif{{ $text }}@if ($s->isOverride())<span aria-hidden="true">*</span>@endif
</span>
