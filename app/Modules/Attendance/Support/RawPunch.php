<?php

namespace App\Modules\Attendance\Support;

use Carbon\CarbonImmutable;

/** One event as delivered by any source (CSV row, manual entry, future device adapter), before matching and storing. */
final class RawPunch
{
    public function __construct(
        public readonly ?string $identifier,
        public readonly string $originalTimestamp,
        public readonly ?CarbonImmutable $occurredAt, // application time zone; null = unreadable
        public readonly string $timezone,
        public readonly string $type = 'unknown',
        public readonly ?string $originalType = null,
        public readonly ?int $deviceId = null,
        public readonly ?string $eventId = null,
        public readonly ?int $rowNumber = null,
        public readonly ?string $error = null,
    ) {}

    /**
     * Identity of the event at its source. With a device event id that id decides; otherwise source, identifier,
     * second and punch type. Unreadable rows are identified by their content so a re-upload does not add them again.
     */
    public function fingerprint(): string
    {
        $source = $this->deviceId ? "device:{$this->deviceId}" : 'file';
        $parts = match (true) {
            $this->eventId !== null => [$source, 'event', $this->eventId],
            $this->occurredAt === null => [$source, 'invalid', $this->identifier, $this->originalTimestamp, $this->originalType],
            default => [$source, $this->identifier, $this->occurredAt->format('Y-m-d H:i:s'), $this->type, $this->type === 'unknown' ? $this->originalType : null],
        };

        return hash('sha256', json_encode($parts));
    }
}
