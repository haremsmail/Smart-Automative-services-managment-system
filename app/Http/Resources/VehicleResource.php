<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VehicleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title(),
            'plate_number' => $this->plate_number,
            'vin' => $this->vin,
            'make' => $this->make,
            'model' => $this->model,
            'year' => $this->year,
            'color' => $this->color,
            'engine_type' => $this->engine_type,
            'engine_type_label' => $this->engineLabel(),
            'transmission' => $this->transmission,
            'transmission_label' => $this->transmissionLabel(),
            'current_mileage' => $this->current_mileage,
            'notes' => $this->notes,
        ];
    }
}
