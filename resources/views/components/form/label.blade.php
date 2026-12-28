@props(['required' => false])
<label {{ $attributes->class(['mb-1 block text-sm font-medium']) }}>{{ $slot }}@if ($required)<span class="text-danger" aria-hidden="true"> *</span>@endif</label>
