<?php

namespace App\Modules\Core\Livewire\Concerns;

use App\Modules\Core\Exceptions\DomainException;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Shared plumbing for thin Livewire components: run an Action, turn business-rule
 * and authorisation failures into toasts, and announce success. All real
 * enforcement happens inside the Actions/Policies, never here.
 */
trait InteractsWithActions
{
    protected function toast(string $type, string $message): void
    {
        $this->dispatch('toast', type: $type, message: $message);
    }

    /**
     * @return array{0: bool, 1: mixed} [succeeded, result]
     */
    protected function attempt(Closure $callback, ?string $success = null): array
    {
        try {
            $result = $callback();
        } catch (DomainException $e) {
            $this->toast('error', $e->getMessage());

            return [false, null];
        } catch (AuthorizationException $e) {
            $this->toast('error', $e->getMessage() ?: 'You are not allowed to do that.');

            return [false, null];
        }

        if ($success) {
            $this->toast('success', $success);
        }

        return [true, $result];
    }
}
