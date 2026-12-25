<?php

namespace App\Modules\Attendance\Livewire;

use App\Modules\Attendance\Actions\ImportCheckins;
use App\Modules\Attendance\Livewire\Concerns\AttendancePage;
use App\Modules\Attendance\Models\Device;
use App\Modules\Attendance\Models\Import;
use App\Modules\Attendance\Services\AttendanceAccess;
use App\Modules\Attendance\Services\CsvImportService;
use App\Modules\Core\Navigation\Breadcrumbs;
use App\Modules\HR\Models\Employee;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/** CSV check-in upload: choose file -> map columns -> preview -> confirm -> summary. */
class ImportPage extends Component
{
    use AttendancePage, WithFileUploads, WithPagination;

    public ?TemporaryUploadedFile $file = null;

    /** @var list<string> */
    #[Locked]
    public array $headers = [];

    /** @var array<string, mixed> */
    public array $options = [];

    #[Locked]
    public ?array $preview = null;

    #[Locked]
    public ?int $done = null;

    public function mount(): void
    {
        $this->access();
        $this->resetOptions();
    }

    private function access(): void
    {
        app(AttendanceAccess::class)->ensureImport(auth()->user());
    }

    private function resetOptions(): void
    {
        $this->options = [
            'columns' => array_fill_keys(array_keys(CsvImportService::FIELDS), ''),
            'date_format' => 'Y-m-d', 'time_format' => 'H:i:s', 'timezone' => config('app.timezone'), 'device_id' => '',
            'words' => CsvImportService::DEFAULT_WORDS,
        ];
    }

    public function updatedFile(CsvImportService $csv): void
    {
        $this->access();
        $this->reset('headers', 'preview', 'done');
        $this->resetErrorBag();
        try {
            $this->validate(['file' => ['required', 'file', 'max:10240', 'extensions:csv,txt']]);
            $this->headers = $csv->headers($this->file->getRealPath());
        } catch (ValidationException $e) {
            $this->reset('file');
            throw $e;
        }
        $this->guessColumns();
    }

    /** A convenience only: the user confirms every mapping before importing. */
    private function guessColumns(): void
    {
        $guesses = [
            'identifier' => ['employee device id', 'device user id', 'user id', 'enroll no', 'employee id', 'ac-no', 'ac-no.'],
            'datetime' => ['date and time', 'datetime', 'date/time', 'time stamp', 'timestamp'],
            'date' => ['date'], 'time' => ['time'], 'type' => ['punch type', 'log type', 'status', 'state'],
            'device' => ['device code', 'device id', 'device'], 'event_id' => ['event id', 'record id'],
        ];
        $names = array_map(fn ($h) => mb_strtolower(trim($h)), $this->headers);
        foreach ($guesses as $field => $candidates) {
            $this->options['columns'][$field] = '';
            foreach ($candidates as $candidate) {
                if (($i = array_search($candidate, $names, true)) !== false) {
                    $this->options['columns'][$field] = (string) $i;
                    break;
                }
            }
        }
    }

    public function updatedOptions(mixed $value, string $key): void
    {
        $this->preview = null;
        if ($key === 'device_id' && $value !== '' && ($zone = Device::query()->whereKey($value)->value('timezone'))) {
            $this->options['timezone'] = $zone;
        }
    }

    public function runPreview(ImportCheckins $action): void
    {
        if (! $this->file) {
            return;
        }
        [$ok, $preview] = $this->run(fn () => $action->preview(auth()->user(), $this->file->getRealPath(), $this->options), 'options');
        $this->preview = $ok ? $preview : null;
    }

    public function import(ImportCheckins $action): void
    {
        if (! $this->file || ! $this->preview) {
            return;
        }
        [$ok, $import] = $this->run(fn () => $action->execute(auth()->user(), $this->file->getRealPath(), $this->options, $this->file->getClientOriginalName()), 'options');
        if ($ok) {
            $this->file->delete();
            $this->reset('file', 'headers', 'preview');
            $this->done = $import->id;
            $this->toast('success', "Imported {$import->imported_rows} check-in(s).");
        }
    }

    public function startOver(): void
    {
        $this->reset('file', 'headers', 'preview', 'done');
        $this->resetOptions();
        $this->resetErrorBag();
    }

    public function render(): View
    {
        $this->access();
        $ids = array_filter(array_column($this->preview['sample'] ?? [], 'employee_id'));

        return view('modules.attendance.import', [
            'fields' => CsvImportService::FIELDS,
            'dateFormats' => CsvImportService::DATE_FORMATS,
            'timeFormats' => CsvImportService::TIME_FORMATS,
            'devices' => Device::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'names' => $ids ? Employee::query()->visibleTo(auth()->user())->whereIn('id', $ids)->pluck('display_name', 'id')->all() : [],
            'result' => $this->done ? Import::query()->find($this->done) : null,
            'history' => Import::query()->with(['device:id,name', 'creator:id,name'])->latest('id')->paginate(10),
            'breadcrumbs' => Breadcrumbs::for('hr-time', ['Employee Check-ins' => auth()->user()->can('attendance.checkins.view') ? route('attendance.checkins.index') : null, 'Import CSV' => null]),
        ])->title('Import check-ins');
    }
}
