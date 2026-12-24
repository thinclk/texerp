<?php

namespace App\Modules\HR\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\HR\Actions\UploadEmployeeDocument;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeeAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeePhotoController extends Controller
{
    public function __invoke(Request $request, EmployeeAccess $access, Employee $employee): StreamedResponse
    {
        abort_unless($access->can($request->user(), 'hr.employees.view', $employee) && $access->can($request->user(), 'hr.personal.view'), 403);
        $disk = Storage::disk(UploadEmployeeDocument::DISK);
        abort_unless($employee->photo_path && $disk->exists($employee->photo_path), 404);

        return $disk->response($employee->photo_path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=300']);
    }
}
