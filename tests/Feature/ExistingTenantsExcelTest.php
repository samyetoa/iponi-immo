<?php

namespace Tests\Feature;

use App\Enums\ShopStatus;
use App\Models\Role;
use App\Models\Shop;
use App\Models\User;
use App\Models\Zone;
use App\Services\ExistingTenantSpreadsheet;
use Database\Seeders\DemoUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class ExistingTenantsExcelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoUsersSeeder::class);
        $this->admin = User::where('email', 'admin@boutikflow.cm')->firstOrFail();
        $zone = Zone::firstOrCreate(['slug' => 'z'], ['name' => 'Marché Central', 'town' => 'Douala', 'lat' => 4, 'lng' => 9]);
        Shop::create(['zone_id' => $zone->id, 'code' => 'B-007', 'area_sqm' => 20, 'monthly_rent' => 35000, 'status' => ShopStatus::Available, 'amenities' => []]);
    }

    private function upload(string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($path, $bytes);

        return new UploadedFile($path, 'tenants.xlsx', null, null, true);
    }

    public function test_the_template_is_an_excel_file_with_each_free_shop_and_its_zone(): void
    {
        $res = $this->actingAs($this->admin)->get('/configuration/existing-tenants/template')->assertOk();
        $this->assertStringContainsString('spreadsheetml', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('.xlsx', $res->headers->get('Content-Disposition'));

        $rows = app(ExistingTenantSpreadsheet::class)->read($this->upload($res->getContent())->getRealPath());
        $this->assertSame(ExistingTenantSpreadsheet::COLUMNS, $rows[0]);
        $shopRow = collect($rows)->first(fn ($r) => $r[0] === 'B-007');
        $this->assertNotNull($shopRow);
        $this->assertSame('Marché Central', $shopRow[1]);
        $this->assertSame('35000', $shopRow[8]);
    }

    public function test_a_filled_template_is_read_back_into_rows(): void
    {
        $sheet = app(ExistingTenantSpreadsheet::class);
        $bytes = $sheet->template([['code' => 'B-007', 'zone' => 'Marché Central', 'monthlyRent' => 35000]]);

        $this->actingAs($this->admin)
            ->post('/configuration/existing-tenants/read', ['file' => $this->upload($bytes)], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('rows.0.0', 'Shop code')
            ->assertJsonPath('rows.1.0', 'B-007');
    }

    public function test_dates_and_numbers_typed_in_excel_are_read_as_text(): void
    {
        // A sheet as Excel saves it: shared strings, a number, and a date cell (style 1 = date format 14).
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="S" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml" Type="x"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Shop code</t></si><si><t>Start date</t></si><si><t>Monthly rent</t></si><si><r><t>B-</t></r><r><t>007</t></r></si></sst>');
        $zip->addFromString('xl/styles.xml', '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cellXfs count="2"><xf numFmtId="0"/><xf numFmtId="14"/></cellXfs></styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>3</v></c><c r="B2" s="1"><v>44986</v></c><c r="C2"><v>20000</v></c></row>'
            .'</sheetData></worksheet>');
        $zip->close();

        $rows = app(ExistingTenantSpreadsheet::class)->read($path);

        $this->assertSame(['B-007', '01/03/2023', '20000'], $rows[1]);
    }

    public function test_only_administrators_get_the_template_or_can_read_files(): void
    {
        $manager = User::factory()->create(['role_id' => Role::firstOrCreate(['name' => 'Accountant'])->id]);

        $this->assertContains($this->actingAs($manager)->get('/configuration/existing-tenants/template')->status(), [302, 403]);
        $this->assertContains($this->actingAs($manager)->post('/configuration/existing-tenants/read', ['file' => $this->upload('x')], ['Accept' => 'application/json'])->status(), [302, 403]);
    }

    public function test_a_file_that_is_not_excel_is_refused_with_a_message(): void
    {
        $this->actingAs($this->admin)
            ->post('/configuration/existing-tenants/read', ['file' => $this->upload('not a zip')], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonStructure(['message']);
    }
}
