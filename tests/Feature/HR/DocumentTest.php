<?php

namespace Tests\Feature\HR;

use App\Modules\Core\Exceptions\DomainException;
use App\Modules\HR\Actions\UploadEmployeeDocument;
use App\Modules\HR\Livewire\Employees\DocumentsPanel;
use App\Modules\HR\Models\DocumentType;
use App\Modules\HR\Models\EmployeeDocument;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class DocumentTest extends HrTestCase
{
    private function meta(array $over = []): array
    {
        return $over + ['document_type_id' => DocumentType::where('code', 'NIC')->value('id'), 'title' => 'NIC copy', 'issue_date' => '2020-01-01', 'expiry_date' => now()->addDays(10)->toDateString()];
    }

    public function test_a_document_is_stored_privately_with_its_metadata(): void
    {
        Storage::fake('local');
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $doc = app(UploadEmployeeDocument::class)->execute($admin, $e, UploadedFile::fake()->create('nic.pdf', 120, 'application/pdf'), $this->meta());

        Storage::disk('local')->assertExists($doc->file_path);
        $this->assertStringStartsWith("hr/employee-documents/{$e->id}/", $doc->file_path);
        $this->assertFalse(Storage::disk('public')->exists($doc->file_path), 'never on the public disk');
        $this->assertSame($admin->id, $doc->uploaded_by);
        $this->assertSame('nic.pdf', $doc->original_name);
        $this->assertSame('expiring', $doc->expiryState());
        $this->assertArrayNotHasKey('file_path', $doc->toArray());
    }

    public function test_file_types_and_sizes_are_validated(): void
    {
        Storage::fake('local');
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        foreach ([UploadedFile::fake()->create('run.php', 1, 'text/x-php'), UploadedFile::fake()->create('tool.exe', 1), UploadedFile::fake()->create('huge.pdf', 20000, 'application/pdf')] as $file) {
            try {
                app(UploadEmployeeDocument::class)->execute($admin, $e, $file, $this->meta());
                $this->fail('accepted '.$file->getClientOriginalName());
            } catch (ValidationException $ex) {
                $this->assertArrayHasKey('file', $ex->errors());
            }
        }
        $this->assertSame(0, EmployeeDocument::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_downloads_are_authorised_every_time(): void
    {
        Storage::fake('local');
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $doc = app(UploadEmployeeDocument::class)->execute($admin, $e, UploadedFile::fake()->create('nic.pdf', 10, 'application/pdf'), $this->meta());

        $this->actingAs($admin)->get(route('hr.documents.download', $doc))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertDatabaseHas('audit_logs', ['event' => 'hr.document.downloaded', 'entity_id' => $doc->id]);

        $this->actingAs($this->hrUser('hr.documents.view'))->get(route('hr.documents.download', $doc))->assertForbidden();
        $this->actingAs($this->restrictToDivisions($this->hrUser(), 'GARMENT'))->get(route('hr.documents.download', $doc))->assertForbidden();
        auth()->logout();
        $this->get(route('hr.documents.download', $doc))->assertRedirect();
    }

    public function test_there_is_no_public_url_for_stored_files(): void
    {
        Storage::fake('local');
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $doc = app(UploadEmployeeDocument::class)->execute($admin, $e, UploadedFile::fake()->create('nic.pdf', 10, 'application/pdf'), $this->meta());
        $this->assertSame('local', UploadEmployeeDocument::DISK);
        $this->assertNotContains('local', array_keys(array_filter(config('filesystems.disks'), fn ($d) => ($d['visibility'] ?? null) === 'public')));
        $this->assertContains($this->get('/storage/'.$doc->file_path)->status(), [403, 404], 'an unsigned storage URL must never serve the file');
    }

    public function test_uploading_needs_the_permission_and_scope(): void
    {
        Storage::fake('local');
        $e = $this->makeEmployee();
        foreach ([$this->hrUser('hr.documents.upload'), $this->restrictToDivisions($this->hrUser(), 'GARMENT')] as $user) {
            try {
                app(UploadEmployeeDocument::class)->execute($user, $e, UploadedFile::fake()->create('a.pdf', 1, 'application/pdf'), $this->meta());
                $this->fail('allowed');
            } catch (AuthorizationException) {
            }
        }
        $this->assertSame(0, EmployeeDocument::count());
    }

    public function test_replacing_keeps_the_old_file_in_the_history(): void
    {
        Storage::fake('local');
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $old = app(UploadEmployeeDocument::class)->execute($admin, $e, UploadedFile::fake()->create('v1.pdf', 5, 'application/pdf'), $this->meta());
        $new = app(UploadEmployeeDocument::class)->execute($admin, $e, UploadedFile::fake()->create('v2.pdf', 5, 'application/pdf'), $this->meta(['title' => 'NIC copy (renewed)']), $old);

        $this->assertFalse($old->fresh()->is_current);
        $this->assertTrue($new->is_current);
        $this->assertSame($old->id, $new->replaces_id);
        Storage::disk('local')->assertExists($old->file_path);
        Storage::disk('local')->assertExists($new->file_path);
        $this->expectException(DomainException::class);
        app(UploadEmployeeDocument::class)->execute($admin, $e, UploadedFile::fake()->create('v3.pdf', 5, 'application/pdf'), $this->meta(), $old->fresh()); // already replaced
    }

    public function test_the_documents_panel_uploads_through_the_action(): void
    {
        Storage::fake('local');
        $admin = $this->hrUser();
        $e = $this->makeEmployee($admin);
        $this->actingAs($admin);
        Livewire::test(DocumentsPanel::class, ['employeeId' => $e->id])
            ->call('openForm')->set('form.document_type_id', (string) DocumentType::where('code', 'OTHER')->value('id'))->set('form.title', 'Letter')
            ->set('file', UploadedFile::fake()->create('letter.pdf', 20, 'application/pdf'))->call('upload')->assertHasNoErrors()->assertSee('Letter');
        $this->assertSame(1, EmployeeDocument::count());
    }
}
