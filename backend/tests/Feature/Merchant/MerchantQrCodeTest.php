<?php

use App\Models\LoyaltyProgram;
use App\Models\Merchant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;

uses(DatabaseTransactions::class);

function createQrTestMerchant(string $status = 'active'): array
{
    $user = User::factory()->create([
        'name' => 'QR Merchant',
        'email' => 'qr_merchant_' . uniqid() . '@example.com',
        'password' => Hash::make('Secret1234!'),
        'role' => 'merchant',
    ]);

    $merchant = Merchant::create([
        'user_id' => $user->id,
        'business_name' => 'QR Cafe',
        'slug' => 'qr-cafe-' . uniqid(),
    ]);

    if ($status !== 'active') {
        $merchant->forceFill(['status' => $status])->save();
    }

    return [$user, $merchant];
}

test('merchant can retrieve business QR and active program QRs in a single GET /api/merchant/qr-codes request', function () {
    [$user, $merchant] = createQrTestMerchant('active');

    $activeProgram = LoyaltyProgram::create([
        'merchant_id' => $merchant->id,
        'name' => 'Active Coffee Card',
        'description' => 'Buy 5 get 1 free',
        'status' => 'active',
    ]);

    LoyaltyProgram::create([
        'merchant_id' => $merchant->id,
        'name' => 'Inactive Program',
        'status' => 'inactive',
    ]);

    LoyaltyProgram::create([
        'merchant_id' => $merchant->id,
        'name' => 'Archived Program',
        'status' => 'archived',
    ]);

    $res = $this->actingAs($user, 'merchant')
        ->getJson('/api/merchant/qr-codes');

    $res->assertStatus(200)
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.business_qr.type', 'business')
        ->assertJsonPath('data.business_qr.business_name', 'QR Cafe')
        ->assertJsonCount(1, 'data.programs')
        ->assertJsonPath('data.programs.0.id', $activeProgram->id)
        ->assertJsonPath('data.programs.0.name', 'Active Coffee Card');

    // Individual POST endpoints produce the exact same stable QR URLs
    $bizRes = $this->actingAs($user, 'merchant')
        ->postJson('/api/merchant/qr-codes/business')
        ->assertStatus(200);

    $progRes = $this->actingAs($user, 'merchant')
        ->postJson("/api/merchant/loyalty-programs/{$activeProgram->id}/qr-codes")
        ->assertStatus(200);

    expect($res->json('data.business_qr.qr_url'))->toBe($bizRes->json('data.qr_url'))
        ->and($res->json('data.programs.0.qr_url'))->toBe($progRes->json('data.qr_url'));
});

test('suspended merchant receives 403 on QR code and recent-activity endpoints', function () {
    [$user, $merchant] = createQrTestMerchant('suspended');

    $program = LoyaltyProgram::create([
        'merchant_id' => $merchant->id,
        'name' => 'Suspended Store Card',
        'status' => 'active',
    ]);

    $this->actingAs($user, 'merchant')
        ->getJson('/api/merchant/qr-codes')
        ->assertStatus(403);

    $this->actingAs($user, 'merchant')
        ->postJson('/api/merchant/qr-codes/business')
        ->assertStatus(403);

    $this->actingAs($user, 'merchant')
        ->postJson("/api/merchant/loyalty-programs/{$program->id}/qr-codes")
        ->assertStatus(403);

    $this->actingAs($user, 'merchant')
        ->getJson('/api/merchant/customers/recent-activity')
        ->assertStatus(403);
});
