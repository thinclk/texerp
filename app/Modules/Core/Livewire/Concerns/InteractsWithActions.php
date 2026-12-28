<?php

namespace App\Modules\Core\Livewire\Concerns;

use App\Modules\Core\Exceptions\DomainException;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Shared plumbing for thin Livewire components: run an Action, turn business-rule
 * and authorisation failures into toasts, and announce success. All real
 * enforcement happens inside the Actions/Policies, never here.
 */
trait InteractsWithActions
{
    use ShowsToasts;

    /** Livewire hook: validation that bubbles up (e.g. $this->validate()) also raises a warning toast. */
    public function exception($e, $stopPropagation): void
    {
        if ($e instanceof ValidationException) {
            $this->warnInvalid($e->errors());
        }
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
