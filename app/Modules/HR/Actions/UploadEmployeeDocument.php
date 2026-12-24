<?php

namespace App\Modules\HR\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\DomainException;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Models\DocumentType;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeDocument;
use App\Modules\HR\Services\EmployeeAccess;
use App\Modules\HR\Support\EmployeeRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stores an employee document on the PRIVATE disk (never a public URL) and records its metadata. Replacing keeps
 * the old file and marks it superseded, so the replacement history stays complete.
 */
class UploadEmployeeDocument
{
    public const DISK = 'local';

    public function __construct(private readonly AuditLogger $audit, private readonly EmployeeAccess $access) {}

    public function execute(User $actor, Employee $employee, UploadedFile $file, array $input, ?EmployeeDocument $replaces = null): EmployeeDocument
    {
        $this->access->ensure($actor, 'hr.documents.upload', $employee);
        $extensions = (array) config('tex.hr.document_extensions');
        $v = Validator::make(['file' => $file] + EmployeeRules::normalise($input), [
            'file' => ['required', 'file', 'max:'.(int) config('tex.hr.document_max_kb'), 'extensions:'.implode(',', $extensions), 'mimes:'.implode(',', $extensions)],
            'document_type_id' => ['required', 'integer'], 'title' => ['required', 'string', 'max:200'],
            'issue_date' => ['nullable', 'date'], 'expiry_date' => ['nullable', 'date', 'after_or_equal:issue_date'], 'notes' => ['nullable', 'string', 'max:2000'],
        ])->validate();
        $type = DocumentType::query()->find($v['document_type_id']);
        if (! $type || ! $type->is_active) {
            throw ValidationException::withMessages(['document_type_id' => 'Select an active document type.']);
        }
        if ($replaces && ($replaces->employee_id !== $employee->id || ! $replaces->is_current)) {
            throw new DomainException('That document cannot be replaced (it belongs to another employee or was already replaced).');
        }

        $extension = Str::lower($file->getClientOriginalExtension());
        $path = $file->storeAs("hr/employee-documents/{$employee->id}", Str::uuid().'.'.$extension, self::DISK);
        if ($path === false) {
            throw new DomainException('The file could not be stored.');
        }

        try {
            return DB::transaction(function () use ($actor, $employee, $file, $v, $path, $replaces) {
                if ($replaces) {
                    EmployeeDocument::query()->whereKey($replaces->id)->update(['is_current' => false]);
                }
                $document = EmployeeDocument::query()->create([
                    'employee_id' => $employee->id, 'document_type_id' => $v['document_type_id'], 'title' => $v['title'],
                    'file_path' => $path, 'original_name' => Str::limit(basename($file->getClientOriginalName()), 250, ''),
                    'mime_type' => (string) $file->getMimeType(), 'size_bytes' => $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()),
                    'issue_date' => $v['issue_date'] ?? null, 'expiry_date' => $v['expiry_date'] ?? null, 'notes' => $v['notes'] ?? null,
                    'is_current' => true, 'replaces_id' => $replaces?->id, 'uploaded_by' => $actor->id,
                ]);
                $this->audit->record($replaces ? 'hr.document.replaced' : 'hr.document.uploaded', $document, null,
                    ['title' => $document->title, 'type' => $document->type?->name, 'expiry_date' => $document->expiry_date?->toDateString()], $actor, $employee->label());

                return $document;
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete($path); // do not leave an orphan file behind
            throw $e;
        }
    }
}
