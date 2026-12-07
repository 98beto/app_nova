<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin Payment */
class PaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'purpose' => $this->purpose->value,
            'status' => $this->status->value,
            'amount' => (string) $this->amount,
            'currency' => $this->currency,
            'discount_amount' => (string) $this->discount_amount,
            'promotion' => $this->promotion_id === null || ! $this->relationLoaded('promotion') || $this->promotion === null
                ? null
                : ['id' => $this->promotion->id, 'name' => $this->promotion->name],
            'provider_order_id' => $this->provider_order_id,
            'paid_at' => $this->paid_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'application' => $this->application === null ? null : [
                'id' => $this->application->id,
                'name' => $this->application->name,
                'icon_url' => $this->application->icon_path === null ? null : Storage::disk('public')->url($this->application->icon_path),
                'category' => $this->application->category?->name,
            ],
        ];
    }
}
