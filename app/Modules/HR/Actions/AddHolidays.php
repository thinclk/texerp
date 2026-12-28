<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\HR\Models\Holiday;
use App\Modules\HR\Models\HolidayList;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds several holidays the owner has approved, typed or pasted as "YYYY-MM-DD, type, description" lines
 * (type: public, company, weekly_off, working_day). All lines are accepted or none.
 */
class AddHolidays
{
    public function __construct(private readonly SaveHoliday $save) {}

    public function execute(User $actor, HolidayList $list, string $text): int
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $text) ?: []), fn ($l) => $l !== ''));
        if ($lines === [] || count($lines) > 400) {
            throw ValidationException::withMessages(['bulk' => 'Enter between 1 and 400 lines.']);
        }

        return DB::transaction(function () use ($actor, $list, $lines) {
            $errors = [];
            foreach ($lines as $i => $line) {
                [$date, $type, $description] = array_pad(array_map('trim', explode(',', $line, 3)), 3, null);
                $type = strtolower(str_replace(' ', '_', (string) $type));
                try {
                    $this->save->execute($actor, $list, ['date' => $date, 'type' => $type, 'description' => $description]);
                } catch (ValidationException $e) {
                    $errors[] = 'Line '.($i + 1).': '.collect($e->errors())->flatten()->first();
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages(['bulk' => $errors]); // rolls the transaction back
            }

            return count($lines);
        });
    }

    public static function types(): string
    {
        return implode(', ', array_keys(Holiday::TYPES));
    }
}
