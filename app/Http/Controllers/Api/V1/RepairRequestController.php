<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\RepairRequestResource;
use App\Models\RepairRequest;
use App\Services\RepairRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * 🚨 داواکاری چاککردنەوە: «ئۆتۆمبێلەکەم لێرە تێکچووە، یارمەتیم بدەن».
 */
class RepairRequestController extends Controller
{
    private const RELATIONS = ['vehicle', 'branch', 'technician'];

    public function __construct(private RepairRequestService $service) {}

    /** GET /api/v1/repair-requests */
    public function index(Request $request): AnonymousResourceCollection
    {
        return RepairRequestResource::collection(
            $request->user()->customer->repairRequests()->with(self::RELATIONS)->latest()->paginate(20)
        );
    }

    /** POST /api/v1/repair-requests */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'issue_type' => ['required', Rule::in(array_keys(RepairRequest::ISSUE_TYPES))],
            'description' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'location_note' => ['nullable', 'string', 'max:255'],
        ], [
            'latitude.required' => 'شوێنەکەت (GPS) پێویستە.',
            'issue_type.in' => 'جۆری کێشە نەناسراوە.',
        ]);

        $repair = $this->service->create($request->user(), $request->user()->customer, $data);

        return (new RepairRequestResource($repair->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    /** GET /api/v1/repair-requests/{id} ← ئەپ ئەمە دووبارە بانگ دەکات بۆ بینینی دۆخی نوێ */
    public function show(Request $request, int $repairRequest): RepairRequestResource
    {
        return new RepairRequestResource($this->own($request, $repairRequest)->load(self::RELATIONS));
    }

    /** POST /api/v1/repair-requests/{id}/cancel */
    public function cancel(Request $request, int $repairRequest): RepairRequestResource
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $model = $this->own($request, $repairRequest);
        $this->service->cancelByCustomer($request->user(), $model, $data['reason'] ?? null);

        return new RepairRequestResource($model->fresh()->load(self::RELATIONS));
    }

    private function own(Request $request, int $id): RepairRequest
    {
        return $request->user()->customer->repairRequests()->findOrFail($id);
    }
}
