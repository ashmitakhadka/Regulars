import { Tag } from "../ui/Tag";
import { StampProgress } from "./StampProgress";
import {
  formatCleanNumber,
  getQuantityRewardLine,
  getRewardsEarnedLabel,
  getRewardValueText,
  getStampsCollectedText,
  toNonNegativeNumber,
  toPositiveNumber,
} from "../../lib/programText";

/**
 * Reusable per-reward progress list for quantity loyalty programs.
 * Supports "compact" (wallet cards: max 2 products + "+N more") and
 * "full" (card detail and program pages) variants.
 *
 * Strictly renders server-supplied progress numbers without computing targets
 * or modulo arithmetic in the browser.
 */
export const RewardProgressList = ({
  rewards = [],
  variant = "full",
  showValue = false,
  className = "",
}) => {
  const list = Array.isArray(rewards) ? rewards : [];
  if (list.length === 0) return null;

  const isCompact = variant === "compact";
  const visibleRewards = isCompact ? list.slice(0, 2) : list;
  const hiddenCount = isCompact ? Math.max(0, list.length - 2) : 0;

  return (
    <div className={`space-y-2.5 ${className}`.trim()}>
      {visibleRewards.map((reward, index) => {
        const line = getQuantityRewardLine(reward);
        const valueText = showValue ? getRewardValueText(reward) : null;
        const progress =
          reward?.progress && typeof reward.progress === "object"
            ? reward.progress
            : null;
        const target = toPositiveNumber(reward?.stamps_required);
        const currentProgress = progress
          ? toNonNegativeNumber(progress.current_progress, 0)
          : null;
        const remaining =
          progress &&
          progress.remaining !== null &&
          progress.remaining !== undefined &&
          Number.isFinite(Number(progress.remaining))
            ? Math.max(0, Number(progress.remaining))
            : null;
        const earnedLabel = progress
          ? getRewardsEarnedLabel(progress.rewards_earned)
          : null;

        return (
          <div
            key={reward?.id ?? `${reward?.product_name ?? "reward"}-${index}`}
            className={
              isCompact
                ? "rounded-lg bg-blush-50/80 px-2.5 py-2"
                : "rounded-lg bg-blush-50 p-3 border border-blush-200"
            }
          >
            <div className="flex items-start justify-between gap-2 flex-wrap">
              <p
                className={`${
                  isCompact ? "text-xs" : "text-xs sm:text-sm"
                } font-semibold text-brand-900 leading-snug`}
              >
                {line}
              </p>
              {valueText && (
                <span className="text-xs font-medium text-brand-800 shrink-0">
                  {valueText}
                </span>
              )}
            </div>

            {!isCompact && reward?.description && (
              <p className="text-xs text-ink-soft mt-1 leading-relaxed">
                {reward.description}
              </p>
            )}

            {progress && (
              <div className="mt-2">
                {target ? (
                  <StampProgress
                    size="sm"
                    stamps={currentProgress}
                    total={target}
                    label=""
                    valueText={`${formatCleanNumber(
                      currentProgress
                    )} of ${formatCleanNumber(target)}`}
                  />
                ) : (
                  <p className="text-xs font-semibold text-brand-900">
                    {getStampsCollectedText(
                      progress.total_awarded ?? currentProgress
                    )}
                  </p>
                )}

                {(remaining !== null || earnedLabel) && (
                  <div className="mt-1.5 flex items-center justify-between gap-2 flex-wrap">
                    {remaining !== null ? (
                      <span className="text-xs text-ink-soft">
                        {formatCleanNumber(remaining)} to go
                      </span>
                    ) : (
                      <span />
                    )}
                    {earnedLabel && (
                      <Tag variant="green" className="text-xs">
                        {earnedLabel}
                      </Tag>
                    )}
                  </div>
                )}
              </div>
            )}
          </div>
        );
      })}

      {hiddenCount > 0 && (
        <p className="text-xs font-medium text-ink-soft pl-1">
          +{hiddenCount} more
        </p>
      )}
    </div>
  );
};

export default RewardProgressList;
