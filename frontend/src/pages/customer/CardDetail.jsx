import { useState, useEffect, useRef, useCallback } from "react";
import { useParams, useSearchParams, Link } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
  faGift,
  faFire,
  faClock,
} from "@fortawesome/free-solid-svg-icons";
import { walletService } from "../../services/customer/walletService";
import { Card } from "../../components/ui/Card";
import { Tag } from "../../components/ui/Tag";
import { Button } from "../../components/ui/Button";
import { Spinner } from "../../components/ui/Spinner";
import { EmptyState } from "../../components/ui/EmptyState";
import { ErrorState } from "../../components/ui/ErrorState";
import { BackButton } from "../../components/ui/BackButton";
import { StampProgress } from "../../components/customer/StampProgress";
import { StampGrid } from "../../components/customer/StampGrid";
import { WalletCard } from "../../components/customer/WalletCard";
import {
  QUANTITY_REPEATS_TEXT,
  STAMPS_ONLY_MESSAGE,
  STAMPS_ONLY_TAG,
  formatCleanNumber,
  getEarningMethod,
  getPrimaryReward,
  getPurchaseMinSpendText,
  getQuantityRewardLine,
  getRewardValueText,
  getRewardsEarnedLabel,
  getStampsCollectedText,
  getStampsTarget,
  getVoucherValidityText,
  isStampsOnly,
  toNonNegativeNumber,
  toPositiveNumber,
} from "../../lib/programText";
import {
  formatPlainDate,
  formatPlainTime,
} from "../../lib/formatVisitDate";

/**
 * Customer Stamp Card Detail page (/wallet/:cardId).
 * Displays a consistent stamp-card UI across visit, purchase, and quantity programs,
 * reward details, streak bonuses, visit history, and (when present) other cards from
 * the same business at the bottom.
 */
