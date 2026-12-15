<?php

namespace Tests\Feature;

use App\Services\Platform\DataImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DataImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_imports_products_from_csv_and_customers_from_json(): void
    {
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $svc = app(DataImportService::class);

        $csv = UploadedFile::fake()->createWithContent('products.csv', "name,sku,price,cost\nPOS Keyboard,SKU-101,25.500,15.000\n");
        $res1 = $svc->import(1, 'products', $csv);
        $this->assertSame(1, $res1['imported']);
        $this->assertDatabaseHas('products', ['code' => 'SKU-101', 'name' => 'POS Keyboard']);

        $json = UploadedFile::fake()->createWithContent('customers.json', json_encode([['name' => 'Amman Corp', 'phone' => '0790000000']]));
        $res2 = $svc->import(1, 'customers', $json);
        $this->assertSame(1, $res2['imported']);
        $this->assertDatabaseHas('contacts', ['name' => 'Amman Corp', 'type' => 'customer']);
    }
}
