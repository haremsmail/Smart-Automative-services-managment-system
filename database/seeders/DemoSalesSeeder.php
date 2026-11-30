<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProcurementService;
use App\Services\SalesService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 💰🚚 داتای نموونەیی بۆ M8 و M9 (بۆ پیشاندان بە مامۆستا):
 *  - ٢ کڕیاری کۆمەڵ (وۆرکشۆپ) بە سنووری قەرز و داشکاندن
 *  - فرۆشتنی ٢ هەفتەی ڕابردوو (کاش، کارت، FIB، قەرز) + سندوقی داخراو
 *  - ٣ فەرمانی کڕین بە بار وەرگیراو ← دابینکەران پلەیان دەبێت (A/B/C)
 *
 *   php artisan db:seed --class=DemoInventorySeeder   (پێشتر)
 *   php artisan db:seed --class=DemoSalesSeeder
 */
class DemoSalesSeeder extends Seeder
{
    public function run(): void
    {
        if (Invoice::exists()) {
            $this->command?->info('پسوولە هەیە، داتای نموونەیی زیاد ناکرێت.');

            return;
        }
        $admin = User::whereHas('role', fn ($q) => $q->where('name', 'admin'))->orderBy('id')->first();
        $oil = Part::where('sku', 'OIL-5W30-4L')->first();
        if (! $admin || ! $oil) {
            $this->command?->warn('سەرەتا DemoInventorySeeder ڕابکە.');

            return;
        }

        DB::transaction(fn () => $this->generate($admin, $oil));
        Carbon::setTestNow();
        $this->command?->info('✅ ٤٥ پسوولە، ١٤ سندوق، ٢ کڕیاری کۆمەڵ، ٥ فەرمانی کڕین زیادکران.');
    }

    private function generate(User $admin, Part $oil): void
    {
        $sales = app(SalesService::class);
        $proc = app(ProcurementService::class);
        $now = now();

        // 🏢 نرخی کۆمەڵ بۆ پارچە باوەکان (~15% هەرزانتر)
        Part::whereIn('sku', ['OIL-5W30-4L', 'OIL-10W40-4L', 'TOY-90915-YZZD4', 'HYU-26300-35505', 'BRK-DOT4-1L', 'SPK-ILKAR7B11'])->get()
            ->each(fn ($p) => $p->update(['wholesale_price' => round((float) $p->selling_price * 0.85 / 250) * 250]));

        $azad = Customer::firstOrCreate(['phone' => '07501234500'], ['full_name' => 'گەراجی ئازاد', 'customer_type' => 'wholesale', 'credit_limit' => 2000000, 'discount_percent' => 3, 'payment_terms_days' => 30]);
        $baran = Customer::firstOrCreate(['phone' => '07701234500'], ['full_name' => 'دوکانی پارچەی باران', 'customer_type' => 'wholesale', 'credit_limit' => 1000000, 'discount_percent' => 0, 'payment_terms_days' => 15]);

        $parts = Part::whereIn('sku', ['OIL-5W30-4L', 'OIL-10W40-4L', 'TOY-90915-YZZD4', 'HYU-26300-35505', 'CLT-G12-1L', 'BRK-DOT4-1L'])->get()->keyBy('sku');
        $methods = [['cash'], ['cash'], ['card', 'POS-'], ['fib', 'FIB-'], ['cash'], ['fastpay', 'FP-']];

        // 🚚 مێژووی کڕین ← هەڵسەنگاندنی دابینکەران
        $erbil = Supplier::where('name', 'کۆمپانیای پارچەی هەولێر')->first();
        $dubai = Supplier::where('name', 'Dubai Auto Parts')->first();
        if ($erbil && $dubai) {
            $scenarios = [
                [$erbil, 'OIL-5W30-4L', 20, 25, 2, 0, null, 5],          // لە کاتی خۆیدا، هەمووی باش
                [$erbil, 'TOY-90915-YZZD4', 40, 20, 3, 0, null, 4],
                [$dubai, 'TOY-04465-33480', 10, 18, 14, 2, 'شکاو / زیانمەند', 3],   // دواکەوت + ٢ شکاو
                [$dubai, 'BAT-70AH', 4, 12, 9, 0, null, 4],
            ];
            foreach ($scenarios as [$supplier, $sku, $qty, $daysAgo, $tookDays, $rejected, $reason, $stars]) {
                $part = Part::where('sku', $sku)->first();
                Carbon::setTestNow($now->copy()->subDays($daysAgo));
                $po = $proc->send($admin, $proc->createOrder($admin, $supplier, [$part->id => ['qty' => $qty]]));
                Carbon::setTestNow($now->copy()->subDays($daysAgo - $tookDays));
                $proc->receive($admin, $po, [$po->lines[0]->id => ['received' => $qty, 'rejected' => $rejected, 'reason' => $reason]], 'INV-'.rand(1000, 9999), $stars);
            }
            Carbon::setTestNow($now->copy()->subDays(1));
            $proc->paySupplier($admin, $erbil, 500000, 'transfer', 'TRX-88001');

            // 📤 فەرمانێکی نێردراو کە دابینکەر هێشتا نەیبینیوە
            Carbon::setTestNow($now->copy()->subDays(2));
            $proc->send($admin, $proc->createOrder($admin, $dubai, [Part::where('sku', 'TYR-205-55R16')->value('id') => ['qty' => 8]], 'بە پەلە بۆ هەفتەی داهاتوو'));
        }

        // 🗄️ ١٤ ڕۆژ فرۆشتن (هەر ڕۆژێک سندوقێک)
        for ($d = 14; $d >= 1; $d--) {
            Carbon::setTestNow($now->copy()->subDays($d)->setTime(9, 0));
            $session = $sales->openSession($admin, 100000);
            for ($i = 0; $i < 3; $i++) {
                Carbon::setTestNow(now()->addMinutes(70));
                $sku = $parts->keys()[($d + $i) % $parts->count()];
                $cart = [['type' => 'part', 'id' => $parts[$sku]->id, 'qty' => 1 + ($d + $i) % 2]];
                $total = $sales->totals($sales->priceCart($cart, null))['total'];
                $m = $methods[($d + $i) % count($methods)];
                $sales->checkout($admin, $session, $cart, null, [['method' => $m[0], 'amount' => $total, 'ref' => isset($m[1]) ? $m[1].rand(1000, 9999) : null,
                    'tendered' => $m[0] === 'cash' ? ceil($total / 25000) * 25000 : null]]);
            }
            if ($d % 4 === 0) {   // 🏢 فرۆشتنی کۆمەڵ بە قەرز
                $sales->checkout($admin, $session, [['type' => 'part', 'id' => $oil->id, 'qty' => 6], ['type' => 'part', 'id' => $parts['TOY-90915-YZZD4']->id, 'qty' => 10]], $d % 8 === 0 ? $azad : $baran, []);
            }
            Carbon::setTestNow(now()->setTime(18, 0));
            $sales->closeSession($admin, $session, $sales->expectedCash($session) - ($d === 5 ? 2000 : 0), $d === 5 ? 'هەزار و دوو دینار کەم بوو' : null);
        }

        // 💵 بەشێک لە قەرزی ئازاد دراوە
        if ($first = Invoice::where('customer_id', $azad->id)->oldest()->first()) {
            Carbon::setTestNow($now->copy()->subDays(2));
            $sales->receivePayment($admin, $first, 'transfer', round($first->balance() / 2), 'TRX-55120');
        }

        Carbon::setTestNow();
    }
}
