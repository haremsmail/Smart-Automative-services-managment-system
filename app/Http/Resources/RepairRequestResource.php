<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * داواکاری چاککردنەوە بۆ ئەپ.
 * ناو و تەلەفۆنی وەستا تەنها پاش ناردنی وەستا پیشان دەدرێت.
 */
class RepairRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $techVisible = in_array($this->status, ['dispatched', 'arrived', 'resolved', 'towed'], true);

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'issue_type' => $this->issue_type,
            'issue_label' => $this->issueLabel(),
            'description' => $this->description,
            'location' => [
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
                'note' => $this->location_note,
            ],
            'vehicle' => $this->whenLoaded('vehicle', fn () => ['id' => $this->vehicle?->id, 'plate_number' => $this->vehicle?->plate_number, 'title' => $this->vehicle?->title()]),
            'branch' => $this->whenLoaded('branch', fn () => $this->branch ? ['id' => $this->branch->id, 'name' => $this->branch->name, 'phone' => $this->branch->phone] : null),
            'distance_km' => $this->distance_km,
            'technician' => $techVisible && $this->relationLoaded('technician') && $this->technician
                ? ['name' => $this->technician->name, 'phone' => $this->technician->phone]
                : null,
            // 📡 شوێنی ڕاستەوخۆی وەستا: تەنها کاتێک لە ڕێگادایە یان گەیشتووە (پاش ئەوە شاراوەیە)
            'technician_location' => $this->isTracking() && $this->hasTechnicianLocation()
                ? [
                    'latitude' => $this->technician_latitude,
                    'longitude' => $this->technician_longitude,
                    'distance_km' => $this->technicianDistanceKm(),
                    'updated_at' => $this->technician_location_at?->toIso8601String(),
                ]
                : null,
            'resolution_notes' => $this->resolution_notes,
            'cancel_reason' => $this->cancel_reason,
            'can_cancel' => in_array($this->status, ['pending', 'accepted'], true),
            'timeline' => [
                'created_at' => $this->created_at?->toIso8601String(),
                'accepted_at' => $this->accepted_at?->toIso8601String(),
                'dispatched_at' => $this->dispatched_at?->toIso8601String(),
                'arrived_at' => $this->arrived_at?->toIso8601String(),
                'closed_at' => $this->closed_at?->toIso8601String(),
            ],
        ];
    }
}
