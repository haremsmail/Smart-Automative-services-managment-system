<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\RepairRequest;
use App\Models\ServiceCatalog;
use App\Services\SchedulingService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** 📋 زانیاری گشتی بۆ ئەپ: لقەکان، خزمەتگوزارییەکان، کاتە بەتاڵەکان، جۆرەکانی کێشە */
class CatalogController extends Controller
{
    /** GET /api/v1/branches */
    public function branches(): JsonResponse
    {
        return response()->json(['data' => Branch::where('is_active', true)->orderBy('name')->get()
            ->map(fn ($b) => [
                'id' => $b->id, 'name' => $b->name, 'phone' => $b->phone, 'address' => $b->address,
                'location' => $b->hasLocation() ? ['latitude' => $b->latitude, 'longitude' => $b->longitude] : null,
            ])]);
    }

    /** GET /api/v1/services */
    public function services(): JsonResponse
    {
        return response()->json(['data' => ServiceCatalog::where('is_active', true)->orderBy('category')->orderBy('name')->get()
            ->map(fn ($s) => [
                'id' => $s->id, 'category' => $s->category, 'name' => $s->name, 'description' => $s->description,
                'hours' => (float) $s->standard_hours, 'price' => (float) $s->base_price,
            ])]);
    }

    /** GET /api/v1/slots?branch_id=1&date=2026-11-25&service_ids[]=3 ← تەنها کاتە بەتاڵە ڕاستەقینەکان */
    public function slots(Request $request, SchedulingService $scheduling): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'date' => ['required', 'date', 'after_or_equal:today'],
            'service_ids' => ['required', 'array', 'min:1'],
            'service_ids.*' => ['integer', 'exists:service_catalog,id'],
        ]);

        $services = ServiceCatalog::whereIn('id', $data['service_ids'])->where('is_active', true)->get();

        try {
            $req = $scheduling->requirements($services);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $slots = $scheduling->availableSlots((int) $data['branch_id'], Carbon::parse($data['date']), $req['minutes'], $req['bay_type'], online: true);

        return response()->json([
            'duration_minutes' => $req['minutes'],
            'total_price' => (float) $services->sum('base_price'),
            'data' => array_map(fn ($s) => ['time' => $s['time'], 'scheduled_at' => $s['start']->toIso8601String()], $slots),
        ]);
    }

    /** GET /api/v1/issue-types ← جۆرەکانی کێشە بۆ داواکاری چاککردنەوە */
    public function issueTypes(): JsonResponse
    {
        return response()->json(['data' => collect(RepairRequest::ISSUE_TYPES)
            ->map(fn ($v, $k) => ['key' => $k, 'label' => $v['label']])->values()]);
    }
}
