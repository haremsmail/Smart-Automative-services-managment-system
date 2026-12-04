<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 🛡️📡 ئەپی کڕیار: «تەندروستی ئۆتۆمبێلەکەم»
 * GET /api/v1/vehicles/{id}/care ← گەرەنتییەکان (M10) + کۆدی کێشەی چالاک (M11) + چاککردنەوەی داهاتوو (M11)
 */
class VehicleCareController extends Controller
{
    public function show(Request $request, int $vehicle): JsonResponse
    {
        $v = Vehicle::where('customer_id', $request->user()->customer->id)->findOrFail($vehicle);

        $warranties = $v->warranties()->where('status', 'active')->latest('end_date')->get()->map(function ($w) {
            [$ok, $why] = $w->check();

            return [
                'id' => $w->id, 'number' => $w->warranty_number, 'description' => $w->description,
                'start_date' => $w->start_date->toDateString(), 'end_date' => $w->end_date->toDateString(),
                'end_mileage' => $w->endMileage(), 'days_left' => $w->daysLeft(), 'valid' => $ok, 'status_text' => $why,
            ];
        })->values();

        $codes = $v->diagnostics()->where('status', 'active')->latest('scanned_at')->get()->map(fn ($d) => [
            'id' => $d->id, 'code' => $d->dtc_code, 'description' => __($d->description), 'severity' => $d->severity,
            'severity_label' => $d->severityLabel(), 'urgent' => $d->isUrgent(), 'scanned_at' => $d->scanned_at->toIso8601String(),
        ])->values();

        $reminders = $v->reminders()->whereIn('status', ['pending', 'sent'])->orderBy('due_date')->get()->map(fn ($r) => [
            'id' => $r->id, 'service' => __($r->service_type), 'due_date' => $r->due_date?->toDateString(),
            'due_mileage' => $r->due_mileage, 'overdue' => (bool) $r->due_date?->isPast(),
        ])->values();

        return response()->json(['data' => [
            'vehicle_id' => $v->id, 'current_mileage' => (int) $v->current_mileage,
            'warranties' => $warranties, 'codes' => $codes, 'reminders' => $reminders,
        ]]);
    }
}
