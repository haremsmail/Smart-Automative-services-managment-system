<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Estimate;
use App\Models\EstimateLine;
use App\Services\EstimateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ✅ پەسەندکردنی دیجیتاڵی لە ئەپدا (M5).
 * کڕیار هەر کار/پارچەیەک جیا پەسەند یان ڕەت دەکاتەوە.
 */
class EstimateController extends Controller
{
    public function __construct(private EstimateService $service) {}

    /** GET /api/v1/estimates ← تەنها ئەوانەی نێردراون (ڕەشنووس شاراوەیە) */
    public function index(Request $request): JsonResponse
    {
        $list = Estimate::with(['vehicle', 'lines'])
            ->where('customer_id', $request->user()->customer->id)
            ->where('status', '!=', 'draft')
            ->latest('sent_at')
            ->get()
            ->map(fn (Estimate $e) => $this->toArray($e));

        return response()->json(['data' => $list]);
    }

    /** GET /api/v1/estimates/{id} */
    public function show(Request $request, int $estimate): JsonResponse
    {
        $e = $this->own($request, $estimate);
        $this->service->markViewed($e);

        return response()->json(['data' => $this->toArray($e->fresh(['vehicle', 'lines', 'inspection']))]);
    }

    /** POST /api/v1/estimates/{id}/decide   {"decisions": {"12": "approved", "13": "declined"}} */
    public function decide(Request $request, int $estimate): JsonResponse
    {
        $data = $request->validate([
            'decisions' => ['required', 'array'],
            'decisions.*' => ['required', 'in:approved,declined'],
        ], ['decisions.required' => 'بڕیارەکان پێویستن.']);

        $e = $this->service->decide($this->own($request, $estimate), $data['decisions'], $request->ip(), $request->user()->customer);

        return response()->json(['data' => $this->toArray($e->load(['vehicle', 'lines', 'inspection']))]);
    }

    private function own(Request $request, int $id): Estimate
    {
        return Estimate::with(['vehicle', 'lines', 'inspection'])
            ->where('customer_id', $request->user()->customer->id)
            ->where('status', '!=', 'draft')
            ->findOrFail($id);
    }

    private function toArray(Estimate $e): array
    {
        return [
            'id' => $e->id,
            'number' => $e->estimate_number,
            'status' => $e->effectiveStatus(),
            'status_label' => $e->statusLabel(),
            'awaiting_decision' => $e->awaitingCustomer(),
            'vehicle' => ['id' => $e->vehicle?->id, 'plate_number' => $e->vehicle?->plate_number, 'title' => $e->vehicle?->title()],
            'advisor_notes' => $e->notes,
            'grand_total' => (float) $e->grand_total,
            'approved_total' => $e->approvedTotal(),
            'total_hours' => $e->totalHours(),
            'inspection_id' => $e->inspection?->status === 'sent' ? $e->inspection_id : null,
            'sent_at' => $e->sent_at?->toIso8601String(),
            'expires_at' => $e->expires_at?->toIso8601String(),
            'lines' => $e->lines->map(fn (EstimateLine $l) => [
                'id' => $l->id,
                'description' => $l->description,
                'type' => $l->line_type,
                'priority' => $l->priority,
                'quantity' => (float) $l->quantity,
                'estimated_hours' => $l->estimated_hours !== null ? (float) $l->estimated_hours : null,
                'subtotal' => (float) $l->subtotal,
                'decision' => $l->approval_status,
            ])->values(),
        ];
    }
}
