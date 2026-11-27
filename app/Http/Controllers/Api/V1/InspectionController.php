<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Inspection;
use App\Models\InspectionItem;
use App\Models\InspectionMedia;
use App\Services\InspectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 📄 ڕاپۆرتی تەندروستی ئۆتۆمبێل لە ئەپدا (M4).
 * کڕیار تەنها ئەو پشکنینانە دەبینێت کە گەراج ناردوویەتی (status = sent).
 */
class InspectionController extends Controller
{
    public function __construct(private InspectionService $service) {}

    /** GET /api/v1/inspections */
    public function index(Request $request): JsonResponse
    {
        $list = Inspection::with(['vehicle', 'items'])
            ->where('customer_id', $request->user()->customer->id)
            ->where('status', 'sent')
            ->latest('sent_at')
            ->get()
            ->map(fn (Inspection $i) => $this->summary($i));

        return response()->json(['data' => $list]);
    }

    /** GET /api/v1/inspections/{id} */
    public function show(Request $request, int $inspection): JsonResponse
    {
        $i = Inspection::with(['vehicle', 'items.media', 'inspector', 'branch'])
            ->where('customer_id', $request->user()->customer->id)
            ->where('status', 'sent')
            ->findOrFail($inspection);

        $this->service->markViewed($i);
        $host = $request->getSchemeAndHttpHost();

        return response()->json(['data' => $this->summary($i) + [
            'summary' => $i->summary,
            'odometer' => $i->odometer_reading,
            'inspector' => $i->inspector?->name,
            'branch' => $i->branch?->name,
            'report_url' => $host.route('report.show', $i->public_token, false),
            'items' => $i->items->map(fn (InspectionItem $item) => [
                'id' => $item->id,
                'category' => $item->category,
                'name' => $item->name,
                'condition' => $item->condition,
                'condition_label' => $item->conditionLabel(),
                'notes' => $item->notes,
                'media' => $item->media->map(fn (InspectionMedia $m) => [
                    'type' => $m->media_type,
                    'url' => $host.route('report.media', [$i->public_token, $m], false),
                    'ai_summary' => $m->ai_status === 'done' ? ($m->ai_result['summary'] ?? null) : null,
                ])->values(),
            ])->values(),
        ]]);
    }

    private function summary(Inspection $i): array
    {
        return [
            'id' => $i->id,
            'reference' => $i->reference,
            'vehicle' => ['id' => $i->vehicle?->id, 'plate_number' => $i->vehicle?->plate_number, 'title' => $i->vehicle?->title()],
            'health_score' => $i->health_score,
            'counts' => $i->counts(),
            'is_new' => $i->viewed_at === null, // 🔔 کڕیار هێشتا نەیبینیوە
            'sent_at' => $i->sent_at?->toIso8601String(),
        ];
    }
}
