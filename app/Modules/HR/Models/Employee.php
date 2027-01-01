<?php

namespace App\Modules\HR\Models;

use App\Models\User;
use App\Modules\HR\Enums\EmploymentCategory;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\Organisation\Models\BusinessDivision;
use App\Modules\Organisation\Models\Department;
use App\Modules\Organisation\Models\Designation;
use App\Modules\Organisation\Models\Location;
use App\Modules\Organisation\Models\OperationalSection;
use App\Modules\Organisation\Services\AccessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An employee. The row id is the immutable internal identity: codes, categories, links and history all
 * hang off it, so changing a code (e.g. on confirmation) never creates or replaces a person.
 * Lifecycle fields (code, category, status, confirmation, user link) are written only by dedicated Actions.
 */
class Employee extends Model
{
    use SoftDeletes;

    protected $table = 'hr_employees';

    protected $guarded = ['id'];

    /** Personal fields: kept out of serialisation; shown only with hr.personal.view. */
    protected $hidden = ['date_of_birth', 'nic_number', 'passport_number', 'nationality', 'marital_status', 'religion', 'blood_group', 'mobile', 'alternative_phone',
        'personal_email', 'current_address', 'permanent_address', 'photo_path'];

    protected function casts(): array
    {
        return [
            'employment_category' => EmploymentCategory::class,
            'status' => EmploymentStatus::class,
            'epf_registered' => 'boolean',
            'date_of_birth' => 'date', 'date_of_joining' => 'date', 'expected_confirmation_date' => 'date', 'confirmation_date' => 'date',
            'contract_start_date' => 'date', 'contract_end_date' => 'date', 'resignation_date' => 'date', 'last_working_date' => 'date',
        ];
    }

    /** registered | not_registered (explicitly recorded) | not_recorded (no EPF record exists: unknown, NOT "not registered") */
    public function epfState(): string
    {
        $epf = $this->epf;

        return $epf === null ? 'not_recorded' : $epf->status->value;
    }

    public static function epfLabel(string $state): string
    {
        return ['registered' => 'EPF Registered', 'not_registered' => 'Not Registered', 'not_recorded' => 'EPF not recorded'][$state] ?? $state;
    }

    public function isTemporary(): bool
    {
        return $this->employment_category === EmploymentCategory::Temporary;
    }

    public function isPermanent(): bool
    {
        return $this->employment_category === EmploymentCategory::Permanent;
    }

    public function initials(): string
    {
        $parts = array_values(array_filter([$this->first_name, $this->last_name]));

        return mb_strtoupper(implode('', array_map(fn ($p) => mb_substr($p, 0, 1), $parts))) ?: '?';
    }

    public function label(): string
    {
        return $this->display_name.' ('.$this->employee_code.')';
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(BusinessDivision::class, 'division_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(OperationalSection::class, 'section_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(EmployeeGrade::class, 'grade_id');
    }

    public function employmentType(): BelongsTo
    {
        return $this->belongsTo(EmploymentType::class, 'employment_type_id');
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reporting_manager_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function codes(): HasMany
    {
        return $this->hasMany(EmployeeCode::class)->orderBy('id');
    }

    public function emergencyContacts(): HasMany
    {
        return $this->hasMany(EmergencyContact::class);
    }

    public function deviceIds(): HasMany
    {
        return $this->hasMany(DeviceId::class);
    }

    public function background(): HasMany
    {
        return $this->hasMany(BackgroundEntry::class);
    }

    public function epf(): HasOne
    {
        return $this->hasOne(EmployeeEpf::class);
    }

    public function banking(): HasOne
    {
        return $this->hasOne(EmployeeBanking::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(EmployeeEvent::class);
    }

    public function compensation(): HasMany
    {
        return $this->hasMany(CompensationAssignment::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(EmployeeTransfer::class);
    }

    public function temporaryAssignments(): HasMany
    {
        return $this->hasMany(TemporaryAssignment::class);
    }

    public function shiftAssignments(): HasMany
    {
        return $this->hasMany(ShiftAssignment::class);
    }

    public function rosterEntries(): HasMany
    {
        return $this->hasMany(RosterEntry::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    /** Employees the user may see: division AND department restrictions are applied in the query (NULL never passes). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $scope = app(AccessScope::class);
        $table = $this->getTable();

        return $scope->restrictDepartments($scope->restrictDivisions($query, $user, "{$table}.division_id"), $user, "{$table}.department_id");
    }

    /** Name, number, current or any previous code. */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%'.addcslashes(trim($term), '%_\\').'%';
        $table = $this->getTable();

        return $query->where(function (Builder $q) use ($like, $table) {
            $q->where("{$table}.display_name", 'like', $like)->orWhere("{$table}.employee_code", 'like', $like)
                ->orWhere("{$table}.employee_number", 'like', $like)->orWhere("{$table}.preferred_name", 'like', $like)
                ->orWhereIn("{$table}.id", EmployeeCode::query()->select('employee_id')->where('code', 'like', $like));
        });
    }

    /** Organisational fields only; personal, pay and statutory values never enter the audit log. */
    public function auditValues(): array
    {
        return [
            'code' => $this->employee_code, 'name' => $this->display_name, 'category' => $this->employment_category,
            'status' => $this->status, 'division' => $this->division?->name, 'department' => $this->department?->name,
            'designation' => $this->designation?->name, 'date_of_joining' => $this->date_of_joining?->toDateString(),
        ];
    }
}
