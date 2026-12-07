<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MerchantVoucherController extends Controller
{
    /**
     * Resolve the active merchant for the logged-in user, or null.
     */
    private function resolveMerchant(Request $request)
    {
        $user = $request->user();

        if (!$user || $user->role !== 'merchant') {
            return null;
        }

        $merchant = $user->merchant()->first();

        return ($merchant && $merchant->status === 'active') ? $merchant : null;
    }

    private function forbidden()
    {
        return response()->json([
            'success' => false,
            'message' => 'Active merchant account not found.',
        ], 403);
    }

    /**
     * Limit a voucher query to one tab: active, redeemed or expired.
     */
    private function applyStatus($query, string $status)
    {
        $now = now()->utc();

        return match ($status) {
            'redeemed' => $query->where('status', 'redeemed'),

            'expired' => $query->where(function ($q) use ($now) {
                $q->where('status', 'expired')
                    ->orWhere(function ($q2) use ($now) {
                        $q2->where('status', 'active')
                            ->whereNull('redeemed_at')
                            ->where('expires_at', '<=', $now);
                    });
            }),

            default => $query->where('status', 'active')
                ->whereNull('redeemed_at')
                ->where(function ($q) use ($now) {
                    $q->whereNull('expires_at')
                        ->orWhere('expires_at', '>', $now);
                }),
        };
    }

    /**
     * GET /merchant/vouchers?status=active|redeemed|expired&search=&page=&per_page=
     */
    public function index(Request $request)
    {
        $merchant = $this->resolveMerchant($request);

        if (!$merchant) {
            return $this->forbidden();
        }

        $status = in_array(
            $request->query('status'),
            ['active', 'redeemed', 'expired'],
            true
        ) ? $request->query('status') : 'active';

        $search = trim((string) $request->query('search', ''));
        $perPage = max(1, min((int) $request->query('per_page', 10), 50));

        $query = Voucher::query()
            ->where('merchant_id', $merchant->id)
            ->with([
                'customer:id,name',
                'stampCard:id,loyalty_program_id',
                'stampCard.loyaltyProgram:id,name',
            ]);

        $this->applyStatus($query, $status);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->whereHas('customer', fn ($c) =>
                    $c->where('name', 'like', "%{$search}%")
                )->orWhere('reward_title', 'like', "%{$search}%");
            });
        }

        $paginator = $query
            ->orderByDesc($status === 'redeemed' ? 'redeemed_at' : 'id')
            ->paginate($perPage);

        $now = now()->utc();

        return response()->json([
            'success' => true,
            'data' => $paginator->getCollection()->map(fn ($v) => [
                'id' => $v->id,
                'customer_name' => $v->customer?->name,
                'reward_title' => $v->reward_title,
                'reward_type' => $v->reward_type,
                'reward_value' => $v->reward_value,
                'program_name' => $v->stampCard?->loyaltyProgram?->name,
                'status' => ($v->status === 'active' && $v->expires_at && $v->expires_at->lte($now))
                    ? 'expired'
                    : $v->status,
                'expires_at' => $v->expires_at,
                'redeemed_at' => $v->redeemed_at,
            ])->values(),

            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * GET /merchant/vouchers/stats
     */
    public function stats(Request $request)
    {
        $merchant = $this->resolveMerchant($request);

        if (!$merchant) {
            return $this->forbidden();
        }

        $timezone = $merchant->timezone ?? 'Asia/Kathmandu';
        $now = now()->utc();
        $soon = $now->copy()->addDays(7);
        $startOfDay = now($timezone)->startOfDay()->utc();
        $startOfMonth = now($timezone)->startOfMonth()->utc();

        $row = Voucher::query()
            ->where('merchant_id', $merchant->id)
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN status = 'redeemed' AND redeemed_at >= ? THEN 1 ELSE 0 END), 0) as redeemed_today,
                 COALESCE(SUM(CASE WHEN status = 'active' AND redeemed_at IS NULL AND (expires_at IS NULL OR expires_at > ?) THEN 1 ELSE 0 END), 0) as active,
                 COALESCE(SUM(CASE WHEN status = 'active' AND redeemed_at IS NULL AND expires_at > ? AND expires_at <= ? THEN 1 ELSE 0 END), 0) as expiring_soon,
                 COALESCE(SUM(CASE WHEN status = 'redeemed' AND redeemed_at >= ? THEN 1 ELSE 0 END), 0) as redeemed_this_month",
                [$startOfDay, $now, $now, $soon, $startOfMonth]
            )
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'redeemed_today' => (int) ($row->redeemed_today ?? 0),
                'active' => (int) ($row->active ?? 0),
                'expiring_soon' => (int) ($row->expiring_soon ?? 0),
                'redeemed_this_month' => (int) ($row->redeemed_this_month ?? 0),
            ],
        ]);
    }

    /**
     * POST /merchant/vouchers/redeem
     */
    public function redeemVoucher(Request $request)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:255'],
        ]);

        // Accept codes with or without the display hyphen.
        $code = strtoupper(
            str_replace('-', '', trim($validated['code']))
        );

        $user = $request->user();

        if (!$user || $user->role !== 'merchant') {
            return response()->json([
                'success' => false,
                'message' => 'Only merchants can redeem vouchers.',
            ], 403);
        }

        $merchant = $user->merchant()->first();

        if (!$merchant || $merchant->status !== 'active') {
            return $this->forbidden();
        }

        return DB::transaction(function () use ($code, $merchant, $user) {

            $voucher = Voucher::where('code', $code)
                ->where('merchant_id', $merchant->id)
                ->with('customer')
                ->lockForUpdate()
                ->first();

            if (!$voucher) {
                return response()->json([
                    'success' => false,
                    'message' => 'Voucher not found.',
                ], 404);
            }

            if ($voucher->status !== 'active' || $voucher->redeemed_at !== null) {
                return response()->json([
                    'success' => false,
                    'message' => 'This voucher has already been redeemed or is inactive.',
                ], 422);
            }

            $timezone = $merchant->timezone ?? 'Asia/Kathmandu';
            $now = now($timezone)->utc();

            if ($voucher->expires_at && $voucher->expires_at->lte($now)) {
                $voucher->update([
                    'status' => 'expired',
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'This voucher has expired.',
                ], 422);
            }

            $voucher->update([
                'status' => 'redeemed',
                'redeemed_at' => $now,
            ]);

            VoucherRedemption::create([
                'voucher_id' => $voucher->id,
                'merchant_id' => $merchant->id,
                'redeemed_by' => $user->id,
                'redeemed_at' => $now,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Voucher redeemed successfully.',
                'data' => [
                    'voucher_id' => $voucher->id,
                    'customer_id' => $voucher->customer_id,
                    'customer_name' => $voucher->customer?->name,
                    'reward_title' => $voucher->reward_title,
                    'reward_type' => $voucher->reward_type,
                    'reward_value' => $voucher->reward_value,
                    'status' => $voucher->status,
                    'redeemed_at' => $voucher->redeemed_at,
                ],
            ], 200);
        });
    }
}
