<?php

namespace Tests\Feature\HR;

use App\Modules\HR\Actions\ImportEmployees;
use App\Modules\HR\Livewire\Employees\Import;
use App\Modules\HR\Models\Employee;
use App\Support\SpreadsheetReader;
use App\Support\SpreadsheetWriter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use ZipArchive;

class ImportEmployeesTest extends HrTestCase
{
    private const HEAD = ['First Name', 'category', 'date_of_joining', 'division', 'department', 'employment_type', 'religion', 'nic_number'];

    private function row(string $name, string $nic, string $division = 'KNIT'): array
    {
        return [$name, 'Permanent', '45000', $division, 'KNITTING', 'FULL_TIME', 'Buddhism', $nic];
    }

    public function test_all_rows_are_saved_or_none(): void
    {
        $admin = $this->hrUser();
        $import = app(ImportEmployees::class);

        $bad = $import->execute($admin, [1 => self::HEAD, 2 => $this->row('A', '111V'), 3 => $this->row('B', '222V', 'NOWHERE')]);
        $this->assertStringContainsString('Row 3', $bad['errors'][0]);
        $this->assertSame(0, Employee::count());

        $good = [1 => self::HEAD, 2 => $this->row('A', '111V'), 3 => $this->row('B', '222V')];
        $this->assertSame([], $import->execute($admin, $good, checkOnly: true)['errors']);
        $this->assertSame(0, Employee::count());

        $this->assertSame(2, $import->execute($admin, $good)['saved']);
        $employee = Employee::where('first_name', 'A')->firstOrFail();
        $this->assertSame('buddhism', $employee->religion);
        $this->assertSame('2023-03-15', $employee->date_of_joining->toDateString());
    }

    public function test_the_import_needs_permission_and_the_page_renders(): void
    {
        $this->actingAs($this->hrUser())->get(route('hr.employees.import'))->assertOk()->assertSee('Excel template')->assertSee('CSV template');
        Livewire::test(Import::class)->call('template', 'csv')->assertFileDownloaded('employee-import-template.csv');
        Livewire::test(Import::class)->call('template', 'xlsx')->assertFileDownloaded('employee-import-template.xlsx');

        $this->expectException(AuthorizationException::class);
        app(ImportEmployees::class)->execute($this->hrUser('hr.employees.enter-existing'), [1 => self::HEAD, 2 => $this->row('A', '111V')]);
    }

    public function test_uploading_checks_first_and_then_imports(): void
    {
        $this->actingAs($this->hrUser());
        $csv = implode(',', self::HEAD)."\n".implode(',', $this->row('A', '111V'))."\n";

        $page = Livewire::test(Import::class)->set('file', UploadedFile::fake()->createWithContent('staff.csv', $csv))->assertSee('ready to import');
        $this->assertSame(0, Employee::count());
        $page->call('import')->assertSee('Imported 1 employee');
        $this->assertSame(1, Employee::count());
    }

    public function test_the_excel_template_reads_back_as_the_headings(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $headings = array_keys(ImportEmployees::COLUMNS);
        file_put_contents($path, SpreadsheetWriter::xlsxTemplate($headings));

        $this->assertSame([1 => $headings], SpreadsheetReader::rows($path, 'xlsx'));
        unlink($path);
    }

    public function test_an_xlsx_sheet_is_read_with_gaps_and_shared_strings(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/sharedStrings.xml', '<sst><si><t>first_name</t></si><si><r><t>Ni</t></r><r><t>mal</t></r></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c></row><row r="3"><c r="A3" t="s"><v>1</v></c><c r="C3"><v>45000</v></c></row></sheetData></worksheet>');
        $zip->close();

        $this->assertSame([1 => ['first_name'], 3 => ['Nimal', '', '45000']], SpreadsheetReader::rows($path, 'xlsx'));
        unlink($path);
    }
}
