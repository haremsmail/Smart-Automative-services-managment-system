<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\MaintenanceService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 📡 M11 ناونیشانی ئامێرەکانی IoT / OBD-II (نەک ئەپی کڕیار)
 * POST /api/v1/iot/diagnostics   Header: X-Device-Key: iot_xxx
 * {"vin": "1HGCM82633A004352", "mileage": 85200, "codes": ["P0300", "P0171"], "device": "OBD-Dongle-7"}
 */
class IotController extends Controller
{
    public function diagnostics(Request $request, MaintenanceService $svc): JsonResponse
    {
        if (! $svc->validDeviceKey($request->header('X-Device-Key'))) {
            return response()->json(['message' => 'Invalid device key.'], 401);
        }
        $data = $request->validate([
            'vin' => 'required_without:plate|nullable|string|size:17',
            'plate' => 'required_without:vin|nullable|string|max:30',
            'mileage' => 'nullable|integer|min:0|max:2000000',
            'codes' => 'present|array|max:30',
            'codes.*' => 'string|max:10',
            'device' => 'nullable|string|max:100',
        ]);

        try {
            return response()->json(['data' => $svc->ingest($data)], 201);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        }
    }
}
