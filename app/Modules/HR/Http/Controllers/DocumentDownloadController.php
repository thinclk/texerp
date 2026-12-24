<?php

namespace App\Modules\HR\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\HR\Actions\UploadEmployeeDocument;
use App\Modules\HR\Models\EmployeeDocument;
use App\Modules\HR\Services\EmployeeAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Every document view / download is authorised per request (permission + employee scope) and audited. Never a public URL. */
class DocumentDownloadController extends Controller
{
    public function __invoke(Request $request, EmployeeAccess $access, AuditLogger $audit, EmployeeDocument $document): StreamedResponse
    {
        $employee = $document->employee()->firstOrFail();
        abort_unless($access->can($request->user(), 'hr.documents.view', $employee), 403);
        $disk = Storage::disk(UploadEmployeeDocument::DISK);
        abort_unless($disk->exists($document->file_path), 404);

        $audit->record('hr.document.downloaded', $document, null, ['title' => $document->title], $request->user(), $employee->label());

        return $disk->download($document->file_path, $document->original_name, [
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
