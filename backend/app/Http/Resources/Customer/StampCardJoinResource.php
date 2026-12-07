<?php

namespace App\Http\Resources\Customer;

use App\Support\Customer\StampTarget;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StampCardJoinResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     * Excludes owner details and QR tokens.
     */
    public function toArray(Request $request): array
    {
        $program = $this->loyaltyProgram;
        $merchant = $program?->merchant;
        $quantityProgressMap = StampTarget::quantityProgressMapForCards([$this->resource]);
        $target = StampTarget::forCard($this->resource, $quantityProgressMap);
        $reward = $target['primary_reward'];

        return [
            'id' => $this->id,
            'status' => $this->status,
            'stamps_earned' => (int) $this->stamps_earned,
            'stamps_required' => $target['stamps_required'],
            'threshold' => $target['threshold'],
            'earning_method' => $target['earning_method'],
            'issues_voucher' => $target['issues_voucher'],
            'started_at' => $this->started_at?->toISOString(),
            'program' => [
                'id' => $program?->id,
                'name' => $program?->name,
            ],
            'business' => [
                'id' => $merchant?->id,
                'name' => $merchant?->business_name,
                'slug' => $merchant?->slug,
            ],
            'reward' => $reward ? [
                'title' => $reward->title,
                'description' => $reward->description,
            ] : null,
            'reward_title' => $reward?->title,
            'reward_description' => $reward?->description,
            'rewards' => $target['rewards'],
        ];
    }
}
