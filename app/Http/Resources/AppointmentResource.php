<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** نۆرە بۆ ئەپ. تێبینی: internal_notes (تێبینی ناوخۆیی) هەرگیز نانێردرێت. */
class AppointmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'duration_minutes' => $this->duration_minutes,
            'branch' => $this->whenLoaded('branch', fn () => ['id' => $this->branch?->id, 'name' => $this->branch?->name, 'phone' => $this->branch?->phone]),
            'vehicle' => $this->whenLoaded('vehicle', fn () => ['id' => $this->vehicle?->id, 'plate_number' => $this->vehicle?->plate_number, 'title' => $this->vehicle?->title()]),
            'technician' => $this->whenLoaded('technician', fn () => $this->technician?->name),
            'services' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'name' => $i->name, 'hours' => (float) $i->standard_hours, 'price' => (float) $i->price,
            ])),
            'total_price' => $this->whenLoaded('items', fn () => $this->totalPrice()),
            'customer_notes' => $this->customer_notes,
            'cancel_reason' => $this->cancel_reason,
            'can_cancel' => in_array($this->status, ['pending', 'scheduled'], true) && $this->scheduled_at?->gt(now()->addHour()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
