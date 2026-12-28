<?php

namespace App\Modules\HR\Masters;

use App\Modules\HR\Actions\SaveDocumentType;
use App\Modules\HR\Models\DocumentType;

class DocumentTypeMaster extends HrMaster
{
    public static function key(): string
    {
        return 'document-types';
    }

    public static function model(): string
    {
        return DocumentType::class;
    }

    public static function title(): string
    {
        return 'Document Types';
    }

    public static function noun(): string
    {
        return 'document type';
    }

    public static function saveAction(): string
    {
        return SaveDocumentType::class;
    }
}
