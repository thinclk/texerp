<?php

namespace App\Modules\Core\Livewire\Concerns;

/** Side notifications raised by Livewire components. */
trait ShowsToasts
{
    protected function toast(string $type, string $message): void
    {
        $this->dispatch('toast', type: $type, message: $message);
    }

    /** A warning naming what still has to be filled in or corrected (the inputs also show their own errors). */
    protected function warnInvalid(array $errors): void
    {
        $lines = array_values(array_unique($this->invalidLines($errors)));
        $more = count($lines) - 6;
        $message = "Not saved. Please check:\n• ".implode("\n• ", array_slice($lines, 0, 6)).($more > 0 ? "\n…and {$more} more." : '');

        $this->dispatch('toast', type: 'warning', message: $message, timeout: 10000);
    }

    /** @return list<string> */
    protected function invalidLines(array $errors): array
    {
        return array_merge(...array_values($errors ?: [[]]));
    }
}
