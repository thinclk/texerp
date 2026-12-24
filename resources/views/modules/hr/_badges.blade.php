{{-- Category / status / EPF badges of an employee. $e = Employee, $epf = whether the viewer may see EPF state. --}}
<x-ui.badge :variant="$e->employment_category->badge()">{{ $e->employment_category->label() }}</x-ui.badge>
<x-ui.badge :variant="$e->status->badge()">{{ $e->status->label() }}</x-ui.badge>
@if ($epf)<x-ui.badge :variant="$e->epf_registered ? 'brand' : 'neutral'">{{ $e->epf_registered ? 'EPF Registered' : 'Not Registered' }}</x-ui.badge>@endif
