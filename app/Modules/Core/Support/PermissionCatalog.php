<?php

namespace App\Modules\Core\Support;

/**
 * The single source of truth for permissions that exist because a feature
 * exists. Permission names follow `module.resource.ability`.
 *
 * Each module adds its own definitions here (or through register()) when it
 * ships a feature. Defining a permission never grants it to anyone: roles are
 * configured by administrators (RoleSeeder only gives minimal defaults).
 */
final class PermissionCatalog
{
    /** Standard abilities of an Organisation master. */
    private const MASTER = ['view' => 'View', 'create' => 'Create', 'update' => 'Edit', 'deactivate' => 'Activate / deactivate'];

    /**
     * module => [label, resources => [resource => [label, abilities => [ability => label]]]]
     *
     * @var array<string, array{label: string, resources: array<string, array{label: string, abilities: array<string, string>}>}>
     */
    private static array $definitions = [
        'core' => [
            'label' => 'Core',
            'resources' => [
                'users' => ['label' => 'Users', 'abilities' => [
                    'view' => 'View',
                    'create' => 'Create',
                    'update' => 'Edit',
                    'activate' => 'Activate',
                    'deactivate' => 'Deactivate',
                    'suspend' => 'Suspend',
                    'reset-password' => 'Reset password',
                    'assign-roles' => 'Assign roles',
                ]],
                'roles' => ['label' => 'Roles', 'abilities' => [
                    'view' => 'View',
                    'create' => 'Create',
                    'update' => 'Edit',
                    'delete' => 'Delete',
                ]],
                'permissions' => ['label' => 'Role permissions', 'abilities' => [
                    'assign' => 'Assign',
                ]],
                'audit' => ['label' => 'Activity log', 'abilities' => [
                    'view' => 'View',
                ]],
                'settings' => ['label' => 'System settings', 'abilities' => [
                    'view' => 'View',
                    'update' => 'Edit',
                ]],
            ],
        ],
        'org' => [
            'label' => 'Organisation',
            'resources' => [
                'company' => ['label' => 'Company', 'abilities' => ['view' => 'View', 'update' => 'Edit']],
                'locations' => ['label' => 'Factory locations', 'abilities' => self::MASTER],
                'divisions' => ['label' => 'Business divisions', 'abilities' => self::MASTER],
                'sections' => ['label' => 'Operational sections', 'abilities' => self::MASTER],
                'departments' => ['label' => 'Departments', 'abilities' => self::MASTER],
                'designations' => ['label' => 'Designations', 'abilities' => self::MASTER],
                'cost-centres' => ['label' => 'Cost centres', 'abilities' => self::MASTER],
                'financial-years' => ['label' => 'Financial years', 'abilities' => ['view' => 'View', 'create' => 'Create', 'update' => 'Edit', 'close' => 'Close / reopen / set current']],
                'access-scopes' => ['label' => 'User access scopes', 'abilities' => ['manage' => 'Manage']],
            ],
        ],
        'hr' => [
            'label' => 'Human Resources',
            'resources' => [
                'dashboard' => ['label' => 'HR workspace', 'abilities' => ['view' => 'Open']],
                'employees' => ['label' => 'Employees', 'abilities' => [
                    'view' => 'View', 'create' => 'Create', 'update' => 'Edit', 'manage-status' => 'Change employment status',
                    'enter-existing' => 'Enter existing employees', 'assign-code' => 'Assign employee codes manually',
                    'link-user' => 'Link / unlink user account', 'deactivate-user' => 'Deactivate linked user account',
                ]],
                'personal' => ['label' => 'Employee personal information', 'abilities' => ['view' => 'View', 'update' => 'Edit']],
                'confirmations' => ['label' => 'Employment confirmations', 'abilities' => ['view' => 'View', 'confirm' => 'Confirm employment', 'extend' => 'Extend temporary period']],
                'epf' => ['label' => 'EPF registration', 'abilities' => ['view' => 'View', 'manage' => 'Manage']],
                'compensation' => ['label' => 'Compensation', 'abilities' => ['view' => 'View', 'update' => 'Edit / revise']],
                'banking' => ['label' => 'Banking and statutory', 'abilities' => ['view' => 'View', 'update' => 'Edit']],
                'documents' => ['label' => 'Employee documents', 'abilities' => ['view' => 'View / download', 'upload' => 'Upload / replace']],
                'transfers' => ['label' => 'Employee transfers', 'abilities' => ['view' => 'View', 'create' => 'Create', 'cancel' => 'Cancel pending']],
                'assignments' => ['label' => 'Temporary assignments', 'abilities' => ['view' => 'View', 'create' => 'Create', 'cancel' => 'Cancel']],
                'history' => ['label' => 'Employee history', 'abilities' => ['view' => 'View', 'update' => 'Edit background records']],
                'reports' => ['label' => 'HR reports', 'abilities' => ['export' => 'Export CSV']],
                'masters' => ['label' => 'HR master configuration', 'abilities' => self::MASTER],
                'settings' => ['label' => 'HR settings', 'abilities' => ['view' => 'View', 'update' => 'Edit']],
                'numbering' => ['label' => 'Numbering series', 'abilities' => ['view' => 'View', 'update' => 'Edit']],
                'shift-types' => ['label' => 'Shift types', 'abilities' => self::MASTER],
                'working-time-rules' => ['label' => 'Working time rules', 'abilities' => self::MASTER],
                'working-calendars' => ['label' => 'Working calendars', 'abilities' => self::MASTER + ['assign' => 'Assign to divisions, departments and employees']],
                'holiday-lists' => ['label' => 'Holiday lists', 'abilities' => self::MASTER],
                'shift-assignments' => ['label' => 'Shift assignments', 'abilities' => ['view' => 'View', 'create' => 'Create', 'update' => 'End / cancel', 'bulk' => 'Assign in bulk']],
                'roster' => ['label' => 'Shift roster', 'abilities' => ['view' => 'View', 'schedule' => 'Schedule employees', 'override' => 'Override a single day', 'holiday-work' => 'Schedule holiday work', 'cancel' => 'Cancel or revise entries']],
            ],
        ],
        'attendance' => [
            'label' => 'Attendance',
            'resources' => [
                'dashboard' => ['label' => 'Attendance dashboard', 'abilities' => ['view' => 'View']],
                'records' => ['label' => 'Daily attendance', 'abilities' => ['view' => 'View', 'process' => 'Process / reprocess', 'history' => 'View revisions and audit history']],
                'checkins' => ['label' => 'Raw check-ins', 'abilities' => ['view' => 'View', 'import' => 'Import CSV', 'manual' => 'Add manual check-ins', 'exclude' => 'Exclude / restore', 'unmatched' => 'Manage unmatched and invalid']],
                'devices' => ['label' => 'Attendance devices', 'abilities' => self::MASTER + ['map' => 'Map employee identifiers']],
                'exceptions' => ['label' => 'Attendance exceptions', 'abilities' => ['view' => 'View', 'review' => 'Review / resolve']],
                'corrections' => ['label' => 'Attendance corrections', 'abilities' => ['view' => 'View', 'create' => 'Create', 'submit' => 'Submit', 'approve' => 'Approve / reject']],
                'verification' => ['label' => 'Attendance verification', 'abilities' => ['verify' => 'Verify', 'unlock' => 'Reopen verified', 'override' => 'Verify despite critical exceptions']],
                'reports' => ['label' => 'Attendance reports', 'abilities' => ['view' => 'View', 'export' => 'Export CSV']],
                'settings' => ['label' => 'Attendance settings', 'abilities' => ['view' => 'View', 'update' => 'Edit']],
            ],
        ],
        'leave' => [
            'label' => 'Leave',
            'resources' => [
                'requests' => ['label' => 'Leave requests', 'abilities' => ['view' => 'View', 'create' => 'Create for employees', 'submit' => 'Submit / withdraw', 'approve' => 'Approve / reject', 'cancel' => 'Cancel approved leave']],
                'self' => ['label' => 'Own leave', 'abilities' => ['use' => 'Request and follow own leave']],
                'balances' => ['label' => 'Leave balances', 'abilities' => ['view' => 'View', 'manage' => 'Allocate, adjust and close years']],
                'types' => ['label' => 'Leave types', 'abilities' => self::MASTER],
                'settings' => ['label' => 'Leave settings', 'abilities' => ['view' => 'View', 'update' => 'Edit']],
                'reports' => ['label' => 'Leave reports', 'abilities' => ['export' => 'Export CSV']],
            ],
        ],
        'overtime' => [
            'label' => 'Overtime',
            'resources' => [
                'claims' => ['label' => 'Overtime claims', 'abilities' => ['view' => 'View', 'detect' => 'Detect from attendance', 'review' => 'Review / adjust', 'submit' => 'Submit', 'approve' => 'Approve / reject', 'cancel' => 'Cancel']],
                'rules' => ['label' => 'Overtime rules', 'abilities' => self::MASTER],
                'reports' => ['label' => 'Overtime reports', 'abilities' => ['export' => 'Export CSV']],
            ],
        ],
        'payroll' => [
            'label' => 'Payroll',
            'resources' => [
                'runs' => ['label' => 'Payroll processing', 'abilities' => ['view' => 'View', 'generate' => 'Generate drafts', 'adjust' => 'Adjust cost allocation', 'finalise' => 'Finalise', 'reverse' => 'Reverse', 'pay' => 'Record payment']],
                'slips' => ['label' => 'Salary slips', 'abilities' => ['view' => 'View']],
                'structures' => ['label' => 'Salary structures', 'abilities' => ['view' => 'View', 'update' => 'Edit / assign']],
                'inputs' => ['label' => 'Manual payroll items', 'abilities' => ['view' => 'View', 'manage' => 'Enter', 'approve' => 'Approve']],
                'loans' => ['label' => 'Advances and loans', 'abilities' => ['view' => 'View', 'manage' => 'Issue and adjust']],
                'settings' => ['label' => 'Payroll configuration', 'abilities' => ['view' => 'View', 'update' => 'Edit']],
                'reports' => ['label' => 'Payroll reports', 'abilities' => ['export' => 'Export CSV']],
            ],
        ],
    ];

