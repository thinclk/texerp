<?php

namespace App\Modules\HR\Livewire\Employees;

use App\Modules\HR\Actions\UploadEmployeeDocument;
use App\Modules\HR\Livewire\Concerns\HandlesActions;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Support\PickLists;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class DocumentsPanel extends Component
{
    use HandlesActions, WithFileUploads;

    #[Locked]
    public int $employeeId;

    #[Locked]
    public ?int $replacesId = null;

    public bool $showForm = false;

    public bool $history = false;

    /** @var array<string, mixed> */
    public array $form = [];

    public $file = null;

    public function mount(int $employeeId): void
    {
        $this->employeeId = $employeeId;
        $this->employee();
    }

    private function employee(): Employee
    {
        $employee = Employee::query()->findOrFail($this->employeeId);
        app(EmployeeAccess::class)->ensure(auth()->user(), 'hr.documents.view', $employee);

        return $employee;
    }

    public function openForm(?int $replaces = null): void
    {
        $employee = $this->employee();
        abort_unless(auth()->user()->can('hr.documents.upload'), 403);
        $old = $replaces ? $employee->documents()->where('is_current', true)->findOrFail($replaces) : null;
        $this->replacesId = $old?->id;
        $this->form = ['document_type_id' => (string) ($old?->document_type_id ?? ''), 'title' => $old?->title ?? '', 'issue_date' => '', 'expiry_date' => '', 'notes' => ''];
        $this->reset('file');
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->reset('showForm', 'form', 'file', 'replacesId');
    }

    public function upload(UploadEmployeeDocument $action): void
    {
        $employee = $this->employee();
        if (! $this->file) {
            $this->addError('file', 'Choose a file to upload.');

            return;
        }
        $replaces = $this->replacesId ? $employee->documents()->findOrFail($this->replacesId) : null;
        [$ok] = $this->run(fn () => $action->execute(auth()->user(), $employee, $this->file, $this->form, $replaces), '', $replaces ? 'Document replaced.' : 'Document uploaded.');
        $ok && $this->closeForm();
    }

    public function render(): View
    {
        $employee = $this->employee();

        return view('modules.hr.employees.documents', [
            'documents' => $employee->documents()->with(['type:id,name', 'uploader:id,name'])->when(! $this->history, fn ($q) => $q->where('is_current', true))->orderByDesc('id')->get(),
            'canUpload' => auth()->user()->can('hr.documents.upload'),
            'types' => PickLists::documentTypes(),
            'maxMb' => round((int) config('tex.hr.document_max_kb') / 1024),
            'extensions' => implode(', ', (array) config('tex.hr.document_extensions')),
        ]);
    }
}
