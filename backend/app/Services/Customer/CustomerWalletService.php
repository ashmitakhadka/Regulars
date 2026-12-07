<?php

namespace App\Services\Customer;

use App\Models\StampCard;
use App\Models\StampTransaction;
use App\Models\UserMerchantStat;
use App\Models\Visit;
use App\Support\Customer\StampTarget;
use Carbon\Carbon;

class CustomerWalletService
{
    /**
     * Retrieve all active stamp cards for the customer with summary statistics.
     */
    public function getWallet(int $customerId): array
    {
        $cards = StampCard::query()
            ->where('customer_id', $customerId)
            ->where('status', 'active')
            ->with([
                'loyaltyProgram.merchant',
                'programVersion.earningRule.productRules.product',
                'programVersion.earningRule.productRules.reward',
                'programVersion.reward',
            ])
            ->orderByDesc('updated_at')
            ->get();

        $merchantIds = $cards->pluck('loyaltyProgram.merchant_id')->filter()->unique();

        // Eager load streak stats in a single query to eliminate N+1
        $stats = UserMerchantStat::query()
            ->where('customer_id', $customerId)
            ->whereIn('merchant_id', $merchantIds)
            ->get()
            ->keyBy('merchant_id');

        // Load per-product quantity progress for all cards in one grouped query
        $quantityProgressMap = StampTarget::quantityProgressMapForCards($cards);

        $formattedCards = $cards->map(function (StampCard $card) use ($stats, $quantityProgressMap) {
            $merchant = $card->loyaltyProgram?->merchant;
            $stat = $merchant ? $stats->get($merchant->id) : null;
            return $this->formatCard($card, $stat, $quantityProgressMap);
        });

        $summary = [
            'active_cards_count' => $cards->count(),
            'businesses_joined_count' => $merchantIds->count(),
            'highest_current_streak' => (int) ($stats->max('current_streak') ?? 0),
        ];

        return [
            'cards' => $formattedCards,
            'summary' => $summary,
        ];
    }

    /**
     * Retrieve single stamp card details (active or completed) including visit history.
     * Returns null if card does not exist or belongs to another customer.
     */
    public function getCardDetail(int $cardId, int $customerId): ?array
    {
        $card = StampCard::query()
            ->where('id', $cardId)
            ->where('customer_id', $customerId)
            ->with([
                'loyaltyProgram.merchant',
                'programVersion.earningRule.productRules.product',
                'programVersion.earningRule.productRules.reward',
                'programVersion.reward',
            ])
            ->first();

        if (!$card) {
            return null;
        }

        $merchant = $card->loyaltyProgram?->merchant;
        $tz = $merchant?->timezone ?: 'Asia/Kathmandu';

        $stat = $merchant ? UserMerchantStat::query()
            ->where('customer_id', $customerId)
            ->where('merchant_id', $merchant->id)
            ->first() : null;

        // Query the 30 most recent visits for this customer at this business
        $visits = $merchant ? Visit::query()
            ->where('customer_id', $customerId)
            ->where('merchant_id', $merchant->id)
            ->orderByDesc('scanned_at')
            ->limit(30)
            ->get() : collect();

        // Look up stamps awarded from stamp_transactions for these visits
        $visitIds = $visits->pluck('id');
        $stampsMap = StampTransaction::query()
            ->where('source_type', 'visit')
            ->whereIn('source_id', $visitIds)
            ->pluck('stamps_awarded', 'source_id');

        $formattedVisits = $visits->map(function (Visit $visit) use ($tz, $stampsMap) {
            $scannedAt = $visit->scanned_at ? Carbon::parse($visit->scanned_at)->setTimezone($tz) : null;
            $localDate = $visit->local_date ? Carbon::parse($visit->local_date, $tz) : null;

            $stampsAwarded = $stampsMap->get($visit->id);

            return [
                'id' => $visit->id,
                'date' => $scannedAt ? $scannedAt->format('Y-m-d') : $localDate?->format('Y-m-d'),
                'time' => $scannedAt ? $scannedAt->format('H:i:s') : null,
                'datetime' => $scannedAt ? $scannedAt->toIso8601String() : null,
                'timezone' => $tz,
                'result' => $visit->status,
                'status' => $visit->status,
                'rejection_reason' => $visit->rejection_reason,
                'stamps_awarded' => $stampsAwarded !== null ? (int) $stampsAwarded : null,
            ];
        });

        $quantityProgressMap = StampTarget::quantityProgressMapForCards([$card]);
        $baseCard = $this->formatCard($card, $stat, $quantityProgressMap, true);

        $baseCard['visit_history'] = $formattedVisits;

        return $baseCard;
    }