export const CardDetail = () => {
  const { cardId } = useParams();
  const [searchParams] = useSearchParams();

  const [card, setCard] = useState(null);
  const [walletCards, setWalletCards] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [is404, setIs404] = useState(false);

  const activeRequestIdRef = useRef(0);
  const abortControllerRef = useRef(null);

  const fetchCard = useCallback(async () => {
    if (abortControllerRef.current) {
      abortControllerRef.current.abort();
    }
    const controller = new AbortController();
    abortControllerRef.current = controller;
    const requestId = ++activeRequestIdRef.current;

    setLoading(true);
    setError(null);
    setIs404(false);

    try {
      const [cardRes, walletRes] = await Promise.allSettled([
        walletService.getCard(cardId, controller.signal),
        walletService.getWallet(controller.signal),
      ]);

      if (cardRes.status === "rejected") {
        throw cardRes.reason;
      }

      if (requestId === activeRequestIdRef.current) {
        setCard(cardRes.value.data);
        if (
          walletRes.status === "fulfilled" &&
          Array.isArray(walletRes.value?.data?.cards)
        ) {
          setWalletCards(walletRes.value.data.cards);
        } else {
          setWalletCards([]);
        }
        setLoading(false);
      }
    } catch (err) {
      if (err.name === "CanceledError" || err.code === "ERR_CANCELED") {
        return;
      }
      if (requestId === activeRequestIdRef.current) {
        if (err.response?.status === 404) {
          setIs404(true);
        } else {
          setError(
            err.response?.data?.message || "Failed to load card details. Please try again."
          );
        }
        setLoading(false);
      }
    }
  }, [cardId]);

  useEffect(() => {
    fetchCard();
    return () => {
      if (abortControllerRef.current) {
        abortControllerRef.current.abort();
      }
    };
  }, [fetchCard]);

  const currentRewardParam = searchParams.get("reward");
  useEffect(() => {
    window.scrollTo({ top: 0, behavior: "smooth" });
  }, [cardId, currentRewardParam]);

  // Loading State
  if (loading) {
    return (
      <div className="flex flex-col items-center justify-center py-20" aria-live="polite">
        <Spinner size="lg" className="text-brand-800" />
        <p className="mt-3 text-sm text-ink-soft">Loading stamp card...</p>
      </div>
    );
  }

  // 404 Not Found State
  if (is404) {
    return (
      <div className="space-y-6">
        <div>
          <BackButton to="/wallet" iconOnly />
        </div>
        <EmptyState
          title="Card not found"
          description="This stamp card does not exist or belongs to another customer account."
          action={
            <Button to="/wallet" variant="primary" size="md">
              Back to wallet
            </Button>
          }
        />
      </div>
    );
  }

  // General Error State with Retry
  if (error || !card) {
    return (
      <div className="space-y-6">
        <div>
          <BackButton to="/wallet" iconOnly />
        </div>
        <ErrorState
          title="Couldn't load card details"
          message={error || "An unexpected error occurred."}
          onRetry={fetchCard}
        />
      </div>
    );
  }

  // Extracted Data
  const business = card.business || {};
  const program = card.program || {};
  const streak = card.streak || {};
  const visits = card.visit_history || [];

  const isCompleted = card.status === "completed";
  const isSuspended = business.status === "suspended";
  const earningMethod = getEarningMethod(card);
  const isQuantity = earningMethod === "quantity";
  const stampsOnly = isStampsOnly(card);

  const rewards = Array.isArray(card.rewards) ? card.rewards : [];
  const rawRewardParam = searchParams.get("reward");
  const parsedRewardIndex = rawRewardParam !== null ? Number(rawRewardParam) : 0;
  const activeRewardIndex =
    isQuantity &&
    rewards.length > 0 &&
    Number.isInteger(parsedRewardIndex) &&
    parsedRewardIndex >= 0 &&
    parsedRewardIndex < rewards.length
      ? parsedRewardIndex
      : 0;
  const activeReward =
    isQuantity && rewards.length > 0 ? rewards[activeRewardIndex] : null;

  const stampsEarned = isQuantity && activeReward?.progress
    ? toNonNegativeNumber(activeReward.progress.current_progress, 0)
    : toNonNegativeNumber(card.stamps_earned, 0);
  const stampsRequired = isQuantity
    ? toPositiveNumber(activeReward?.stamps_required)
    : getStampsTarget(card);

  const quantityRemaining =
    isQuantity &&
    activeReward?.progress &&
    activeReward.progress.remaining !== null &&
    activeReward.progress.remaining !== undefined &&
    Number.isFinite(Number(activeReward.progress.remaining))
      ? Math.max(0, Number(activeReward.progress.remaining))
      : null;

  const quantityEarnedLabel =
    isQuantity && activeReward?.progress
      ? getRewardsEarnedLabel(activeReward.progress.rewards_earned)
      : null;

  const primaryReward = getPrimaryReward(card);
  const minSpendText = getPurchaseMinSpendText(card);

  let helperLine = minSpendText;
  if (isQuantity) {
    if (activeReward) {
      const productName = activeReward.product_name
        ? String(activeReward.product_name).trim()
        : "";
      const qtyTarget = toPositiveNumber(activeReward.stamps_required);
      if (productName && qtyTarget) {
        const base = `Buy ${formatCleanNumber(qtyTarget)} x ${productName} per reward`;
        helperLine =
          quantityRemaining !== null
            ? `${base} · ${formatCleanNumber(quantityRemaining)} to go · ${QUANTITY_REPEATS_TEXT}`
            : `${base} · ${QUANTITY_REPEATS_TEXT}`;
      } else {
        helperLine = `${getQuantityRewardLine(activeReward)} · ${QUANTITY_REPEATS_TEXT}`;
      }
    } else {
      helperLine = QUANTITY_REPEATS_TEXT;
    }
  }

  // Build other cards/products from this same business ONLY if they exist
  const otherBusinessCards = [];
  if (isQuantity && rewards.length > 1) {
    rewards.forEach((item, idx) => {
      if (idx !== activeRewardIndex) {
        otherBusinessCards.push({
          key: `${card.id}-${item?.id ?? idx}`,
          card,
          rewardItem: item,
          to: `/wallet/${card.id}?reward=${idx}`,
        });
      }
    });
  }
  if (business.id && walletCards.length > 0) {
    walletCards.forEach((otherCard) => {
      if (otherCard.id === card.id || otherCard.business?.id !== business.id) {
        return;
      }
      if (
        otherCard.earning_method === "quantity" &&
        Array.isArray(otherCard.rewards) &&
        otherCard.rewards.length > 0
      ) {
        otherCard.rewards.forEach((item, idx) => {
          otherBusinessCards.push({
            key: `${otherCard.id}-${item?.id ?? idx}`,
            card: otherCard,
            rewardItem: item,
            to:
              otherCard.rewards.length > 1
                ? `/wallet/${otherCard.id}?reward=${idx}`
                : `/wallet/${otherCard.id}`,
          });
        });
      } else {
        otherBusinessCards.push({
          key: String(otherCard.id),
          card: otherCard,
          rewardItem: null,
          to: `/wallet/${otherCard.id}`,
        });
      }
    });
  }

  // Streak details
  const currentStreak = Number(streak.current_streak ?? card.current_streak ?? 0);
  const longestStreak = Number(streak.longest_streak ?? card.longest_streak ?? 0);
  const streakActive = Boolean(streak.streak_active ?? card.streak_active);
  const showCurrentStreak = streakActive && currentStreak >= 2;
  const showLongestStreak = longestStreak > 0;
  const hasStreakSection = showCurrentStreak || showLongestStreak;

  // Stamp progress value text ("X of Y stamps" when active, "Completed" when completed)
  const valueText = isCompleted ? "Completed" : undefined;

  // Reward info for Reward Details card (focused reward for quantity, primary reward for visit/purchase)
  const effectiveReward = isQuantity && activeReward ? activeReward : primaryReward;
  const rewardTitle = effectiveReward?.title || "Loyalty Reward";
  const rewardDesc = effectiveReward?.description;
  const rewardValueText = getRewardValueText(effectiveReward);
  const validityText = !stampsOnly
    ? getVoucherValidityText(
        effectiveReward?.voucher_validity_days,
        "upon completion"
      )
    : null;

  return (
    <div className="space-y-6 max-w-2xl mx-auto">
      {/* Back Button to Wallet */}
      <div>
        <BackButton to="/wallet" iconOnly />
      </div>

      {/* Header: Business & Program Name + Status Tag */}
      <Card padding="p-5 sm:p-6">
        <div className="flex items-start justify-between gap-4">
          <div className="min-w-0">
            {business.slug ? (
              <Link
                to={`/businesses/${business.slug}`}
                className="font-display text-xl sm:text-2xl font-bold text-brand-900 hover:text-brand-800 transition block truncate"
              >
                {business.name || "Business"}
              </Link>
            ) : (
              <h1 className="font-display text-xl sm:text-2xl font-bold text-brand-900 truncate">
                {business.name || "Business"}
              </h1>
            )}

            <p className="text-sm font-medium text-ink-soft mt-1">
              {program.name || "Loyalty Program"}
              {isQuantity && activeReward?.product_name
                ? ` · ${activeReward.product_name}`
                : ""}
            </p>
          </div>

          <div className="flex items-center gap-2 shrink-0 flex-wrap justify-end">
            {isSuspended && (
              <Tag variant="amber" className="text-xs">
                Paused
              </Tag>
            )}
            {stampsOnly && (
              <Tag variant="cream" className="text-xs">
                {STAMPS_ONLY_TAG}
              </Tag>
            )}
            {quantityEarnedLabel && (
              <Tag variant="green" className="text-xs">
                {quantityEarnedLabel}
              </Tag>
            )}
            <Tag variant="cream" className="capitalize text-xs">
              {earningMethod}
            </Tag>
            {isCompleted ? (
              <Tag variant="cream" className="text-xs">
                Completed
              </Tag>
            ) : (
              <Tag variant="green" className="text-xs">
                Active
              </Tag>
            )}
          </div>
        </div>

        {/* Uniform Stamp Progress Bar */}
        <div className="mt-6">
          {stampsRequired ? (
            <StampProgress
              stamps={isCompleted ? stampsRequired : stampsEarned}
              total={stampsRequired}
              valueText={
                valueText ??
                `${formatCleanNumber(stampsEarned)} of ${formatCleanNumber(
                  stampsRequired
                )} stamps`
              }
              className="text-sm sm:text-base"
            />
          ) : (
            <p className="text-base font-bold text-brand-900">
              {getStampsCollectedText(
                isQuantity && activeReward?.progress
                  ? activeReward.progress.total_awarded ?? stampsEarned
                  : stampsEarned
              )}
            </p>
          )}

          {helperLine && (
            <p className="mt-2 text-xs sm:text-sm text-ink-soft">
              {helperLine}
            </p>
          )}
        </div>

        {/* Visual Stamp Grid (consistent across visit, purchase, and quantity when target <= 20) */}
        {stampsRequired && stampsRequired <= 20 && (
          <div className="mt-6 pt-6 border-t border-blush-100">
            <StampGrid
              stampsEarned={stampsEarned}
              stampsRequired={stampsRequired}
              isCompleted={isCompleted}
            />
          </div>
        )}
      </Card>

      {/* Reward / Program Rules Card */}
      <Card padding="p-5 sm:p-6">
        <div className="flex items-center justify-between gap-2 mb-3 flex-wrap">
          <div className="flex items-center gap-2 text-brand-800">
            <FontAwesomeIcon icon={faGift} className="text-base" aria-hidden="true" />
            <h2 className="font-display text-base sm:text-lg font-bold text-brand-900">
              Reward Details
            </h2>
          </div>
          {stampsOnly && (
            <Tag variant="cream" className="text-xs">
              {STAMPS_ONLY_TAG}
            </Tag>
          )}
        </div>

        {stampsOnly ? (
          <div className="rounded-lg bg-blush-50 p-4 border border-blush-200">
            <p className="text-sm text-ink-soft leading-relaxed">
              {STAMPS_ONLY_MESSAGE}
            </p>
          </div>
        ) : (
          <div className="rounded-lg bg-blush-50 p-4 border border-blush-200">
            <div className="flex items-start justify-between gap-2 flex-wrap">
              <h3 className="font-display text-base font-bold text-brand-900">
                {rewardTitle}
              </h3>
              {rewardValueText && (
                <span className="text-xs font-semibold text-brand-800 shrink-0">
                  {rewardValueText}
                </span>
              )}
            </div>
            {isQuantity && activeReward?.product_name && (
              <p className="mt-0.5 text-xs font-medium text-ink-soft">
                Product: {activeReward.product_name}
              </p>
            )}
            {rewardDesc && (
              <p className="mt-1 text-sm text-ink-soft leading-relaxed">
                {rewardDesc}
              </p>
            )}

            {validityText && (
              <div className="mt-3 pt-3 border-t border-blush-200/80 flex items-center gap-2 text-xs font-semibold text-brand-900">
                <FontAwesomeIcon
                  icon={faClock}
                  className="text-brand-800"
                  aria-hidden="true"
                />
                <span>{validityText}</span>
              </div>
            )}
          </div>
        )}
      </Card>

      {/* Streak Information (shown only when applicable) */}
      {hasStreakSection && (
        <Card padding="p-5 sm:p-6">
          <div className="flex items-center gap-2 text-brand-800 mb-2">
            <FontAwesomeIcon icon={faFire} className="text-base" aria-hidden="true" />
            <h2 className="font-display text-base sm:text-lg font-bold text-brand-900">
              Visit Streak
            </h2>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-3">
            {showCurrentStreak && (
              <div className="rounded-lg bg-blush-50 p-3 border border-blush-200">
                <span className="text-xs text-ink-soft font-medium">Current streak</span>
                <p className="text-lg font-display font-bold text-brand-900 mt-0.5">
                  {currentStreak} days
                </p>
              </div>
            )}
            {showLongestStreak && (
              <div className="rounded-lg bg-blush-50 p-3 border border-blush-200">
                <span className="text-xs text-ink-soft font-medium">Longest streak</span>
                <p className="text-lg font-display font-bold text-brand-900 mt-0.5">
                  {longestStreak} days
                </p>
              </div>
            )}
          </div>

          <p className="mt-3 text-xs text-ink-soft leading-normal">
            Visit on consecutive days to build a streak. Streaks are just a bonus, stamps earn the reward.
          </p>
        </Card>
      )}

      {/* Recent Visits at This Business */}
      <Card padding="p-5 sm:p-6">
        <h2 className="font-display text-base sm:text-lg font-bold text-brand-900 mb-4">
          Recent visits at this business
        </h2>

        {visits.length === 0 ? (
          <EmptyState
            title="No visits yet"
            description="Visits at this business will appear here as your card gets scanned."
            className="py-8"
          />
        ) : (
          <div className="divide-y divide-blush-100">
            {visits.map((visit) => {
              const isSuccess = visit.result === "successful" || visit.status === "successful";
              const formattedDate = formatPlainDate(visit.date);
              const formattedTime = formatPlainTime(visit.time);
              const stampsAwarded = visit.stamps_awarded;

              return (
                <div
                  key={visit.id}
                  className="py-3.5 first:pt-0 last:pb-0 flex items-center justify-between gap-3 flex-wrap"
                >
                  <div>
                    <p className="text-sm font-semibold text-brand-900">
                      {formattedDate}
                    </p>
                    {formattedTime && (
                      <p className="text-xs text-ink-soft mt-0.5">
                        {formattedTime}
                      </p>
                    )}
                  </div>

                  <div className="flex items-center gap-2">
                    {isSuccess ? (
                      <div className="flex items-center gap-2">
                        <Tag variant="green" className="text-xs">
                          Stamp added
                        </Tag>
                        {stampsAwarded && (
                          <span className="text-xs font-bold text-brand-900">
                            +{stampsAwarded}
                          </span>
                        )}
                      </div>
                    ) : (
                      <div className="flex items-center gap-2 text-right">
                        <Tag variant="red" className="text-xs">
                          Not counted
                        </Tag>
                        {visit.rejection_reason && (
                          <span className="text-xs text-brand-900 font-medium max-w-[180px] sm:max-w-none truncate">
                            {visit.rejection_reason}
                          </span>
                        )}
                      </div>
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        )}
      </Card>

      {/* Other cards from this business (rendered ONLY if any exist) */}
      {otherBusinessCards.length > 0 && (
        <section aria-labelledby="other-cards-heading" className="space-y-3 pt-2">
          <h2
            id="other-cards-heading"
            className="font-display text-base sm:text-lg font-bold text-brand-900"
          >
            Other cards from this business
          </h2>
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            {otherBusinessCards.map((entry) => (
              <WalletCard
                key={entry.key}
                card={entry.card}
                rewardItem={entry.rewardItem}
                to={entry.to}
              />
            ))}
          </div>
        </section>
      )}
    </div>
  );
};

export default CardDetail;
