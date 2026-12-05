<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** پرۆفایلی کڕیار بۆ ئەپ. تێبینی: credit_limit و notes ی ناوخۆیی نانێردرێن. */
class CustomerProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsapp,
            'email' => $this->email,
            'address' => $this->address,
            'location' => $this->latitude !== null ? [
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
            ] : null,
            'customer_type' => $this->customer_type,
            'vehicles_count' => $this->whenCounted('vehicles'),
            'member_since' => $this->created_at?->toDateString(),
        ];
    }
}
