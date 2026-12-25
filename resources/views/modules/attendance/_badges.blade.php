{{-- Classification + review badges of one daily record ($r). --}}
@php $tone = match ($r->classification) { 'present', 'holiday_worked' => 'success', 'absent' => 'danger', 'pending', 'half_day', 'unscheduled_work' => 'warning', default => 'neutral' }; @endphp
<x-ui.badge :variant="$tone">{{ $r->classificationLabel() }}</x-ui.badge>
