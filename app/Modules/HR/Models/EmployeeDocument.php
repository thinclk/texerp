<?php

namespace App\Modules\HR\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeDocument extends Model
{
    protected $table = 'hr_employee_documents';

    protected $fillable = ['employee_id', 'document_type_id', 'title', 'file_path', 'original_name', 'mime_type', 'size_bytes', 'sha256', 'issue_date', 'expiry_date', 'notes', 'is_current', 'replaces_id', 'uploaded_by'];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['issue_date' => 'date', 'expiry_date' => 'date', 'is_current' => 'boolean'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** expired | expiring | valid | null (no expiry) */
    public function expiryState(int $soonDays = 30): ?string
    {
        if ($this->expiry_date === null) {
            return null;
        }

        return match (true) {
            $this->expiry_date->lt(today()) => 'expired',
            $this->expiry_date->lte(today()->addDays($soonDays)) => 'expiring',
            default => 'valid',
        };
    }
}
