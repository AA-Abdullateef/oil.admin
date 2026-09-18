<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StakeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,

            // quantity: asset units locked in this stake. Never changes
            // after creation — see Transaction::quantity for why.
            'quantity' => number_format((float) $this->quantity, 8, '.', ''),

            'asset' => $this->whenLoaded('asset', fn () => [
                'id' => $this->asset->id,
                'symbol' => $this->asset->symbol,
                'name' => $this->asset->name,
                'type' => $this->asset->type,
            ]),

            'status' => $this->status,

            'total_earned' => number_format((float) $this->total_earned, 8, '.', ''),

            'activated_at' => $this->activated_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'completed_by_admin' => $this->completed_by !== null && $this->completed_by !== $this->user_id,

            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
