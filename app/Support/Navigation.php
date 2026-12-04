<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\Estimate;
use App\Models\RepairRequest;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * 🧭 مینیوی سەرەوە بۆ هەر بەکارهێنەرێک (بە پێی دەسەڵاتەکانی) + 🔔 ئاگادارییەکان.
 * پێکهاتەی مینیو لە config/navigation.php ـە.
 */
class Navigation
{
    /** گرووپەکان، تەنها ئەو دێڕانەی بەکارهێنەر دەسەڵاتی هەیە. ⬅️ [['label','icon','active','items'=>[...]], ...] */
    public static function groups(User $user): array
    {
        $groups = [];
        foreach (config('navigation.groups', []) as $group) {
            $items = [];
            foreach ($group['items'] as $item) {
                if (($item['perm'] ?? null) && ! $user->can($item['perm'])) {
                    continue;
                }
                if (! Route::has($item['route'])) {
                    continue;
                }
                $items[] = $item + [
                    'url' => route($item['route']),
                    'is_active' => request()->routeIs($item['active'] ?? $item['route']),
                    'external' => $item['external'] ?? false,
                ];
            }
            if ($items === []) {
                continue; // گرووپی بەتاڵ ← دیار نییە
            }
            $groups[] = [
                'items' => $items, // دێڕە فلتەرکراوەکان (بە لینکەوە)، نەک لیستە سەرەکییەکەی config
                'is_active' => collect($items)->contains('is_active', true),
            ] + $group;
        }

        return $groups;
    }

    /**
     * 🔔 ئەو شتانەی پێویستیان بە کارە (بە پێی دەسەڵات).
     * ⬅️ [['label','count','url','tone'], ...] — تەنها ئەوانەی ژمارەیان > 0
     */
    public static function alerts(User $user): array
    {
        $alerts = [];

        if ($user->can('repair_requests.view')) {
            $alerts[] = ['label' => 'داواکاری چاککردنەوەی نوێ', 'count' => RepairRequest::where('status', 'pending')->count(), 'url' => route('repair-requests.index'), 'tone' => 'rose', 'emoji' => '🚨'];
        }
        if ($user->can('appointments.view')) {
            $alerts[] = ['label' => 'نۆرەی چاوەڕێی پشتڕاستکردنەوە', 'count' => Appointment::where('status', 'pending')->count(), 'url' => route('appointments.board'), 'tone' => 'amber', 'emoji' => '📅'];
        }
        if ($user->can('estimates.view')) {
            $alerts[] = ['label' => 'کڕیار وەڵامی خەمڵاندنی دایەوە (٢٤ کاتژمێر)', 'count' => Estimate::whereNotNull('decided_at')->where('decided_at', '>=', now()->subDay())->count(), 'url' => route('estimates.index'), 'tone' => 'emerald', 'emoji' => '✅'];
        }

        // M6: ئۆتۆمبێلی چاوەڕێی QC
        if ($user->can('qc.perform')) {
            $alerts[] = ['label' => 'ئۆتۆمبێل چاوەڕێی پشکنینی کوالیتییە (QC)', 'count' => \App\Models\WorkOrder::where('status', 'qc')->count(), 'url' => route('work-orders.index'), 'tone' => 'amber', 'emoji' => '✅'];
        }
        // M6: کاری نوێ بۆ وەستا
        if ($user->can('jobs.work')) {
            $alerts[] = ['label' => 'کاری نوێ بۆت دیاری کراوە', 'count' => \App\Models\JobCard::where('technician_id', $user->id)->where('status', 'pending')->count(), 'url' => route('my-tasks'), 'tone' => 'emerald', 'emoji' => '🔧'];
        }
        // M7: پارچەی کەمبووەوە
        if ($user->can('inventory.view')) {
            $alerts[] = ['label' => 'پارچەی کەمبووەوە لە کۆگا', 'count' => \App\Models\Part::lowStock()->count(), 'url' => route('inventory.reorder'), 'tone' => 'rose', 'emoji' => '📦'];
        }

        // M8: پسوولەی دواکەوتوو (کۆتا ڕێکەوتی پارەدان تێپەڕیوە)
        if ($user->can('sales.reports')) {
            $alerts[] = ['label' => 'پسوولەی دواکەوتوو (قەرز)', 'count' => \App\Models\Invoice::outstanding()->whereDate('due_date', '<', today())->count(), 'url' => route('sales.invoices', ['status' => 'overdue']), 'tone' => 'rose', 'emoji' => '⏰'];
        }

        // M9: فەرمانی کڕینی دواکەوتوو + ڕەشنووسی خۆکار چاوەڕێی پەسەندکردن
        if ($user->can('purchasing.manage')) {
            $alerts[] = ['label' => 'فەرمانی کڕینی دواکەوتوو', 'count' => \App\Models\PurchaseOrder::whereIn('status', ['ordered', 'partial'])->whereDate('expected_at', '<', today())->count(), 'url' => route('inventory.purchase-orders', ['status' => 'late']), 'tone' => 'amber', 'emoji' => '🚚'];
            $alerts[] = ['label' => 'ڕەشنووسی فەرمانی کڕین چاوەڕێی ناردنە', 'count' => \App\Models\PurchaseOrder::where('status', 'draft')->count(), 'url' => route('inventory.purchase-orders', ['status' => 'draft']), 'tone' => 'blue', 'emoji' => '📝'];
        }

        // M10: داواکاری گەرەنتی چاوەڕێی بڕیار
        if ($user->can('warranty.manage')) {
            $alerts[] = ['label' => 'داواکاری گەرەنتی چاوەڕێی بڕیار', 'count' => \App\Models\WarrantyClaim::whereIn('status', ['pending', 'submitted'])->count(), 'url' => route('warranties.index', ['tab' => 'claims']), 'tone' => 'amber', 'emoji' => '🛡️'];
        }
        // M11: کۆدی کێشەی مەترسیدار + ئامێری کاتی خزمەت هاتوو
        if ($user->can('iot.view')) {
            $alerts[] = ['label' => 'کۆدی کێشەی گرنگ لە ئۆتۆمبێلەکان', 'count' => \App\Models\VehicleDiagnostic::where('status', 'active')->whereIn('severity', ['high', 'critical'])->count(), 'url' => route('predictive.index', ['filter' => 'urgent']), 'tone' => 'rose', 'emoji' => '📡'];
        }
        if ($user->can('equipment.manage')) {
            $alerts[] = ['label' => 'ئامێری وۆرکشۆپ کاتی خزمەتیەتی', 'count' => \App\Models\Equipment::needsService()->count(), 'url' => route('equipment.index'), 'tone' => 'amber', 'emoji' => '🏗️'];
        }

        return array_values(array_filter($alerts, fn ($a) => $a['count'] > 0));
    }
}
