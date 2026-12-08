import { useState, useEffect } from "react";
import { useParams, Link, useNavigate } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
  faGift,
  faArrowLeft,
  faCheckCircle,
  faCalendarDays,
  faCircleInfo,
} from "@fortawesome/free-solid-svg-icons";
import { businessService } from "../../services/customer/businessService";
import { useJoinProgram } from "../../hooks/useJoinProgram";
import { Card } from "../../components/ui/Card";
import { Tag } from "../../components/ui/Tag";
import { Button } from "../../components/ui/Button";
import { Spinner } from "../../components/ui/Spinner";
import { EmptyState } from "../../components/ui/EmptyState";
import { ErrorState } from "../../components/ui/ErrorState";
import { BackButton } from "../../components/ui/BackButton";
import { StampProgress } from "../../components/customer/StampProgress";
import { RewardProgressList } from "../../components/customer/RewardProgressList";
import {
  QUANTITY_REPEATS_TEXT,
  STAMPS_ONLY_MESSAGE,
  STAMPS_ONLY_TAG,
  formatCleanNumber,
  getEarningMethod,
  getPrimaryReward,
  getProgramRuleSummary,
  getPurchaseMinSpendText,
  getRewardValueText,
  getStampsCollectedText,
  getStampsTarget,
  getVoucherValidityText,
  isStampsOnly,
  toNonNegativeNumber,
} from "../../lib/programText";

