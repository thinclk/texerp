<?php

namespace App\Modules\HR\Actions;

use App\Modules\HR\Models\DocumentType;

class SaveDocumentType extends SaveHrMaster
{
    protected function model(): string
    {
        return DocumentType::class;
    }

    protected function table(): string
    {
        return 'hr_document_types';
    }
}
