<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\VehicleResource;
use App\Models\Vehicle;
use App\Services\VehicleService;
use App\Support\Normalize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * 🚗 ئۆتۆمبێلەکانم + 🔧 مێژووی چاککردنەوە.
 * 🛡️ کڕیار تەنها ئۆتۆمبێلەکانی خۆی دەبینێت؛ هی خەڵکی تر ← 404.
 */
class VehicleController extends Controller
{
    public function __construct(private VehicleService $vehicles) {}

    /** GET /api/v1/vehicles */
    public function index(Request $request): AnonymousResourceCollection
    {
        return VehicleResource::collection($request->user()->customer->vehicles()->latest()->get());
    }

    /** POST /api/v1/vehicles */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $vehicle = $this->vehicles->create($request->user(), $request->user()->customer, $data);

        return (new VehicleResource($vehicle->fresh()))->response()->setStatusCode(201);
    }

    /** GET /api/v1/vehicles/{id} */
    public function show(Request $request, int $vehicle): VehicleResource
    {
        return new VehicleResource($this->own($request, $vehicle));
    }

    /** PUT /api/v1/vehicles/{id} ← کیلۆمەتر هەر کەم نابێتەوە (یاسای مۆدیوڵی ٢) */
    public function update(Request $request, int $vehicle): VehicleResource
    {
        $model = $this->own($request, $vehicle);
        $data = $this->validated($request, $model);

        return new VehicleResource($this->vehicles->update($request->user(), $model, $data));
    }

    /** GET /api/v1/vehicles/{id}/history ← مێژووی دیجیتاڵی چاککردنەوە */
    public function history(Request $request, int $vehicle): JsonResponse
    {
        $timeline = $this->vehicles->timeline($this->own($request, $vehicle))
            ->map(fn ($item) => [
                'type' => $item['type'],
                'date' => $item['date']?->toIso8601String(),
                'title' => $item['title'],
                'status' => $item['status'],
                'mileage' => $item['mileage'],
                'details' => $item['details'],
            ])->values();

        return response()->json(['data' => $timeline]);
    }

    private function own(Request $request, int $id): Vehicle
    {
        return $request->user()->customer->vehicles()->findOrFail($id);
    }

    private function validated(Request $request, ?Vehicle $vehicle = null): array
    {
        $request->merge(['vin' => Normalize::vin($request->input('vin'))]);
        $min = (int) ($vehicle?->current_mileage ?? 0);

        return $request->validate([
            'plate_number' => [$vehicle ? 'sometimes' : 'required', 'string', 'max:30'],
            'vin' => ['nullable', 'string', 'size:17', 'regex:/^[A-HJ-NPR-Z0-9]{17}$/', Rule::unique('vehicles', 'vin')->ignore($vehicle?->id)],
            'make' => [$vehicle ? 'sometimes' : 'required', 'string', 'max:60'],
            'model' => [$vehicle ? 'sometimes' : 'required', 'string', 'max:60'],
            'year' => ['nullable', 'integer', 'min:1950', 'max:'.((int) date('Y') + 1)],
            'color' => ['nullable', 'string', 'max:40'],
            'engine_type' => ['nullable', Rule::in(array_keys(Vehicle::ENGINE_TYPES))],
            'transmission' => ['nullable', Rule::in(array_keys(Vehicle::TRANSMISSIONS))],
            'current_mileage' => ['nullable', 'integer', "min:{$min}", 'max:4000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'vin.size' => 'VIN دەبێت ڕێک ١٧ پیت بێت.',
            'vin.regex' => 'VIN دروست نییە (بەبێ I و O و Q).',
            'vin.unique' => 'ئەم VIN ـە پێشتر تۆمارکراوە.',
            'current_mileage.min' => "کیلۆمەتر ناتوانێت کەم بێتەوە. ئێستا: {$min} کم.",
        ]);
    }
}