export const ProgramDetail = () => {
  const { slug, id } = useParams();
  const navigate = useNavigate();

  const [program, setProgram] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [notFound, setNotFound] = useState(false);

  const { join, isJoining, getError } = useJoinProgram();

  const fetchProgram = async () => {
    setLoading(true);
    setError(null);
    setNotFound(false);

    try {
      const response = await businessService.getProgram(id);
      if (response.success && response.data) {
        const data = response.data;

        // URL safety check: ensure the program belongs to the business slug in the URL
        if (data.business_slug && data.business_slug !== slug) {
          setNotFound(true);
          return;
        }

        setProgram(data);
      } else {
        setNotFound(true);
      }
    } catch (err) {
      if (err.response?.status === 404) {
        setNotFound(true);
      } else {
        setError(
          err.response?.data?.message || "Failed to load program details. Please try again."
        );
      }
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    fetchProgram();
  }, [slug, id]);

  const handleJoin = async () => {
    if (!program?.id) return;
    const res = await join(program.id);
    if (!res || !res.success) return;

    // Update state to show Joined and progress immediately without a full reload
    setProgram((prev) => {
      if (!prev) return prev;
      const joinedCard = res.card || {};
      return {
        ...prev,
        already_joined: true,
        card_id: joinedCard.id ?? prev.card_id,
        earning_method: joinedCard.earning_method ?? prev.earning_method,
        stamps_required:
          joinedCard.stamps_required !== undefined
            ? joinedCard.stamps_required
            : prev.stamps_required,
        threshold:
          joinedCard.threshold !== undefined
            ? joinedCard.threshold
            : prev.threshold,
        issues_voucher:
          joinedCard.issues_voucher !== undefined
            ? joinedCard.issues_voucher
            : prev.issues_voucher,
        rewards: Array.isArray(joinedCard.rewards)
          ? joinedCard.rewards
          : prev.rewards,
        my_card: {
          ...joinedCard,
          card_id: joinedCard.id ?? joinedCard.card_id,
        },
      };
    });

    navigate(`/wallet/${res.card.id}`);
  };

  if (loading) {
    return (
      <div className="flex min-h-[350px] items-center justify-center py-16">
        <Spinner size="lg" className="text-brand-800" />
      </div>
    );
  }

  if (notFound) {
    return (
      <EmptyState
        icon={faCircleInfo}
        title="Program not found"
        description="This loyalty program does not exist, is currently inactive, or does not belong to this business."
        action={
          <Button to={`/businesses/${slug}`} variant="primary" size="md">
            Back to business
          </Button>
        }
      />
    );
  }

  if (error) {
    return (
      <ErrorState
        title="Could not load program"
        message={error}
        onRetry={fetchProgram}
        action={
          <Button to={`/businesses/${slug}`} variant="outline" size="sm">
            Back to business
          </Button>
        }
      />
    );
  }

  const isJoined = Boolean(program?.already_joined || program?.joined || program?.my_card);
  const myCard = program?.my_card;
  const cardId = myCard?.card_id || myCard?.id || program?.card_id;

  // When a card exists, rely on the card's versioned fields first (server-pinned)
  const effectiveSource = myCard ? { ...program, ...myCard } : program;
  const earningMethod = getEarningMethod(effectiveSource);
  const isQuantity = earningMethod === "quantity";
  const stampsOnly = isStampsOnly(effectiveSource);

  const stampsEarned = toNonNegativeNumber(myCard?.stamps_earned, 0);
  const stampsRequired = getStampsTarget(effectiveSource);
  const rewards = Array.isArray(effectiveSource?.rewards)
    ? effectiveSource.rewards
    : [];
  const primaryReward = getPrimaryReward(effectiveSource);
  const rewardTitle = primaryReward?.title || "Loyalty Reward";
  const rewardDesc = primaryReward?.description;
  const rewardValueText = !stampsOnly
    ? getRewardValueText(primaryReward)
    : null;
  const validityText = !stampsOnly
    ? getVoucherValidityText(
        primaryReward?.voucher_validity_days,
        "after completion"
      )
    : null;
  const minSpendText = getPurchaseMinSpendText(effectiveSource);
  const ruleSummary = getProgramRuleSummary(effectiveSource);

  return (
    <div className="space-y-6">
      {/* Back Button */}
      <div>
        <BackButton to={`/businesses/${slug}`} iconOnly />
      </div>

      {/* Program Header Card */}
      <Card padding="p-5 sm:p-6" className="border-none">
        <div className="flex flex-col sm:flex-row items-start justify-between gap-4">
          <div className="min-w-0">
            <div className="flex items-center gap-2.5 flex-wrap">
              <h1 className="font-display text-2xl sm:text-[28px] font-bold text-brand-900">
                {program?.name}
              </h1>
              {isJoined ? (
                <Tag variant="green" className="text-xs px-2.5 py-0.5">Joined</Tag>
              ) : (
                <Tag variant="cream" className="text-xs px-2.5 py-0.5">Available</Tag>
              )}
              {stampsOnly && (
                <Tag variant="cream" className="text-xs px-2.5 py-0.5">
                  {STAMPS_ONLY_TAG}
                </Tag>
              )}
              <Tag variant="cream" className="capitalize text-xs px-2.5 py-0.5">
                {earningMethod}
              </Tag>
            </div>

            <p className="text-sm font-medium text-ink-soft mt-1.5">
              Offered by{" "}
              <Link
                to={`/businesses/${slug}`}
                className="text-brand-800 hover:underline"
              >
                {program?.business_name}
              </Link>
            </p>

            {program?.description && (
              <p className="text-sm text-ink-soft leading-relaxed mt-2.5">
                {program.description}
              </p>
            )}
          </div>
        </div>
      </Card>

      {/* Membership & Stamp Progress Card */}
      <Card padding="p-5 sm:p-6" className="border-none">
        <div className="flex items-center justify-between mb-3.5">
          <h2 className="font-display text-lg sm:text-xl font-bold text-brand-900">
            Card Progress
          </h2>
          {isJoined && myCard?.status && (
            <Tag variant="green" className="capitalize text-xs px-2.5 py-0.5">
              {myCard.status}
            </Tag>
          )}
        </div>

        {isJoined && myCard ? (
          <div className="space-y-4">
            {isQuantity ? (
              <>
                {rewards.length > 0 ? (
                  <RewardProgressList
                    rewards={rewards}
                    variant="full"
                    showValue={!stampsOnly}
                  />
                ) : (
                  <p className="text-base font-bold text-brand-900">
                    {getStampsCollectedText(stampsEarned)}
                  </p>
                )}
                <p className="text-xs text-ink-soft">{QUANTITY_REPEATS_TEXT}</p>
              </>
            ) : stampsRequired ? (
              <StampProgress
                stamps={
                  myCard.status === "completed" ? stampsRequired : stampsEarned
                }
                total={stampsRequired}
                label="Current Progress"
                valueText={
                  myCard.status === "completed"
                    ? "Completed"
                    : `${formatCleanNumber(stampsEarned)} of ${formatCleanNumber(
                        stampsRequired
                      )} stamps`
                }
              />
            ) : (
              <p className="text-base font-bold text-brand-900">
                {getStampsCollectedText(stampsEarned)}
              </p>
            )}

            {minSpendText && (
              <p className="text-xs sm:text-sm text-ink-soft">{minSpendText}</p>
            )}

            <div className="pt-2">
              <Button
                to={cardId ? `/wallet/${cardId}` : "/wallet"}
                variant="primary"
                size="md"
                className="w-full sm:w-auto min-h-[44px]"
              >
                View my card in wallet
              </Button>
            </div>
          </div>
        ) : (
          <div className="rounded-lg bg-blush-50 p-4 sm:p-5 border border-blush-200 space-y-3">
            <p className="text-sm text-ink-soft leading-relaxed">
              {stampsOnly
                ? "You haven't joined this loyalty program yet. Join now to get your digital stamp card and start collecting stamps."
                : "You haven't joined this loyalty program yet. Join now to get your digital stamp card and start collecting stamps."}
            </p>
            <div className="pt-1">
              <Button
                variant="primary"
                size="md"
                loading={isJoining(program?.id)}
                disabled={isJoining(program?.id)}
                onClick={handleJoin}
                className="w-full sm:w-auto min-h-[44px]"
              >
                Join and get card
              </Button>
              {getError(program?.id) && (
                <p className="text-xs sm:text-sm text-brand-900 font-medium mt-2" role="alert">
                  {getError(program?.id)}
                </p>
              )}
            </div>
          </div>
        )}
      </Card>

      {/* Reward Details Card */}
      <Card padding="p-5 sm:p-6" className="border-none">
        <div className="flex items-center justify-between gap-2 mb-3.5 flex-wrap">
          <h2 className="font-display text-lg sm:text-xl font-bold text-brand-900 flex items-center gap-2">
            <FontAwesomeIcon icon={faGift} className="text-brand-800" aria-hidden="true" />
            <span>Reward Details</span>
          </h2>
          {stampsOnly && (
            <Tag variant="cream" className="text-xs px-2.5 py-0.5">
              {STAMPS_ONLY_TAG}
            </Tag>
          )}
        </div>

        <div className="space-y-3.5">
          {stampsOnly ? (
            <div className="rounded-lg bg-blush-50 p-4 border border-blush-200 space-y-2">
              <p className="text-sm font-medium text-brand-900 leading-relaxed">
                {STAMPS_ONLY_MESSAGE}
              </p>
              {isQuantity && rewards.length > 0 && (
                <RewardProgressList rewards={rewards} variant="full" />
              )}
            </div>
          ) : isQuantity && rewards.length > 0 ? (
            <div className="space-y-3">
              {rewards.map((item, idx) => {
                const itemValueText = getRewardValueText(item);
                const itemValidity = getVoucherValidityText(
                  item?.voucher_validity_days,
                  "after completion"
                );
                return (
                  <div
                    key={item?.id ?? `${item?.title ?? "reward"}-${idx}`}
                    className="rounded-lg bg-blush-50 p-4 border border-blush-200"
                  >
                    <div className="flex items-start justify-between gap-2 flex-wrap">
                      <h3 className="font-display text-base font-bold text-brand-900">
                        {item?.title || "Product Reward"}
                      </h3>
                      {itemValueText && (
                        <span className="text-xs font-semibold text-brand-800 shrink-0">
                          {itemValueText}
                        </span>
                      )}
                    </div>
                    {item?.description && (
                      <p className="mt-1 text-sm text-ink-soft leading-relaxed">
                        {item.description}
                      </p>
                    )}
                    {itemValidity && (
                      <p className="mt-2 text-xs font-semibold text-brand-900 flex items-center gap-1.5">
                        <FontAwesomeIcon
                          icon={faCalendarDays}
                          className="text-brand-800"
                          aria-hidden="true"
                        />
                        <span>{itemValidity}</span>
                      </p>
                    )}
                  </div>
                );
              })}
            </div>
          ) : (
            <div className="rounded-lg bg-blush-50 p-4 border border-blush-200">
              <div className="flex items-start justify-between gap-2 flex-wrap">
                <h3 className="font-display text-base font-bold text-brand-900 mb-1">
                  {rewardTitle}
                </h3>
                {rewardValueText && (
                  <span className="text-xs font-semibold text-brand-800 shrink-0">
                    {rewardValueText}
                  </span>
                )}
              </div>
              {rewardDesc && (
                <p className="text-sm text-ink-soft leading-relaxed">
                  {rewardDesc}
                </p>
              )}
            </div>
          )}

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs sm:text-sm">
            <div className="rounded-lg bg-white border border-blush-200 p-3 flex items-start gap-2.5">
              <FontAwesomeIcon icon={faCheckCircle} className="text-emerald-700 text-sm shrink-0 mt-0.5" aria-hidden="true" />
              <div>
                <span className="font-semibold text-ink-soft block text-xs">Earning Rule</span>
                <span className="font-bold text-brand-900 text-sm block">
                  {ruleSummary}
                </span>
                {minSpendText && (
                  <span className="text-xs text-ink-soft block mt-0.5">
                    {minSpendText}
                  </span>
                )}
              </div>
            </div>

            {validityText && (
              <div className="rounded-lg bg-white border border-blush-200 p-3 flex items-start gap-2.5">
                <FontAwesomeIcon icon={faCalendarDays} className="text-brand-800 text-sm shrink-0 mt-0.5" aria-hidden="true" />
                <div>
                  <span className="font-semibold text-ink-soft block text-xs">Voucher Validity</span>
                  <span className="font-bold text-brand-900 text-sm">
                    {validityText}
                  </span>
                </div>
              </div>
            )}
          </div>
        </div>
      </Card>
    </div>
  );
};

export default ProgramDetail;
