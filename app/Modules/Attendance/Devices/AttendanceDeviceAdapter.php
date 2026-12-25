<?php

namespace App\Modules\Attendance\Devices;

use App\Modules\Attendance\Models\Device;
use App\Modules\Attendance\Support\RawPunch;
use Carbon\CarbonImmutable;

/**
 * Contract for a future direct integration (e.g. a ZKTeco terminal once the owner supplies the model, protocol
 * and network details). NO implementation exists yet: nothing connects to a physical device.
 *
 * An adapter only translates what the device reports into RawPunch values; storing, matching and duplicate
 * detection stay in PunchIngestor, so every source behaves the same. Adapters must return identifiers and
 * timestamps only - never fingerprint or face templates or images. Credentials, when introduced, must be
 * stored encrypted and never serialised to the browser.
 */
interface AttendanceDeviceAdapter
{
    public function supports(Device $device): bool;

    /** True only when the device actually answered. */
    public function testConnection(Device $device): bool;

    /** @return iterable<RawPunch> events recorded since the given moment */
    public function fetchEvents(Device $device, ?CarbonImmutable $since = null): iterable;
}
