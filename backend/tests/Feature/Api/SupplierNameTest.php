<?php

namespace Tests\Feature\Api;

use App\Models\Supplier;

/** App vựa hiện tên nhà cung cấp ở mọi chỗ có sản phẩm, nên mọi lệnh trả về sản phẩm phải kèm nhà cung cấp. */
class SupplierNameTest extends MarketTestCase
{
    private Supplier $daLat;

    private Supplier $lamDong;

    protected function setUp(): void
    {
        parent::setUp();

        $this->daLat = Supplier::create(['code' => 'NCC-001', 'name' => 'Vườn rau Đà Lạt']);
        $this->lamDong = Supplier::create(['code' => 'NCC-002', 'name' => 'Hợp tác xã Lâm Đồng']);
        $this->lots['Cà tím']->forceFill(['supplier_id' => $this->daLat->id])->save();
        $this->lots['Su su']->forceFill(['supplier_id' => $this->lamDong->id])->save();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private static function row(array $rows, string $name, string $key = 'product_name'): array
    {
        $row = collect($rows)->firstWhere($key, $name);
        self::assertIsArray($row);

        return $row;
    }

    public function test_products_for_sale_list_the_suppliers_of_their_lots(): void
    {
        // Lô mới của Lâm Đồng và một lô nữa của Đà Lạt: mỗi nhà cung cấp một lần, lô cũ trước.
        $this->makeLot($this->stall, 'Cà tím', 'Thùng 20 kg', 3, 340000, '2026-12-06 20:00')->forceFill(['supplier_id' => $this->lamDong->id])->save();
        $this->makeLot($this->stall, 'Cà tím', 'Thùng 20 kg', 2, 340000, '2026-12-07 20:00')->forceFill(['supplier_id' => $this->daLat->id])->save();

        $sell = $this->getJson('/api/v1/sell/products')->assertOk()->json('data');
        $this->assertSame(['Vườn rau Đà Lạt', 'Hợp tác xã Lâm Đồng'], self::row($sell, 'Cà tím', 'name')['supplier_names']);
        // Lô không ghi nhà cung cấp: danh sách rỗng.
        $this->assertSame([], self::row($sell, 'Bắp cải', 'name')['supplier_names']);

        foreach (['/api/v1/stock' => 'data', '/api/v1/offline/snapshot' => 'products'] as $url => $key) {
            $rows = $this->getJson($url)->assertOk()->json($key);
            $this->assertSame(['Vườn rau Đà Lạt', 'Hợp tác xã Lâm Đồng'], self::row($rows, 'Cà tím', 'name')['supplier_names']);
        }
    }

    public function test_sale_lines_lots_and_the_count_sheet_name_the_supplier(): void
    {
        $lines = $this->postJson('/api/v1/sales', $this->designOrder(1000000))->assertCreated()->json('data.lines');
        $this->assertSame('Vườn rau Đà Lạt', self::row($lines, 'Cà tím')['supplier_name']);
        $this->assertSame('Hợp tác xã Lâm Đồng', self::row($lines, 'Su su')['supplier_name']);
        $this->assertNull(self::row($lines, 'Bắp cải')['supplier_name']);

        $this->getJson('/api/v1/lots/'.$this->lots['Cà tím']->id)->assertOk()->assertJsonPath('data.supplier_name', 'Vườn rau Đà Lạt');

        $sheet = $this->getJson('/api/v1/shifts/current/count-sheet')->assertOk()->json('lines');
        $this->assertSame('Vườn rau Đà Lạt', self::row($sheet, 'Cà tím')['supplier_name']);
        $this->assertNull(self::row($sheet, 'Bắp cải')['supplier_name']);

        $report = $this->getJson('/api/v1/reports/summary')->assertOk()->json();
        $this->assertSame('Vườn rau Đà Lạt', self::row($report['profit_by_lot'], 'Cà tím')['supplier_name']);
        $this->assertNull(self::row($report['profit_by_lot'], 'Bắp cải')['supplier_name']);
        $this->assertSame(['Hợp tác xã Lâm Đồng'], self::row($report['by_product'], 'Su su', 'name')['supplier_names']);
        $this->assertSame(['Vườn rau Đà Lạt'], self::row($report['product_options'], 'Cà tím', 'name')['supplier_names']);
    }

    public function test_a_line_without_enough_stock_names_the_supplier_in_the_error(): void
    {
        $this->postJson('/api/v1/sales', [
            'customer_id' => $this->customer->id,
            'cash_given' => 0,
            'lines' => [['lot_id' => $this->lots['Cà tím']->id, 'quantity' => 99, 'unit_price' => 340000]],
        ])->assertStatus(409)->assertJsonPath('message', 'Cà tím (Vườn rau Đà Lạt), lô nhận 05/12 chỉ còn 80 kg.');
    }

    public function test_receipt_lines_name_the_supplier_before_and_after_receiving(): void
    {
        $receipt = $this->makeReceipt($this->stall, 'PN-081226-03', [['Su su', 'Bịch 10 kg', 5], ['Cà tím', 'Thùng 20 kg', 3], ['Bắp cải', 'Ký', 40]]);
        [$suSu, $caTim, $bapCai] = $receipt->lines()->orderBy('sort_order')->get()->all();
        $suSu->forceFill(['supplier_id' => $this->lamDong->id])->save();
        $caTim->forceFill(['supplier_id' => $this->daLat->id])->save();
        $names = ['Hợp tác xã Lâm Đồng', 'Vườn rau Đà Lạt', null];

        $this->assertSame($names, array_column($this->getJson('/api/v1/receipts/'.$receipt->id)->assertOk()->json('data.lines'), 'supplier_name'));
        $this->assertSame($names, array_column($this->getJson('/api/v1/offline/snapshot')->assertOk()->json('receipts.0.lines'), 'supplier_name'));

        $received = $this->postJson('/api/v1/receipts/'.$receipt->id.'/receive', ['lines' => [
            ['line_id' => $suSu->id, 'received_qty' => 5], ['line_id' => $caTim->id, 'received_qty' => 3], ['line_id' => $bapCai->id, 'received_qty' => 40],
        ]])->assertOk();
        $this->assertSame($names, array_column($received->json('data.lines'), 'supplier_name'));
        $this->assertSame($names, array_column($this->getJson('/api/v1/receipts/'.$receipt->id.'/bao-prices')->assertOk()->json('data.lines'), 'supplier_name'));
    }
}
