<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\MerchantQrCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MerchantQrCodeController extends Controller
{
    /**
     * Retrieve the merchant's business QR and all active program QRs in one call.
     */
    public function index(Request $request): JsonResponse
    {
        $merchant = $this->resolveActiveMerchant($request);

        if (!$merchant) {
            return response()->json([
                'success' => false,
                'message' => 'Active merchant account not found.',
            ], 403);
        }

        $frontendUrl = rtrim(config('app.frontend_url', 'http://localhost:5173'), '/');

        $businessQrRecord = $merchant->qrCodes()->firstOrNew(['type' => 'business']);
        $businessToken = $this->ensureQrCode($businessQrRecord, $merchant->id, 'business', null);

        $activePrograms = $merchant->loyaltyPrograms()
            ->where('status', 'active')
            ->select('id', 'merchant_id', 'name', 'description')
            ->with('qrCodes')
            ->latest()
            ->get();

        $programQrs = $activePrograms->map(function ($program) use ($merchant, $frontendUrl) {
            $qrRecord = $program->qrCodes->first() ?? $program->qrCodes()->make();
            $token = $this->ensureQrCode($qrRecord, $merchant->id, 'program', $program->id);

            return [
                'id' => $program->id,
                'name' => $program->name,
                'description' => $program->description,
                'qr_url' => $frontendUrl . '/businesses/' . $merchant->slug
                    . '/programs/' . $program->id . '/join?qr=' . $token,
                'type' => 'program',
                'loyalty_program_id' => $program->id,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'QR codes retrieved successfully.',
            'data' => [
                'business_qr' => [
                    'qr_url' => $frontendUrl . '/join/' . $merchant->slug . '?qr=' . $businessToken,
                    'type' => 'business',
                    'business_name' => $merchant->business_name,
                ],
                'programs' => $programQrs,
            ],
        ]);
    }

    /**
     * Generate or retrieve the merchant's stable business QR.
     */
    public function generateBusinessQr(Request $request): JsonResponse
    {
        $merchant = $this->resolveActiveMerchant($request);

        if (!$merchant) {
            return response()->json([
                'success' => false,
                'message' => 'Active merchant account not found.',
            ], 403);
        }

        $qrCode = $merchant->qrCodes()->firstOrNew(['type' => 'business']);
        $token = $this->ensureQrCode($qrCode, $merchant->id, 'business', null);

        $frontendUrl = rtrim(config('app.frontend_url', 'http://localhost:5173'), '/');

        return response()->json([
            'success' => true,
            'message' => 'Business QR retrieved successfully.',
            'data' => [
                'qr_url' => $frontendUrl . '/join/' . $merchant->slug . '?qr=' . $token,
                'type' => 'business',
                'business_name' => $merchant->business_name,
            ],
        ]);
    }

    /**
     * Generate or retrieve a stable QR for a loyalty program.
     */
    public function generateProgramQr(Request $request, int $id): JsonResponse
    {
        $merchant = $this->resolveActiveMerchant($request);

        if (!$merchant) {
            return response()->json([
                'success' => false,
                'message' => 'Active merchant account not found.',
            ], 403);
        }

        $program = $merchant->loyaltyPrograms()->findOrFail($id);

        if ($program->status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'QR codes can only be generated for active programs.',
            ], 422);
        }

        $qrCode = $program->qrCodes()->firstOrNew();
        $token = $this->ensureQrCode($qrCode, $merchant->id, 'program', $program->id);

        $frontendUrl = rtrim(config('app.frontend_url', 'http://localhost:5173'), '/');

        return response()->json([
            'success' => true,
            'message' => 'Program QR retrieved successfully.',
            'data' => [
                'qr_url' => $frontendUrl . '/businesses/' . $merchant->slug
                    . '/programs/' . $program->id . '/join?qr=' . $token,
                'type' => 'program',
                'loyalty_program_id' => $program->id,
            ],
        ]);
    }

    /**
     * Ensure the QR record is persisted with a matching stable HMAC token hash, and return the raw token.
     */
    private function ensureQrCode(
        MerchantQrCode $qrCode,
        int $merchantId,
        string $type,
        ?int $loyaltyProgramId
    ): string {
        $sameProgram = $loyaltyProgramId === null
            ? $qrCode->loyalty_program_id === null
            : (int) $qrCode->loyalty_program_id === $loyaltyProgramId;

        $needsSave = !$qrCode->exists
            || (int) $qrCode->merchant_id !== $merchantId
            || $qrCode->type !== $type
            || !$sameProgram
            || !$qrCode->is_active
            || $qrCode->expires_at !== null;

        if ($needsSave) {
            $qrCode->merchant_id = $merchantId;
            $qrCode->loyalty_program_id = $loyaltyProgramId;
            $qrCode->type = $type;
            $qrCode->is_active = true;
            $qrCode->expires_at = null;

            // A temporary valid hash allows the new record to be saved before its ID is available.
            if (!$qrCode->exists) {
                $qrCode->token_hash = hash('sha256', bin2hex(random_bytes(32)));
            }

            $qrCode->save();
        }

        $token = $this->stableToken($qrCode);
        $tokenHash = hash('sha256', $token);

        if (!hash_equals((string) $qrCode->token_hash, $tokenHash)) {
            $qrCode->token_hash = $tokenHash;
            $qrCode->last_refreshed_at = now();
            $qrCode->save();
        }

        return $token;
    }

    private function resolveActiveMerchant(Request $request): ?Merchant
    {
        $user = $request->user();

        if (!$user || $user->role !== 'merchant') {
            return null;
        }

        $merchant = $user->merchant()->first();

        return ($merchant && $merchant->status === 'active') ? $merchant : null;
    }

    /**
     * Recreate the same token using the QR record ID and application key.
     */
    private function stableToken(MerchantQrCode $qrCode): string
    {
        return hash_hmac(
            'sha256',
            'merchant-qr:' . $qrCode->id,
            config('app.key')
        );
    }
}