    /** @return array<string, array<string, mixed>> */
    public static function definitions(): array
    {
        return self::$definitions;
    }

    /** @return list<string> every permission name, e.g. core.users.view */
    public static function names(): array
    {
        $names = [];
        foreach (self::$definitions as $module => $m) {
            foreach ($m['resources'] as $resource => $r) {
                foreach (array_keys($r['abilities']) as $ability) {
                    $names[] = "$module.$resource.$ability";
                }
            }
        }

        return $names;
    }

    public static function exists(string $name): bool
    {
        return in_array($name, self::names(), true);
    }

    /** @return list<string> permissions of one module */
    public static function forModule(string $module): array
    {
        return array_values(array_filter(self::names(), fn ($n) => str_starts_with($n, $module.'.')));
    }

    /** Human label for a permission name ("Users · Reset password"). */
    public static function label(string $name): string
    {
        [$module, $resource, $ability] = array_pad(explode('.', $name, 3), 3, '');
        $r = self::$definitions[$module]['resources'][$resource] ?? null;

        return $r ? $r['label'].' · '.($r['abilities'][$ability] ?? $ability) : $name;
    }

    /**
     * Ordered union of action columns across all resources of a module,
     * used as the columns of the permission matrix.
     *
     * @return array<string, string> ability => label
     */
    public static function abilityColumns(string $module): array
    {
        $columns = [];
        foreach (self::$definitions[$module]['resources'] ?? [] as $r) {
            foreach ($r['abilities'] as $ability => $label) {
                $columns[$ability] ??= $label;
            }
        }

        return $columns;
    }
}
