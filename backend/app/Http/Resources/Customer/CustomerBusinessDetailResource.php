<?php

namespace App\Http\Resources\Customer;

use App\Support\Customer\StampTarget;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerBusinessDetailResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     * Excludes owner details, passwords, and QR tokens.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $joinedCards = $this->loyaltyPrograms
            ->map(fn ($program) => $program->stampCards->first())
            ->filter();
        $quantityProgressMap = StampTarget::quantityProgressMapForCards($joinedCards);

        return [
            'id' => $this->id,
            'name' => $this->business_name,
            'business_name' => $this->business_name,
            'slug' => $this->slug,
            'category' => $this->category,
            'description' => $this->description,
            'address' => $this->address,
            'phone' => $this->phone,
            'logo' => $this->logo,
            'programs' => $this->loyaltyPrograms->map(function ($program) use ($quantityProgressMap) {
                $card = $program->stampCards->first();
                $activeVersion = $program->versions->where('status', 'active')->first()
                    ?? $program->versions->first();

                $target = $card
                    ? StampTarget::forCard($card, $quantityProgressMap)
                    : StampTarget::forVersion($activeVersion);
                $reward = $target['primary_reward'];

                return [
                    'id' => $program->id,
                    'name' => $program->name,
                    'description' => $program->description,
                    'earning_method' => $target['earning_method'],
                    'stamps_required' => $target['stamps_required'],
                    'threshold' => $target['threshold'],
                    'issues_voucher' => $target['issues_voucher'],
                    'reward_title' => $reward?->title,
                    'reward_description' => $reward?->description,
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
                    'card_id' => $card?->id,
                ];
            })->values(),
        ];
    }
}
