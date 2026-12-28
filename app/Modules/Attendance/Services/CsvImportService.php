<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\Device;
use App\Modules\Attendance\Support\RawPunch;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Generator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Reads an attendance CSV row by row (never the whole file in memory) and turns rows into RawPunch values. */
class CsvImportService
{
    public const MAX_ROWS = 100000;

    public const DATE_FORMATS = ['Y-m-d' => '2027-03-31', 'd/m/Y' => '31/03/2027', 'm/d/Y' => '03/31/2027', 'd-m-Y' => '31-03-2027', 'd.m.Y' => '31.03.2027', 'Y/m/d' => '2027/03/31', 'd-M-Y' => '31-Mar-2027'];

    public const TIME_FORMATS = ['H:i:s' => '17:30:00', 'H:i' => '17:30', 'h:i:s A' => '05:30:00 PM', 'h:i A' => '05:30 PM'];

    /** Columns the user can map. */
    public const FIELDS = ['identifier' => 'Employee device ID', 'datetime' => 'Date and time (combined)', 'date' => 'Date', 'time' => 'Time', 'type' => 'Punch type', 'device' => 'Device code', 'event_id' => 'External event ID'];

    /** Words recognised per punch type; editable per import, numeric device codes are never assumed. */
    public const DEFAULT_WORDS = ['in' => 'in, check in, c/in', 'out' => 'out, check out, c/out', 'break_in' => 'break in, break-in', 'break_out' => 'break out, break-out'];

    /** @return list<string> the first row of the file */
    public function headers(string $path): array
    {
        foreach ($this->rows($path) as $row) {
            return array_map(fn ($h) => trim((string) $h), $row);
        }

        throw ValidationException::withMessages(['file' => 'The file is empty.']);
    }

    /** @return array<string, mixed> validated options */
    public function validateOptions(array $options): array
    {
        $v = Validator::make($options, [
            'columns' => ['required', 'array'],
            'columns.identifier' => ['required', 'integer', 'min:0'],
            'columns.*' => ['nullable', 'integer', 'min:0', 'max:200'],
            'date_format' => ['required', Rule::in(array_keys(self::DATE_FORMATS))],
            'time_format' => ['required', Rule::in(array_keys(self::TIME_FORMATS))],
            'timezone' => ['required', 'timezone:all'],
            'device_id' => ['nullable', 'integer', Rule::exists('hr_attendance_devices', 'id')->where('is_active', true)],
            'words' => ['array'], 'words.*' => ['nullable', 'string', 'max:200'],
        ], [], ['columns.identifier' => 'employee device ID column'])->validate();

        $c = array_map(fn ($i) => $i === null || $i === '' ? null : (int) $i, $v['columns']);
        if (($c['datetime'] ?? null) === null && (($c['date'] ?? null) === null || ($c['time'] ?? null) === null)) {
            throw ValidationException::withMessages(['columns.datetime' => 'Map either the combined date-and-time column, or both the date and the time column.']);
        }
        $v['columns'] = $c;
        $v['device_id'] = empty($v['device_id']) ? null : (int) $v['device_id'];

        return $v;
    }

    /** @return Generator<int, list<RawPunch>> batches of at most $size punches */
    public function batches(string $path, array $options, int $size = 500): Generator
    {
        $devices = Device::query()->where('is_active', true)->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [mb_strtoupper($code) => (int) $id])->all();
        $words = [];
        foreach (array_keys(self::DEFAULT_WORDS) as $type) {
            foreach (explode(',', (string) ($options['words'][$type] ?? self::DEFAULT_WORDS[$type])) as $word) {
                if (($word = mb_strtolower(trim($word))) !== '') {
                    $words[$word] = $type;
                }
            }
        }

        $batch = [];
        $line = 0;
        foreach ($this->rows($path) as $row) {
            if (++$line === 1) {
                continue; // header
            }
            if ($line > self::MAX_ROWS + 1) {
                throw ValidationException::withMessages(['file' => 'The file has more than '.number_format(self::MAX_ROWS).' rows. Split it and import the parts.']);
            }
            if (implode('', array_map(fn ($c) => trim((string) $c), $row)) === '') {
                continue;
            }
            $batch[] = $this->punch($row, $line, $options, $devices, $words);
            if (count($batch) === $size) {
                yield $batch;
                $batch = [];
            }
        }
        if ($batch !== []) {
            yield $batch;
        }
    }

    private function punch(array $row, int $line, array $o, array $devices, array $words): RawPunch
    {
        $cell = fn (string $field) => ($o['columns'][$field] ?? null) === null ? null : (trim($this->utf8((string) ($row[$o['columns'][$field]] ?? ''))) ?: null);
        $errors = [];

        $identifier = $cell('identifier'); // kept as text: leading zeros matter
        if ($identifier === null || mb_strlen($identifier) > 60) {
            $errors[] = 'Missing or over-long employee device ID.';
            $identifier = $identifier === null ? null : mb_substr($identifier, 0, 60);
        }

        $deviceId = $o['device_id'];
        if (($code = $cell('device')) !== null) {
            $deviceId = $devices[mb_strtoupper($code)] ?? null;
            $deviceId ?: $errors[] = 'Unknown or inactive device code "'.mb_substr($code, 0, 40).'".';
        }

        if (($o['columns']['datetime'] ?? null) !== null) {
            $text = (string) $cell('datetime');
            $format = $o['date_format'].' '.$o['time_format'];
        } else {
            $text = trim($cell('date').' '.$cell('time'));
            $format = $o['date_format'].' '.$o['time_format'];
        }
        $at = $this->parse($text, $format, $o['timezone']);
        $at ?: $errors[] = 'Date/time "'.mb_substr($text, 0, 40).'" does not match the chosen format.';

        $original = $cell('type');
        $eventId = $cell('event_id');

        return new RawPunch(
            identifier: $identifier, originalTimestamp: $text, occurredAt: $errors === [] ? $at : null, timezone: $o['timezone'],
            type: $original === null ? 'unknown' : ($words[mb_strtolower($original)] ?? 'unknown'), originalType: $original,
            deviceId: $deviceId, eventId: $eventId === null ? null : mb_substr($eventId, 0, 100), rowNumber: $line,
            error: $errors === [] ? null : implode(' ', $errors),
        );
    }

    private function parse(string $text, string $format, string $zone): ?CarbonImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!'.$format, $text, new DateTimeZone($zone));
        $problems = DateTimeImmutable::getLastErrors();
        if ($parsed === false || ($problems && ($problems['warning_count'] || $problems['error_count'])) || (int) $parsed->format('Y') < 2000 || (int) $parsed->format('Y') > 2100) {
            return null;
        }

        return CarbonImmutable::instance($parsed)->setTimezone(config('app.timezone'));
    }

    private function utf8(string $value): string
    {
        $value = str_replace("\xEF\xBB\xBF", '', $value);

        return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }

    /** @return Generator<int, list<?string>> */
    private function rows(string $path): Generator
    {
        $handle = @fopen($path, 'rb');
        if (! $handle) {
            throw ValidationException::withMessages(['file' => 'The uploaded file is no longer available. Choose it again.']);
        }
        try {
            $first = (string) fgets($handle);
            $delimiter = collect([',', ';', "\t"])->sortByDesc(fn ($d) => substr_count($first, $d))->first();
            rewind($handle);
            while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                if ($row !== [null]) {
                    $row[0] = str_replace("\xEF\xBB\xBF", '', (string) $row[0]);
                    yield $row;
                }
            }
        } finally {
            fclose($handle);
        }
    }
}
