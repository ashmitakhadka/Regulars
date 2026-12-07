<?php

namespace App\Http\Resources\Customer;

use App\Support\Customer\StampTarget;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerProgramDetailResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     * Excludes owner details and QR tokens.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $card = $this->stampCards->first();
        $activeVersion = $this->versions->where('status', 'active')->first()
            ?? $this->versions->first();

        $quantityProgressMap = $card
            ? StampTarget::quantityProgressMapForCards([$card])
            : [];

        $target = $card
            ? StampTarget::forCard($card, $quantityProgressMap)
            : StampTarget::forVersion($activeVersion);
        $reward = $target['primary_reward'];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'business_name' => $this->merchant?->business_name,
            'business_slug' => $this->merchant?->slug,
            'earning_method' => $target['earning_method'],
            'stamps_required' => $target['stamps_required'],
            'threshold' => $target['threshold'],
            'issues_voucher' => $target['issues_voucher'],
            'reward_title' => $reward?->title,
            'reward_description' => $reward?->description,
            'reward_type' => $reward?->reward_type,
            'voucher_validity_days' => $reward ? (int) $reward->voucher_validity_days : null,
            'reward' => $reward ? [
                'title' => $reward->title,
                'description' => $reward->description,
                'reward_type' => $reward->reward_type,
                'reward_value' => $reward->reward_value !== null ? (float) $reward->reward_value : null,
                'voucher_validity_days' => (int) $reward->voucher_validity_days,
            ] : null,
            'rewards' => $target['rewards'],
            'already_joined' => $card !== null,
            'joined' => $card !== null,
            'my_card' => $card ? [
                'card_id' => $card->id,
                'stamps_earned' => (int) $card->stamps_earned,
                'status' => $card->status,
            ] : null,
        ];
    }
}
