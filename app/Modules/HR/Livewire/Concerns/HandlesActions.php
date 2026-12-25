<?php

namespace App\Modules\HR\Livewire\Concerns;

use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Livewire\Concerns\ShowsToasts;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** Runs an Action from a Livewire component: validation errors land on the right inputs, other failures become toasts. */
trait HandlesActions
{
    use ShowsToasts;

    /** @return array{0: bool, 1: mixed} */
    protected function run(Closure $callback, string $prefix = '', ?string $success = null): array
    {
        $this->resetErrorBag();
        try {
            $result = $callback();
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($prefix === '' ? $field : "{$prefix}.{$field}", $message);
                }
            }
            $this->warnInvalid($e->errors());

            return [false, null];
        } catch (DomainException|AuthorizationException $e) {
            $this->toast('error', $e->getMessage() ?: 'You are not allowed to do that.');

            return [false, null];
        }
        if ($success) {
            $this->toast('success', $success);
        }

        return [true, $result];
    }
}
