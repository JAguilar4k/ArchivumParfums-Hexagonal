<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Src\Purchasing\Suppliers\Infrastructure\Persistence\Models\SupplierModel;
use Src\Shared\Infrastructure\Tenancy\BusinessTransaction;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Businesses\StaffedBusiness;
use Tests\Support\Catalog\StoredPerfumes;
use Tests\Support\RefreshDatabaseAsOwner;

use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

pest()->use(RefreshDatabaseAsOwner::class);

const IMPORTS_PATH = '/api/v1/panel/importaciones';

beforeEach(fn () => Storage::fake('local'));

/** A supplier of the business. */
function supplierOf(StaffedBusiness $business, string $name = 'Aromas de Muestra'): string
{
    return (string) SupplierModel::factory()->create(['business_id' => $business->business->id, 'name' => $name])->id;
}

/**
 * A spreadsheet of Excel with the rows, as text cells.
 *
 * @param  list<list<string>>  $rows
 */
function xlsxSheet(array $rows): string
{
    $sheet = '';
    foreach ($rows as $row) {
        $sheet .= '<row>'.implode('', array_map(fn (string $cell): string => '<c t="inlineStr"><is><t>'.$cell.'</t></is></c>', $row)).'</row>';
    }

    $path = (string) tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $relations = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>');
    $zip->addFromString('xl/workbook.xml', '<workbook xmlns="'.$main.'" xmlns:r="'.$relations.'"><sheets><sheet name="Hoja" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$relations.'/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="'.$main.'"><sheetData>'.$sheet.'</sheetData></worksheet>');
    $zip->close();
    $contents = (string) file_get_contents($path);
    unlink($path);

    return $contents;
}

/**
 * Upload a sheet whose columns are Marca, Nombre, ML and Costo.
 *
 * @param  array<string, string>  $columns
 * @return TestResponse<Response>
 */
function uploadSheet(string $supplier, string $contents, string $name = 'catalogo.csv', array $columns = []): TestResponse
{
    return post(IMPORTS_PATH, [
        'proveedor_id' => $supplier,
        'archivo' => UploadedFile::fake()->createWithContent($name, $contents),
        'columnas' => [...['marca' => 'Marca', 'nombre' => 'Nombre', 'ml' => 'ML', 'costo' => 'Costo'], ...$columns],
    ], ['Accept' => 'application/json']);
}

/**
 * How many perfumes, presentations and costs the business has.
 *
 * @return list<int>
 */
function catalogCounts(StaffedBusiness $business): array
{
    app(BusinessTransaction::class)->scope($business->business->id);

    return array_map(fn (string $table): int => DB::table($table)->count(), ['perfumes', 'perfume_variants', 'supplier_prices']);
}

it('previews a CSV with the errors of each row and writes nothing in the catalog', function (): void {
    $business = actingAsOwner();
    $supplier = supplierOf($business);
    StoredPerfumes::create($business->business->id, 'Dior', 'Sauvage', variants: [[100, 60000, null]]);
    $before = catalogCounts($business);

    $response = uploadSheet($supplier, "Marca,Nombre,ML,Costo\nDior,Sauvage,100,50000\nDior,Sauvage,60,30000\nChanel,Bleu,100,70000\n,Sin marca,x,-1\nDior,Sauvage,100,1\n")
        ->assertCreated()
        ->assertJsonPath('data.estado', 'previewed')
        ->assertJsonPath('data.filas.0.perfume', 'actualizar')
        ->assertJsonPath('data.filas.0.presentacion', 'actualizar')
        ->assertJsonPath('data.filas.0.costo_proveedor', 'crear')
        ->assertJsonPath('data.filas.1.presentacion', 'crear')
        ->assertJsonPath('data.filas.2.perfume', 'crear')
        ->assertJsonPath('data.filas.3.fila', 5)
        ->assertJsonStructure(['data' => ['filas' => [3 => ['errores' => ['marca', 'ml', 'costo']], 4 => ['errores' => ['ml']]]]]);

    $id = (string) $response->json('data.id');
    $response->assertHeader('Location', url(IMPORTS_PATH.'/'.$id));
    expect(catalogCounts($business))->toBe($before);

    getJson(IMPORTS_PATH.'/'.$id)->assertOk()->assertJsonPath('data.filas', $response->json('data.filas'));
    getJson(IMPORTS_PATH)->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.proveedor.nombre', 'Aromas de Muestra')->assertJsonPath('meta.total', 1);
    expect(Storage::disk('local')->files('catalog-imports'))->toHaveCount(1);
});

it('reads a CSV with semicolons and an Excel sheet like one with commas', function (string $contents, string $name): void {
    uploadSheet(supplierOf(actingAsOwner()), $contents, $name)
        ->assertCreated()
        ->assertJsonPath('data.filas.0.marca', 'Chanel')
        ->assertJsonPath('data.filas.0.costo', 70000)
        ->assertJsonPath('data.filas.0.perfume', 'crear');
})->with([
    'semicolons' => ["\xEF\xBB\xBFMarca;Nombre;ML;Costo\r\nChanel;Bleu;100;70000\r\n", 'catalogo.csv'],
    'Excel' => fn (): array => [xlsxSheet([['Marca', 'Nombre', 'ML', 'Costo'], ['Chanel', 'Bleu', '100', '70000']]), 'catalogo.xlsx'],
]);

it('R53: rejects a file that is not a sheet, whatever its extension, and one over 5 MB', function (string $contents, string $name): void {
    $business = actingAsOwner();

    uploadSheet(supplierOf($business), $contents, $name)->assertUnprocessable()->assertJsonPath('type', rtrim((string) config('app.url'), '/').'/problemas/datos-invalidos')->assertJsonStructure(['errores' => ['archivo']]);
    getJson(IMPORTS_PATH)->assertJsonPath('meta.total', 0);
})->with([
    'a PNG called CSV' => ["\x89PNG\r\n\x1a\n\0\0\0\rIHDR", 'catalogo.csv'],
    'any zip called XLSX' => fn (): array => [(function (): string {
        $path = (string) tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('hola.txt', 'hola');
        $zip->close();
        $contents = (string) file_get_contents($path);
        unlink($path);

        return $contents;
    })(), 'catalogo.xlsx'],
    'more than 5 MB' => fn (): array => ["Marca,Nombre,ML,Costo\n".str_repeat("Dior,Sauvage,100,50000\n", 240000), 'catalogo.csv'],
]);

it('R6: points at an unknown supplier, one of another store and a column that is not in the sheet', function (): void {
    $other = supplierOf(StaffedBusiness::create());
    $business = actingAsOwner();
    $sheet = "Marca,Nombre,ML,Costo\nDior,Sauvage,100,50000\n";

    uploadSheet('0193b0d4-0000-7000-8000-000000000173', $sheet)->assertUnprocessable()->assertJsonStructure(['errores' => ['proveedor_id']]);
    uploadSheet($other, $sheet)->assertUnprocessable()->assertJsonStructure(['errores' => ['proveedor_id']]);
    $errors = uploadSheet(supplierOf($business), $sheet, columns: ['costo' => 'Precio'])->assertUnprocessable()->json('errores');
    expect($errors)->toHaveKey('columnas.costo');
});

it('R6: confirms the valid rows once, prices them with the margin and keeps the manual price and what is not in the sheet', function (): void {
    $business = actingAsOwner();
    $supplier = supplierOf($business);
    $sauvage = StoredPerfumes::create($business->business->id, 'Dior', 'Sauvage', variants: [[100, 60000, null], [200, 90000, 90000]]);
    StoredPerfumes::create($business->business->id, 'Dior', 'Homme', variants: [[100, 65000, null]]);
    $id = (string) uploadSheet($supplier, "Marca,Nombre,ML,Costo\nDior,Sauvage,100,50000\nDior,Sauvage,200,70000\nDior,Sauvage,60,30000\nChanel,Bleu,100,70000\nDior,,100,1\n")->json('data.id');

    postJson(IMPORTS_PATH.'/'.$id.'/confirmacion')->assertOk()->assertExactJson(['data' => [
        'perfumes' => ['creados' => 1, 'actualizados' => 1],
        'presentaciones' => ['creados' => 2, 'actualizados' => 2],
        'costos' => ['creados' => 4, 'actualizados' => 0],
    ]]);
    postJson(IMPORTS_PATH.'/'.$id.'/confirmacion')->assertConflict();

    $prices = array_column((array) getJson('/api/v1/panel/perfumes/'.$sauvage->id->value)->json('data.presentaciones'), 'precio_venta', 'ml');
    expect($prices)->toEqual([60 => 35000, 100 => 55000, 200 => 90000])
        ->and(catalogCounts($business))->toBe([3, 5, 4]);

    app(BusinessTransaction::class)->scope($business->business->id);
    expect(DB::table('perfumes')->where('name', 'Bleu')->value('is_active'))->toBeFalse()
        ->and(DB::table('perfume_variants')->join('perfumes', 'perfumes.id', '=', 'perfume_variants.perfume_id')->where('perfumes.name', 'Homme')->value('sale_price'))->toBe(65000);
});

it('R2: prices each presentation from the cheapest active supplier and says which one it is', function (): void {
    $business = actingAsOwner();
    $sauvage = StoredPerfumes::create($business->business->id, 'Dior', 'Sauvage', variants: [[100, 60000, null], [200, null, null]]);
    $uri = '/api/v1/panel/perfumes/'.$sauvage->id->value;
    $confirm = function (string $supplier, int $cost): void {
        $id = (string) uploadSheet($supplier, "Marca,Nombre,ML,Costo\nDior,Sauvage,100,{$cost}\n")->json('data.id');
        postJson(IMPORTS_PATH.'/'.$id.'/confirmacion')->assertOk();
    };
    $cheap = supplierOf($business, 'Barato');
    $confirm($cheap, 40000);
    $confirm(supplierOf($business, 'Caro'), 50000);

    getJson($uri)->assertOk()
        ->assertJsonPath('data.presentaciones.0.costo_base', 40000)
        ->assertJsonPath('data.presentaciones.0.proveedor_mas_barato', ['id' => $cheap, 'nombre' => 'Barato'])
        ->assertJsonPath('data.presentaciones.0.costos.1.costo', 50000)
        ->assertJsonPath('data.presentaciones.0.precio_venta', 45000)
        ->assertJsonPath('data.presentaciones.1.costo_base', null)
        ->assertJsonPath('data.presentaciones.1.proveedor_mas_barato', null)
        ->assertJsonPath('data.presentaciones.1.precio_venta', null);

    $confirm($cheap, 60000);
    getJson($uri)->assertJsonPath('data.presentaciones.0.costo_base', 50000)->assertJsonPath('data.presentaciones.0.precio_venta', 55000);

    app(BusinessTransaction::class)->scope($business->business->id);
    DB::table('suppliers')->where('name', 'Caro')->update(['is_active' => false]);
    getJson($uri)->assertJsonPath('data.presentaciones.0.costo_base', 60000);
});

it('R56: never counts the cost of another store', function (): void {
    $other = actingAsOwner();
    $mine = StaffedBusiness::create();
    StoredPerfumes::create($other->business->id, 'Dior', 'Sauvage', variants: [[100, null, null]]);
    $id = (string) uploadSheet(supplierOf($other), "Marca,Nombre,ML,Costo\nDior,Sauvage,100,10\n")->json('data.id');
    postJson(IMPORTS_PATH.'/'.$id.'/confirmacion')->assertOk();

    actingAsOwner($mine);
    $sauvage = StoredPerfumes::create($mine->business->id, 'Dior', 'Sauvage', variants: [[100, null, null]]);
    getJson('/api/v1/panel/perfumes/'.$sauvage->id->value)->assertJsonPath('data.presentaciones.0.costos', []);
    getJson(IMPORTS_PATH.'/'.$id)->assertNotFound();
    postJson(IMPORTS_PATH.'/'.$id.'/confirmacion')->assertNotFound();
});
