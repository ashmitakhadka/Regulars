<?php

namespace App\Support\Customer;

use App\Models\LoyaltyProgramVersion;
use App\Models\Reward;
use App\Models\StampCard;
use App\Models\StampTransaction;

class StampTarget
{
    /**
     * Load cumulative stamps_awarded per (stamp_card_id, earning_rule_product_id)
     * across a collection of cards using a single grouped query (no N+1).
     *
     * @param  iterable<StampCard>  $cards
     * @return array<int, array<int, int>>  [stamp_card_id => [earning_rule_product_id => total_awarded]]
     */
    public static function quantityProgressMapForCards(iterable $cards): array
    {
        $quantityCards = [];

        foreach ($cards as $card) {
            if (! $card instanceof StampCard) {
                continue;
            }

            if ($card->programVersion?->earningRule?->earning_type === 'quantity') {
                $quantityCards[$card->id] = (int) $card->program_version_id;
            }
        }

        if (empty($quantityCards)) {
            return [];
        }

        $rows = StampTransaction::query()
            ->whereIn('stamp_card_id', array_keys($quantityCards))
            ->whereNotNull('earning_rule_product_id')
            ->selectRaw('stamp_card_id, program_version_id, earning_rule_product_id, SUM(stamps_awarded) as total_awarded')
            ->groupBy('stamp_card_id', 'program_version_id', 'earning_rule_product_id')
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $cardId = (int) $row->stamp_card_id;
            if ((int) $row->program_version_id !== $quantityCards[$cardId]) {
                continue;
            }

            $map[$cardId][(int) $row->earning_rule_product_id] = (int) $row->total_awarded;
        }

        return $map;
    }

    /**
     * Resolve target, primary reward, issues_voucher, and rewards list from a StampCard
     * using its own pinned program_version_id.
     */
    public static function forCard(StampCard $card, array $quantityProgressMap = []): array
    {
        $cardTotals = $quantityProgressMap[$card->id] ?? [];

        return self::forVersion($card->programVersion, $card, $cardTotals);
    }

    /**
     * Resolve target, primary reward, issues_voucher, and rewards list from a LoyaltyProgramVersion.
     * When a StampCard is supplied, per-product quantity progress is attached to each reward item.
     */
    public static function forVersion(
        ?LoyaltyProgramVersion $version,
        ?StampCard $card = null,
        array $cardProductTotals = [],
    ): array {
        $earningRule = $version?->earningRule;
        $earningMethod = $earningRule?->earning_type;
        $issuesVoucher = (bool) ($version?->issues_voucher ?? true);
        $threshold = $earningRule?->threshold !== null ? (float) $earningRule->threshold : null;

        if ($earningMethod === 'quantity') {
            $productRules = ($earningRule->productRules ?? collect())->sortBy('id')->values();
            $primaryReward = $productRules->first()?->reward ?? $version?->reward;

            $rewards = $productRules->map(function ($ruleProduct) use ($card, $cardProductTotals) {
                $qtyRequired = (int) $ruleProduct->quantity_required;
                $reward = $ruleProduct->reward;

                $entry = self::formatRewardItem($reward, $qtyRequired, $ruleProduct->product?->name);

                if ($card !== null) {
                    $totalAwarded = (int) ($cardProductTotals[$ruleProduct->id] ?? 0);
                    $currentProgress = $qtyRequired > 0 ? ($totalAwarded % $qtyRequired) : 0;
                    $remaining = $qtyRequired > 0 ? ($qtyRequired - $currentProgress) : 0;
                    $rewardsEarned = $qtyRequired > 0 ? intdiv($totalAwarded, $qtyRequired) : 0;

                    $entry['progress'] = [
                        'total_awarded' => $totalAwarded,
                        'current_progress' => $currentProgress,
                        'remaining' => $remaining,
                        'rewards_earned' => $rewardsEarned,
                    ];
                }

                return $entry;
            })->all();

            return [
                'earning_method' => 'quantity',
                'stamps_required' => null,
                'threshold' => $threshold,
                'issues_voucher' => $issuesVoucher,
                'primary_reward' => $primaryReward,
                'rewards' => $rewards,
            ];
        }

        $primaryReward = $version?->reward;
        $stampsRequired = null;

        if ($earningMethod === 'visit') {
            if ($earningRule?->threshold !== null) {
                $visits = (int) $earningRule->threshold;
                $perVisit = max(1, (int) ($earningRule->stamps_awarded ?? 1));
                $stampsRequired = $visits * $perVisit;
            } elseif ($primaryReward?->stamps_required !== null) {
                $stampsRequired = (int) $primaryReward->stamps_required;
            }
        } elseif ($earningMethod === 'purchase') {
            $stampsRequired = $primaryReward?->stamps_required !== null
                ? (int) $primaryReward->stamps_required
                : null;
        }

        $rewards = $primaryReward
            ? [self::formatRewardItem($primaryReward, $stampsRequired, null)]
            : [];

        return [
            'earning_method' => $earningMethod,
            'stamps_required' => $stampsRequired,
            'threshold' => $threshold,
            'issues_voucher' => $issuesVoucher,
            'primary_reward' => $primaryReward,
            'rewards' => $rewards,
        ];
    }

    /**
     * Format a single reward snapshot for the rewards[] array.
     */
    private static function formatRewardItem(
        ?Reward $reward,
        ?int $stampsRequired,
        ?string $productName,
    ): array {
        return [
            'title' => $reward?->title,
            'description' => $reward?->description,
            'reward_type' => $reward?->reward_type,
            'reward_value' => $reward?->reward_value !== null ? (float) $reward->reward_value : null,
            'voucher_validity_days' => $reward ? (int) ($reward->voucher_validity_days ?? 30) : null,
            'stamps_required' => $stampsRequired,
            'product_name' => $productName,
        ];
    }
}
