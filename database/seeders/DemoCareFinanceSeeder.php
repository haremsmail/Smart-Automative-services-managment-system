<?php

namespace Database\Seeders;

use App\Models\Equipment;
use App\Models\Expense;
use App\Models\MaintenanceReminder;
use App\Models\Part;
use App\Models\ServiceCatalog;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\MaintenanceService;
use App\Services\WarrantyService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * 🧪 داتای نموونە بۆ M10 🛡️ گەرەنتی · M11 📡 IoT و ئامێر · M12 📊 دارایی
 *   php artisan db:seed --class=DemoCareFinanceSeeder
 *
 * ⚠️ کۆمسیۆن لێرە دروست ناکرێت: پێویستی بە کاری ڕاستەقینەیە (فەرمانی کار ← تەواو ← QC ← پسوولە).
 */
class DemoCareFinanceSeeder extends Seeder
{
    public function run(): void
    {
        if (Equipment::exists()) {
            $this->command?->warn('داتای M10–M12 پێشتر دروستکراوە.');

            return;
        }
        $admin = User::whereHas('role', fn ($q) => $q->where('name', 'admin'))->first();
        $vehicles = Vehicle::with('customer')->orderBy('id')->limit(6)->get();
        if (! $admin || $vehicles->count() < 3) {
            $this->command?->warn('سەرەتا DemoCustomerSeeder ڕابکە (پێویستی بە ٣ ئۆتۆمبێل هەیە).');

            return;
        }

        DB::transaction(function () use ($admin, $vehicles) {
            // 🛡️ ماوەی گەرەنتی بۆ خزمەتگوزاری و پارچەکان (بە پێی ناو)
            $rules = ['بریک' => [6, 10000], 'brake' => [6, 10000], 'کلەچ' => [12, 20000], 'AC' => [3, null], 'زەیت' => [1, 5000], 'oil' => [1, 5000], 'ڕۆن' => [1, 5000], 'پاتری' => [12, null], 'battery' => [12, null]];
            foreach ([ServiceCatalog::query(), Part::query()] as $q) {
                foreach ($q->get() as $item) {
                    foreach ($rules as $word => [$months, $km]) {
                        if (mb_stripos($item->name, $word) !== false) {
                            $item->update(['warranty_months' => $months, 'warranty_km' => $km]);
                            break;
                        }
                    }
                }
            }

            // 🛡️ گەرەنتی و داواکاری
            $ws = app(WarrantyService::class);
            $w1 = $ws->createManual($admin, $vehicles[0], 'گۆڕینی گێڕبۆکس (ئۆتۆماتیک)', 12, 20000, 'گەرەنتی پارچە و دەستحەق');
            $ws->createManual($admin, $vehicles[1], 'گۆڕینی پادی بریکی پێشەوە', 6, 10000);
            $ws->createManual($admin, $vehicles[2], 'پاتری نوێ', 12);
            $ws->openInternalClaim($admin, $w1, 'کڕیار دەڵێت گێڕ لە گێڕی ٢ بۆ ٣ دەلەرزێت.', $vehicles[0]->current_mileage ?: null);
            if ($supplier = Supplier::first()) {
                $c = $ws->openManufacturerClaim($admin, $supplier->id, 'دینەمۆی نوێ دوای ٣ هەفتە سووتا (کەموکوڕی کارگە).', 120000, $vehicles[1]->id, Part::value('id'));
                $ws->submit($admin, $c);
                $c2 = $ws->openManufacturerClaim($admin, $supplier->id, 'پەمپی ئاوی تێکچوو لە کارتۆندا.', 45000);
                $ws->submit($admin, $c2);
                $ws->decideManufacturer($admin, $c2->fresh(), true, 45000, 'کۆمپانیا پەسەندی کرد');
            }

            // 📡 کۆدی کێشە (وەک ئەوەی ئامێری IoT ناردبێتی)
            $ms = app(MaintenanceService::class);
            $ms->recordCode($vehicles[0], 'P0300', 'obd', null, 'OBD-Dongle-01');
            $ms->recordCode($vehicles[0], 'P0171', 'obd', null, 'OBD-Dongle-01');
            $ms->recordCode($vehicles[1], 'P0420', 'manual', null, 'سکانەری وەستا', $admin);
            $ms->recordCode($vehicles[2], 'P0562', 'obd', null, 'OBD-Dongle-02');

            // ⏰ بیرخستنەوە (بە دەست، چونکە هێشتا مێژووی چاککردنەوەی تەواو نییە)
            foreach ([[0, 'oil', 'گۆڕینی زەیتی ماتۆڕ و فلتەر', 3, 5000], [1, 'brakes', 'پشکنینی بریک و پادی بریک', 20, 20000], [2, 'ac', 'خزمەتی AC (غاز و فلتەر)', -2, null]] as [$i, $key, $label, $days, $km]) {
                $v = $vehicles[$i];
                MaintenanceReminder::create([
                    'vehicle_id' => $v->id, 'customer_id' => $v->customer_id, 'rule_key' => $key, 'service_type' => $label,
                    'due_date' => today()->addDays($days)->toDateString(), 'due_mileage' => $km ? (int) $v->current_mileage + $km : null,
                    'last_service_date' => today()->subMonths(5)->toDateString(), 'last_service_mileage' => $v->current_mileage ?: null, 'status' => 'pending',
                ]);
            }

            // 🏗️ ئامێرەکان
            $branchId = $admin->branch_id;
            foreach ([
                ['لیفتی هایدرۆلیکی ١', 'lift', 'LFT-2021-001', 90, -5],
                ['لیفتی هایدرۆلیکی ٢', 'lift', 'LFT-2022-014', 90, 40],
                ['ئامێری Alignment ی 3D', 'alignment', 'ALN-HNT-77', 180, 4],
                ['تەرازووی تایە', 'balancer', 'BAL-500', 180, 120],
                ['سکانەری OBD-II', 'scanner', 'LAUNCH-X431', 365, 200],
                ['کۆمپرێسەری هەوا', 'compressor', null, 60, 15],
            ] as [$name, $type, $serial, $interval, $dueIn]) {
                $ms->saveEquipment($admin, ['name' => $name, 'equipment_type' => $type, 'serial_number' => $serial, 'branch_id' => $branchId,
                    'purchase_date' => today()->subYears(2)->toDateString(), 'service_interval_days' => $interval,
                    'next_service_due' => today()->addDays($dueIn)->toDateString()]);
            }
            $lift = Equipment::where('serial_number', 'LFT-2022-014')->first();
            $ms->logMaintenance($admin, $lift, 'service', 'گۆڕینی زەیتی هایدرۆلیک', today()->subDays(50)->toDateString(), 60000, 'کۆمپانیای ئاسۆ');

            // 💸 خەرجی ٣ مانگی دوایی
            foreach ([2, 1, 0] as $back) {
                $day = now()->startOfMonth()->subMonthsNoOverflow($back);
                foreach ([['rent', 1500000, 'خاوەنی شوێن'], ['salaries', 3200000, 'مووچەی کارمەندان'], ['utilities', 280000 + $back * 20000, 'کارەبا و ئینتەرنێت'], ['fuel', 150000, 'مۆلیدە']] as [$cat, $amount, $vendor]) {
                    Expense::create(['branch_id' => $branchId, 'category' => $cat, 'amount' => $amount, 'payment_method' => 'cash', 'vendor' => $vendor,
                        'expense_date' => $day->copy()->addDays(min(2, now()->day - 1))->toDateString(), 'recorded_by' => $admin->id]);
                }
            }
        });

        $this->command?->info('✅ داتای نموونەی گەرەنتی، IoT، ئامێر و خەرجی دروستکرا.');
    }
}
