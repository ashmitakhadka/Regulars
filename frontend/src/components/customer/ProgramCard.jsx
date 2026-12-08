import { Link } from "react-router-dom";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faGift } from "@fortawesome/free-solid-svg-icons";
import { Card } from "../ui/Card";
import { Tag } from "../ui/Tag";
import { Button } from "../ui/Button";
import { RewardProgressList } from "./RewardProgressList";
import {
  STAMPS_ONLY_MESSAGE,
  STAMPS_ONLY_TAG,
  getEarningMethod,
  getPrimaryReward,
  getProgramRuleSummary,
  getPurchaseMinSpendText,
  getRewardValueText,
  isStampsOnly,
} from "../../lib/programText";

/**
 * Reusable ProgramCard for loyalty program listings on shop detail pages.
 * Displays program rules across visit, purchase, and quantity methods,
 * reward description / value, stamps-only indicator, and membership status.
 */
export const ProgramCard = ({
  program,
  businessSlug,
  onJoin,
  isJoining = false,
  joinError = null,
}) => {
  const isJoined = Boolean(
    program.already_joined || program.joined || program.is_joined
  );
  const cardId = program.card_id || program.card?.id;

  const earningMethod = getEarningMethod(program);
  const isQuantity = earningMethod === "quantity";
  const stampsOnly = isStampsOnly(program);

  const rewards = Array.isArray(program.rewards) ? program.rewards : [];
  const primaryReward = getPrimaryReward(program);
  const rewardDesc = primaryReward?.description;
  const rewardValueText = !stampsOnly
    ? getRewardValueText(primaryReward)
    : null;
  const minSpendText = getPurchaseMinSpendText(program);
  const ruleText = getProgramRuleSummary(program);

  const detailPath = businessSlug
    ? `/businesses/${businessSlug}/programs/${program.id}`
    : null;

  return (
    <Card padding="p-5 sm:p-6" className="flex flex-col justify-between border-none transition-all">
      <div>
        {/* Header: Name & Status */}
        <div className="flex items-start justify-between gap-3 mb-2">
          <div className="min-w-0">
            <h3 className="font-display text-base sm:text-lg font-semibold text-brand-900">
              {detailPath ? (
                <Link
                  to={detailPath}
                  className="hover:text-brand-800 transition focus-visible:outline-none focus-visible:underline"
                >
                  {program.name}
                </Link>
              ) : (
                program.name
              )}
            </h3>
            {program.description && (
              <p className="text-sm text-ink-soft mt-1.5 leading-relaxed">
                {program.description}
              </p>
            )}
          </div>

          <div className="flex items-center gap-1.5 shrink-0 flex-wrap justify-end">
            {stampsOnly && (
              <Tag variant="cream" className="text-xs px-2.5 py-0.5">
                {STAMPS_ONLY_TAG}
              </Tag>
            )}
            <Tag variant="cream" className="capitalize text-xs px-2.5 py-0.5">
              {earningMethod}
            </Tag>
            {isJoined && (
              <Tag variant="green" className="text-xs px-2.5 py-0.5">
                Joined
              </Tag>
            )}
          </div>
        </div>

        {/* Reward & Stamp Rule Highlight */}
        {isQuantity && rewards.length > 0 ? (
          <div className="mt-4 space-y-2">
            <RewardProgressList
              rewards={rewards}
              variant="full"
              showValue={!stampsOnly}
            />
            {stampsOnly && (
              <p className="text-xs text-ink-soft leading-normal">
                {STAMPS_ONLY_MESSAGE}
              </p>
            )}
          </div>
        ) : (
          <div className="mt-4 rounded-lg bg-blush-50 p-3.5 border border-blush-200">
            <div className="flex items-start justify-between gap-2 flex-wrap">
              <div className="flex items-center gap-2 text-sm font-semibold text-brand-900 min-w-0">
                <FontAwesomeIcon
                  icon={faGift}
                  className="text-brand-800 shrink-0 text-sm"
                  aria-hidden="true"
                />
                <span>{ruleText}</span>
              </div>
              {rewardValueText && (
                <span className="text-xs font-semibold text-brand-800 shrink-0">
                  {rewardValueText}
                </span>
              )}
            </div>
            {minSpendText && (
              <p className="text-xs sm:text-sm text-ink-soft leading-normal pl-6 mt-1">
                {minSpendText}
              </p>
            )}
            {!stampsOnly && rewardDesc && (
              <p className="text-xs sm:text-sm text-ink-soft leading-normal pl-6 mt-1">
                {rewardDesc}
              </p>
            )}
            {stampsOnly && (
              <p className="text-xs sm:text-sm text-ink-soft leading-normal pl-6 mt-1">
                {STAMPS_ONLY_MESSAGE}
              </p>
            )}
          </div>
        )}
      </div>

      {/* Footer Actions */}
      <div className="mt-4 pt-3 border-t border-blush-100 flex items-center justify-between gap-3 flex-wrap">
        {isJoined ? (
          <Button
            to={cardId ? `/wallet/${cardId}` : "/wallet"}
            variant="outline"
            size="sm"
            className="w-full sm:w-auto text-xs sm:text-sm min-h-[44px]"
          >
            View my card
          </Button>
        ) : onJoin ? (
          <div className="w-full sm:w-auto flex flex-col gap-1.5">
            <Button
              variant="primary"
              size="sm"
              loading={isJoining}
              disabled={isJoining}
              onClick={() => onJoin(program.id)}
              className="w-full sm:w-auto text-xs sm:text-sm min-h-[44px]"
            >
              Join and get card
            </Button>
            {joinError && (
              <p className="text-xs text-brand-900 font-medium" role="alert">
                {joinError}
              </p>
            )}
          </div>
        ) : (
          <span className="text-xs sm:text-sm text-ink-soft font-medium">
            Available at this shop
          </span>
        )}

        {detailPath && (
          <Link
            to={detailPath}
            className="text-xs sm:text-sm font-semibold text-brand-800 hover:underline inline-flex items-center gap-1 min-h-[44px] py-1.5"
          >
            Details &rarr;
          </Link>
        )}
      </div>
    </Card>
  );
};

export default ProgramCard;
