<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\JobCard;
use App\Models\WorkOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 🔧 پێشکەوتنی چاککردنەوە لە ئەپدا (M6):
 * «ئۆتۆمبێلەکەت لە چاککردندایە: ٢ لە ٣ کار تەواو بوو» · «✅ ئامادەیە بۆ وەرگرتن»
 * کڕیار تەنها فەرمانەکانی خۆی دەبینێت، و ناوی وەستا تەنها ناوی یەکەمە.
 */
class WorkOrderController extends Controller
{
    /** GET /api/v1/work-orders ← کراوەکان + ٥ دوایین ڕادەستکراو */
    public function index(Request $request): JsonResponse
    {
        $customerId = $request->user()->customer->id;
        $base = WorkOrder::with(['vehicle', 'jobCards.technician'])->where('customer_id', $customerId);

        $list = (clone $base)->whereIn('status', WorkOrder::OPEN)->latest()->get()
            ->concat((clone $base)->where('status', 'delivered')->latest('delivered_at')->limit(5)->get())
            ->map(fn (WorkOrder $wo) => $this->toArray($wo));

        return response()->json(['data' => $list->values()]);
    }

    private function toArray(WorkOrder $wo): array
    {
        [$done, $total] = $wo->progress();

        return [
            'id' => $wo->id,
            'number' => $wo->wo_number,
            'status' => $wo->status,
            'status_label' => $wo->statusLabel(),
            'vehicle' => ['plate_number' => $wo->vehicle?->plate_number, 'title' => $wo->vehicle?->title()],
            'progress' => ['done' => $done, 'total' => $total],
            'ready_at' => $wo->ready_at?->toIso8601String(),
            'delivered_at' => $wo->delivered_at?->toIso8601String(),
            'jobs' => $wo->jobCards->map(fn (JobCard $j) => [
                'title' => $j->title,
                'status' => $j->status,
                'status_label' => $j->statusLabel(),
                'technician' => $j->technician ? explode(' ', trim($j->technician->name))[0] : null, // 🔒 تەنها ناوی یەکەم
            ])->values(),
        ];
    }
}
