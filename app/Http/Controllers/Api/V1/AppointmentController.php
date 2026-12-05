<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Services\AppointmentService;
use App\Services\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** 📅 نۆرە بۆ گەراج (هەمان یاساکانی مۆدیوڵی ٣) */
class AppointmentController extends Controller
{
    private const RELATIONS = ['branch', 'vehicle', 'technician', 'items'];

    /** GET /api/v1/appointments */
    public function index(Request $request): AnonymousResourceCollection
    {
        return AppointmentResource::collection(
            Appointment::with(self::RELATIONS)->where('customer_id', $request->user()->customer->id)
                ->latest('scheduled_at')->paginate(20)
        );
    }

    /** POST /api/v1/appointments ← دۆخ: pending تا ڕاوێژکار پشتڕاستی دەکاتەوە */
    public function store(Request $request, BookingService $booking): JsonResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'service_ids' => ['required', 'array', 'min:1'],
            'service_ids.*' => ['integer', 'exists:service_catalog,id'],
            'scheduled_at' => ['required', 'date_format:Y-m-d H:i'],
            'customer_notes' => ['nullable', 'string', 'max:1000'],
        ], ['scheduled_at.date_format' => 'کات دەبێت بەم شێوەیە بێت: 2026-11-25 09:30']);

        $data['scheduled_at'] .= ':00';
        $appointment = $booking->bookForCustomer($request->user()->customer, $data);

        return (new AppointmentResource($appointment->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    /** GET /api/v1/appointments/{id} */
    public function show(Request $request, int $appointment): AppointmentResource
    {
        return new AppointmentResource($this->own($request, $appointment)->load(self::RELATIONS));
    }

    /** POST /api/v1/appointments/{id}/cancel */
    public function cancel(Request $request, int $appointment, AppointmentService $service): AppointmentResource
    {
        $model = $this->own($request, $appointment);
        $service->cancelByCustomer($model);

        return new AppointmentResource($model->fresh()->load(self::RELATIONS));
    }

    private function own(Request $request, int $id): Appointment
    {
        return Appointment::where('customer_id', $request->user()->customer->id)->findOrFail($id);
    }
}
