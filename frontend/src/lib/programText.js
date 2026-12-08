/**
 * Shared null-safe formatting and wording helpers for customer loyalty
 * cards and programs across visit, purchase, and quantity earning methods.
 *
 * Never computes targets, progress, or modulo in the browser — strictly
 * formats server-provided values.
 */

export const STAMPS_ONLY_TAG = "Stamps only";
export const STAMPS_ONLY_MESSAGE =
  "This program collects stamps and does not issue vouchers.";
export const QUANTITY_REPEATS_TEXT =
  "This repeats every time you reach the target.";

export const toPositiveNumber = (value) => {
  if (value === null || value === undefined || value === "") return null;
  const num = Number(value);
  return Number.isFinite(num) && num > 0 ? num : null;
};

export const toNonNegativeNumber = (value, fallback = 0) => {
  if (value === null || value === undefined || value === "") return fallback;
  const num = Number(value);
  return Number.isFinite(num) && num >= 0 ? num : fallback;
};

export const formatCleanNumber = (value) => {
  const num = Number(value);
  if (!Number.isFinite(num)) return "";
  return Number.isInteger(num) ? String(num) : String(Number(num.toFixed(2)));
};

export const getEarningMethod = (item) => {
  const raw =
    typeof item?.earning_method === "string"
      ? item.earning_method.trim().toLowerCase()
      : "";
  if (raw === "purchase" || raw === "quantity" || raw === "visit") {
    return raw;
  }
  return "visit";
};

export const isStampsOnly = (item) => item?.issues_voucher === false;

export const getStampsTarget = (item) => toPositiveNumber(item?.stamps_required);

export const getPrimaryReward = (item) => {
  if (!item) return null;
  const firstFromList =
    Array.isArray(item.rewards) && item.rewards.length > 0
      ? item.rewards[0]
      : null;
  const source = item.reward || firstFromList;

  const title =
    (source?.title && String(source.title).trim()) ||
    (item.reward_title && String(item.reward_title).trim()) ||
    null;

  const description =
    (source?.description && String(source.description).trim()) ||
    (item.reward_description && String(item.reward_description).trim()) ||
    null;

  const reward_type = source?.reward_type ?? item.reward_type ?? null;
  const reward_value = source?.reward_value ?? item.reward_value ?? null;
  const voucher_validity_days = toPositiveNumber(
    source?.voucher_validity_days ?? item.voucher_validity_days
  );

  if (
    !title &&
    !description &&
    !reward_type &&
    reward_value === null &&
    !voucher_validity_days
  ) {
    return null;
  }

  return {
    title,
    description,
    reward_type,
    reward_value,
    voucher_validity_days,
  };
};

/**
 * Show "Worth Rs. X" only when reward_type is "free_item" and reward_value > 0
 * (rounded, no extra decimals), matching voucher pages.
 */
export const getRewardValueText = (reward) => {
  if (!reward || reward.reward_type !== "free_item") return null;
  const num = toPositiveNumber(reward.reward_value);
  if (!num) return null;
  return `Worth Rs. ${Math.round(num)}`;
};

export const getPurchaseMinSpendText = (item) => {
  if (getEarningMethod(item) !== "purchase") return null;
  const minSpend = toPositiveNumber(item?.threshold);
  if (!minSpend) return null;
  return `Spend at least Rs. ${formatCleanNumber(
    minSpend
  )} per purchase to earn a stamp`;
};

export const getStampsCollectedText = (stampsEarned) => {
  const count = toNonNegativeNumber(stampsEarned, 0);
  return `${formatCleanNumber(count)} stamps collected`;
};

export const getQuantityRewardLine = (reward) => {
  const target = toPositiveNumber(reward?.stamps_required);
  const productName = reward?.product_name
    ? String(reward.product_name).trim()
    : "";
  const title = reward?.title ? String(reward.title).trim() : "";

  if (target && productName && title) {
    return `Buy ${formatCleanNumber(target)} x ${productName}, get ${title}`;
  }
  if (target && productName) {
    return `Buy ${formatCleanNumber(target)} x ${productName}`;
  }
  if (productName && title) {
    return `Buy ${productName}, get ${title}`;
  }
  return title || productName || "Product reward";
};

export const getRewardsEarnedLabel = (rewardsEarned) => {
  const count = toNonNegativeNumber(rewardsEarned, 0);
  if (count <= 0) return null;
  return count === 1
    ? "1 reward earned"
    : `${formatCleanNumber(count)} rewards earned`;
};

export const getProgramRuleSummary = (item) => {
  const method = getEarningMethod(item);
  const stampsRequired = getStampsTarget(item);
  const primary = getPrimaryReward(item);
  const rewardLabel = primary?.title;

  if (method === "quantity") {
    const rewards = Array.isArray(item?.rewards) ? item.rewards : [];
    if (rewards.length === 1) {
      return getQuantityRewardLine(rewards[0]);
    }
    if (rewards.length > 1) {
      return `${rewards.length} product rewards available`;
    }
    return rewardLabel || "Collect product stamps for rewards";
  }

  if (stampsRequired) {
    return rewardLabel
      ? `${formatCleanNumber(stampsRequired)} stamps for ${rewardLabel}`
      : `${formatCleanNumber(stampsRequired)} stamps to complete`;
  }

  if (method === "purchase") {
    return rewardLabel || "Collect stamps on qualifying purchases";
  }

  return rewardLabel || "Collect stamps on every visit";
};

export const getVoucherValidityText = (days, suffix = "upon completion") => {
  const validDays = toPositiveNumber(days);
  if (!validDays) return null;
  const formattedDays = formatCleanNumber(validDays);
  return `Voucher valid for ${formattedDays} ${
    validDays === 1 ? "day" : "days"
  } ${suffix}`;
};
