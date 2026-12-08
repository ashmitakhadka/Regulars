/**
 * Reusable StampProgress component for customer loyalty cards and programs.
 * Formatted with Regulars design tokens: blush track, brand-800 bar, and semantic typography.
 * Supports backward-compatible optional valueText and size ("md" | "sm") overrides.
 */
export const StampProgress = ({
  stamps = 0,
  total = 10,
  label = "Stamps collected",
  valueText,
  size = "md",
  className = "",
}) => {
  const safeStamps = Math.max(0, Number(stamps) || 0);
  const safeTotal = Math.max(1, Number(total) || 1);
  const percentage = Math.min(100, (safeStamps / safeTotal) * 100);

  const displayValue = valueText ?? `${safeStamps} of ${safeTotal} stamps`;
  const isSmall = size === "sm";

  return (
    <div className={`w-full ${className}`.trim()}>
      <div
        className={`flex items-center ${
          label ? "justify-between" : "justify-end"
        } ${
          isSmall ? "text-xs mb-1" : "text-xs sm:text-sm mb-1.5"
        } font-semibold text-ink-soft gap-2`}
      >
        {label ? <span className="truncate">{label}</span> : null}
        <span className="text-brand-900 font-bold shrink-0">
          {displayValue}
        </span>
      </div>

      <div
        className={`${
          isSmall ? "h-2" : "h-2.5"
        } w-full overflow-hidden rounded-full bg-blush-100`}
      >
        <div
          className="h-full rounded-full bg-brand-800 transition-all duration-300"
          style={{ width: `${percentage}%` }}
          role="progressbar"
          aria-valuenow={safeStamps}
          aria-valuemin={0}
          aria-valuemax={safeTotal}
          aria-label={displayValue}
        />
      </div>
    </div>
  );
};

export default StampProgress;
