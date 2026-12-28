{{-- Category / status / EPF badges of an employee. $e = Employee, $epf = whether the viewer may see EPF state. --}}
<x-ui.badge :variant="$e->employment_category->badge()">{{ $e->employment_category->label() }}</x-ui.badge>
<x-ui.badge :variant="$e->status->badge()">{{ $e->status->label() }}</x-ui.badge>
@if ($epf)@php $st = $e->epfState(); @endphp<x-ui.badge :variant="$st === 'registered' ? 'brand' : ($st === 'not_recorded' ? 'warning' : 'neutral')">{{ App\Modules\HR\Models\Employee::epfLabel($st) }}</x-ui.badge>@endif
