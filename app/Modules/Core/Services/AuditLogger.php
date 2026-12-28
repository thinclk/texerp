<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Reusable audit trail writer. Every module records its events through this
 * service. Secrets are redacted by key name before anything is stored.
 */
class AuditLogger
{
    public const REDACTED = '[redacted]';

    /**
     * @param  string  $event  dotted identifier, e.g. "user.created"
     * @param  array<string, mixed>|null  $old  values before the change
     * @param  array<string, mixed>|null  $new  values after the change
     * @param  User|null  $actor  defaults to the authenticated user
     */
    public function record(
        string $event,
        ?Model $entity = null,
        ?array $old = null,
        ?array $new = null,
        ?User $actor = null,
        ?string $label = null,
    ): AuditLog {
        $actor ??= Auth::user();
        $request = $this->request();

        return AuditLog::create([
            'user_id' => $actor?->getKey(),
            'event' => $event,
            'entity_type' => $entity ? class_basename($entity) : null,
            'entity_id' => $entity?->getKey(),
            'entity_label' => Str::limit($label ?? $this->labelFor($entity) ?? '', 250, '') ?: null,
            'old_values' => $old === null ? null : $this->redact($old),
            'new_values' => $new === null ? null : $this->redact($new),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') ?: null : null,
        ]);
    }

    /**
     * Values that differ between $before and $after (only changed keys on each side).
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public function diff(array $before, array $after): array
    {
        $old = $new = [];
        foreach ($after as $key => $value) {
            if (($before[$key] ?? null) != $value) {
                $old[$key] = $before[$key] ?? null;
                $new[$key] = $value;
            }
        }

        return [$old, $new];
    }

    /** Recursively replace values of sensitive keys. */
    public function redact(array $values): array
    {
        $needles = array_map('strtolower', config('tex.audit.redact', []));

        $walk = function (array $data) use (&$walk, $needles): array {
            $out = [];
            foreach ($data as $key => $value) {
                $lower = strtolower((string) $key);
                $sensitive = collect($needles)->contains(fn ($n) => $n !== '' && str_contains($lower, $n));
                if ($sensitive) {
                    $out[$key] = self::REDACTED;
                } elseif (is_array($value)) {
                    $out[$key] = $walk($value);
                } elseif ($value instanceof \BackedEnum) {
                    $out[$key] = $value->value;
                } elseif (is_scalar($value) || $value === null) {
                    $out[$key] = is_string($value) ? Str::limit($value, 500, '…') : $value;
                } else {
                    $out[$key] = '['.get_debug_type($value).']';
                }
            }

            return $out;
        };

        return $walk($values);
    }

    private function labelFor(?Model $entity): ?string
    {
        return $entity ? ($entity->getAttribute('username') ?? $entity->getAttribute('name')) : null;
    }

    private function request(): ?Request
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return null;
        }

        return app()->bound('request') ? request() : null;
    }
}