    /**
     * Format a stamp card with version snapshots, business status, and streak stats.
     */
    public function formatCard(
        StampCard $card,
        ?UserMerchantStat $stat,
        array $quantityProgressMap = [],
        bool $detailedReward = false,
    ): array {
        $program = $card->loyaltyProgram;
        $merchant = $program?->merchant;
        $target = StampTarget::forCard($card, $quantityProgressMap);
        $reward = $target['primary_reward'];

        $tz = $merchant?->timezone ?: 'Asia/Kathmandu';
        $lastVisitDate = $stat?->last_qualifying_visit_date
            ? Carbon::parse($stat->last_qualifying_visit_date)->format('Y-m-d')
            : null;

        $streakActive = $this->isStreakActive($lastVisitDate, $tz);

        $rewardPayload = null;
        if ($reward) {
            $rewardPayload = [
                'title' => $reward->title,
                'description' => $reward->description,
            ];
            if ($detailedReward) {
                $rewardPayload['reward_type'] = $reward->reward_type;
                $rewardPayload['reward_value'] = $reward->reward_value !== null ? (float) $reward->reward_value : null;
                $rewardPayload['voucher_validity_days'] = (int) $reward->voucher_validity_days;
            }
        }

        return [
            'id' => $card->id,
            'status' => $card->status,
            'stamps_earned' => (int) $card->stamps_earned,
            'stamps_required' => $target['stamps_required'],
            'threshold' => $target['threshold'],
            'earning_method' => $target['earning_method'],
            'issues_voucher' => $target['issues_voucher'],
            'program' => [
                'id' => $program?->id,
                'name' => $program?->name,
            ],
            'business' => [
                'id' => $merchant?->id,
                'name' => $merchant?->business_name,
                'slug' => $merchant?->slug,
                'logo' => $merchant?->logo,
                'status' => $merchant?->status, // "active" or "suspended"
            ],
            'reward' => $rewardPayload,
            'reward_title' => $reward?->title,
            'reward_description' => $reward?->description,
            'rewards' => $target['rewards'],
            'streak' => [
                'current_streak' => (int) ($stat?->current_streak ?? 0),
                'longest_streak' => (int) ($stat?->longest_streak ?? 0),
                'last_visit_date' => $lastVisitDate,
                'streak_active' => $streakActive,
            ],
            'current_streak' => (int) ($stat?->current_streak ?? 0),
            'longest_streak' => (int) ($stat?->longest_streak ?? 0),
            'last_visit_date' => $lastVisitDate,
            'streak_active' => $streakActive,
        ];
    }

    /**
     * Determine if a streak is currently active (read-only calculation).
     * Active only if last_qualifying_visit_date is today or yesterday in the merchant's timezone.
     */
    public function isStreakActive(?string $lastVisitDate, ?string $timezone): bool
    {
        if (!$lastVisitDate) {
            return false;
        }

        $tz = $timezone ?: 'Asia/Kathmandu';
        $todayInTz = Carbon::now($tz)->startOfDay();
        $yesterdayInTz = Carbon::now($tz)->subDay()->startOfDay();

        $visitDate = Carbon::parse($lastVisitDate, $tz)->startOfDay();

        return $visitDate->equalTo($todayInTz) || $visitDate->equalTo($yesterdayInTz);
    }
}
