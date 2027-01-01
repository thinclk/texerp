<?php

namespace App\Modules\HR\Livewire\Employees;

use App\Modules\HR\Actions\ImportEmployees;
use App\Modules\HR\Services\EmployeeAccess;
use App\Support\SpreadsheetReader;
use App\Support\SpreadsheetWriter;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Employee upload: choose file -> check (saves nothing) -> import. */
class Import extends Component
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $file = null;

    /** @var array{total: int, errors: list<string>, saved: int}|null */
    #[Locked]
    public ?array $result = null;

    private function access(): void
    {
        app(EmployeeAccess::class)->ensure(auth()->user(), 'hr.employees.enter-existing');
    }

    public function mount(): void
    {
        $this->access();
    }

    public function updatedFile(ImportEmployees $action): void
    {
        $this->access();
        $this->result = null;
        $this->resetErrorBag();
        $this->validate(['file' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv']]);
        $this->result = $this->process($action, true);
    }

    public function import(ImportEmployees $action): void
    {
        if (! $this->file || ! $this->result || $this->result['errors']) {
            return;
        }
        $this->result = $this->process($action, false);
        if ($this->result['saved']) {
            $this->file->delete();
            $this->reset('file');
        }
    }

    private function process(ImportEmployees $action, bool $checkOnly): array
    {
        return $action->execute(auth()->user(), SpreadsheetReader::rows($this->file->getRealPath(), $this->file->getClientOriginalExtension()), $checkOnly);
    }

    public function template(string $format = 'xlsx'): StreamedResponse
    {
        $this->access();
        $headings = array_keys(ImportEmployees::COLUMNS);
        [$format, $type, $contents] = $format === 'csv'
            ? ['csv', 'text/csv', implode(',', $headings)."\r\n"]
            : ['xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', SpreadsheetWriter::xlsxTemplate($headings)];

        return response()->streamDownload(fn () => print ($contents), "employee-import-template.{$format}", ['Content-Type' => $type]);
    }

    public function render(): View
    {
        $this->access();

        return view('modules.hr.employees.import', ['columns' => ImportEmployees::COLUMNS])->title('Import employees');
    }
}
