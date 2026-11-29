<?php

namespace Database\Seeders;

use App\Models\Part;
use App\Models\PartCategory;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * 📦 داتای نموونەیی بۆ کۆگا (M7): پارچە، شوێن، دابینکەر، و مێژووی ٩٠ ڕۆژ بەکارهێنان
 * بۆ ئەوەی پێشبینی داواکردن و نەخشەی کۆگا ڕاستەقینە دەربکەون.
 *
 *   php artisan db:seed --class=DemoInventorySeeder
 *
 * دووبارە ڕاکردنی سەلامەتە: ئەگەر پارچەکان هەبن، دووبارە زیاد ناکرێن.
 */
class DemoInventorySeeder extends Seeder
{
    public function run(): void
    {
        if (Part::where('sku', 'TOY-90915-YZZD4')->exists()) {
            $this->command?->info('داتای کۆگا پێشتر زیادکراوە.');

            return;
        }

        $inv = app(InventoryService::class);
        $warehouse = $inv->defaultWarehouse();
        $by = User::orderBy('id')->first();

        $erbil = Supplier::firstOrCreate(['name' => 'کۆمپانیای پارچەی هەولێر'], ['contact_person' => 'کاروان', 'phone' => '07501110000', 'lead_time_days' => 3, 'is_active' => true]);
        $dubai = Supplier::firstOrCreate(['name' => 'Dubai Auto Parts'], ['contact_person' => 'Ahmed', 'phone' => '+971500000000', 'lead_time_days' => 10, 'is_active' => true]);

        $cats = collect(['فلتەر', 'بریک', 'ڕۆن و شل', 'کارەبا', 'تایە'])
            ->mapWithKeys(fn ($n) => [$n => PartCategory::firstOrCreate(['name' => $n], ['slug' => Str::slug($n) ?: Str::random(6)])->id]);

        // [sku, name, brand, category, supplier, cost, price, min, reorder, stock, bin, usage per day]
        $parts = [
            ['TOY-90915-YZZD4', 'فلتەری ڕۆن Toyota', 'Toyota', 'فلتەر', $erbil, 6000, 10000, 10, 40, 22, 'A-01-1', 1.2],
            ['TOY-17801-0H030', 'فلتەری هەوا Camry', 'Toyota', 'فلتەر', $erbil, 9000, 15000, 5, 20, 9, 'A-01-2', 0.3],
            ['HYU-26300-35505', 'فلتەری ڕۆن Hyundai', 'Hyundai', 'فلتەر', $erbil, 5500, 9000, 8, 30, 31, 'A-02-1', 0.5],
            ['TOY-04465-33480', 'پاتی بریکی پێشەوە Camry', 'Toyota', 'بریک', $dubai, 35000, 55000, 4, 12, 6, 'B-01-1', 0.15],
            ['TOY-04466-33180', 'پاتی بریکی دواوە Camry', 'Toyota', 'بریک', $dubai, 28000, 45000, 4, 12, 3, 'B-01-2', 0.1],
            ['BRK-DOT4-1L', 'ڕۆنی بریک DOT4 (١ لیتر)', 'Bosch', 'بریک', $erbil, 7000, 12000, 6, 24, 14, 'B-02-1', 0.2],
            ['OIL-5W30-4L', 'ڕۆنی بزوێنەر 5W-30 (٤ لیتر)', 'Mobil 1', 'ڕۆن و شل', $erbil, 32000, 45000, 15, 60, 18, 'C-01-1', 1.5],
            ['OIL-10W40-4L', 'ڕۆنی بزوێنەر 10W-40 (٤ لیتر)', 'Castrol', 'ڕۆن و شل', $erbil, 24000, 35000, 10, 40, 41, 'C-01-2', 0.6],
            ['CLT-G12-1L', 'ئاوی ڕادیاتەر G12 (١ لیتر)', 'Prestone', 'ڕۆن و شل', $erbil, 5000, 8000, 10, 30, 25, 'C-02-1', 0.4],
            ['BAT-70AH', 'باتری 70Ah', 'Varta', 'کارەبا', $dubai, 95000, 130000, 3, 8, 4, 'D-01-1', 0.08],
            ['SPK-ILKAR7B11', 'پڵاتینی (Spark plug) Iridium', 'NGK', 'کارەبا', $dubai, 8000, 14000, 16, 48, 40, 'D-02-1', 0.4],
            ['TYR-205-55R16', 'تایەی 205/55 R16', 'Michelin', 'تایە', $dubai, 85000, 115000, 8, 16, 12, 'E-01-1', 0.2],
        ];

        foreach ($parts as [$sku, $name, $brand, $cat, $supplier, $cost, $price, $min, $reorder, $stock, $bin, $daily]) {
            $part = Part::create([
                'sku' => $sku, 'name' => $name, 'brand' => $brand, 'category_id' => $cats[$cat], 'preferred_supplier_id' => $supplier->id,
                'unit' => 'piece', 'cost_price' => $cost, 'selling_price' => $price, 'min_stock_level' => $min, 'reorder_quantity' => $reorder, 'is_active' => true,
            ]);

            // 📊 مێژووی ٩٠ ڕۆژ: سەرەتا وەرگرتن، ئینجا بەکارهێنانی ڕۆژانە
            $used = (int) round($daily * 85);
            StockLevel::create(['part_id' => $part->id, 'warehouse_id' => $warehouse->id, 'quantity' => $stock, 'bin_location' => $bin]);
            $this->movement($part, $warehouse->id, 'in', $stock + $used, $cost, now()->subDays(88), $by, 'ژمارەی سەرەتایی');
            for ($d = 85; $d > 0 && $used > 0; $d -= 5) {
                $qty = min($used, max(1, (int) round($daily * 5)));
                $used -= $qty;
                $this->movement($part, $warehouse->id, 'out', -$qty, $cost, now()->subDays($d), $by, 'فەرمانی کار');
            }
        }

        $this->command?->info('✅ ١٢ پارچە، ٢ دابینکەر و مێژووی ٩٠ ڕۆژ زیادکران.');
    }

    private function movement(Part $part, int $warehouseId, string $type, float $qty, float $cost, $at, ?User $by, string $note): void
    {
        $m = StockMovement::create([
            'part_id' => $part->id, 'warehouse_id' => $warehouseId, 'movement_type' => $type,
            'quantity' => $qty, 'unit_cost' => $cost, 'notes' => $note, 'created_by' => $by?->id,
        ]);
        $m->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
    }
}
