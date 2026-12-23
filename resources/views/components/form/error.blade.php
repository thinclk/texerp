@props(['name'])
@error($name)
    <p class="mt-1 text-xs text-danger" role="alert">{{ $message }}</p>
@enderror
