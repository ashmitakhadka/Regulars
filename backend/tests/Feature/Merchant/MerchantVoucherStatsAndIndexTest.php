<?php

use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramVersion;
use App\Models\Merchant;
use App\Models\Reward;
use App\Models\StampCard;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;

uses(DatabaseTransactions::class);

test('merchant voucher stats and listing return accurate counts and program_name', function () {
    $merchantUser = User::factory()->create([
        'name' => 'Voucher Merchant',
        'email' => 'voucher_merchant_' . uniqid() . '@example.com',
        'password' => Hash::make('Secret1234!'),
        'role' => 'merchant',
    ]);

    $merchant = Merchant::create([
        'user_id' => $merchantUser->id,
        'business_name' => 'Voucher Bakery',
        'slug' => 'voucher-bakery-' . uniqid(),
        'timezone' => 'Asia/Kathmandu',
        'currency' => 'NPR',
    ]);

    $customer = User::factory()->create([
        'name' => 'Voucher Customer',
        'email' => 'voucher_cust_' . uniqid() . '@example.com',
        'password' => Hash::make('Secret1234!'),
        'role' => 'customer',
        'phone' => '98' . rand(10000000, 99999999),
    ]);

    $program = LoyaltyProgram::create([
        'merchant_id' => $merchant->id,
        'name' => 'Pastry Perks',
        'status' => 'active',
    ]);

    $version = LoyaltyProgramVersion::create([
        'loyalty_program_id' => $program->id,
        'version_number' => 1,
        'status' => 'active',
        'effective_at' => now(),
    ]);

    $reward = Reward::create([
        'program_version_id' => $version->id,
        'title' => 'Free Croissant',
        'reward_type' => 'free_item',
        'voucher_validity_days' => 30,
    ]);

    $card = StampCard::create([
        'customer_id' => $customer->id,
        'loyalty_program_id' => $program->id,
        'program_version_id' => $version->id,
        'stamps_earned' => 5,
        'status' => 'completed',
        'started_at' => now()->subDays(5),
    ]);

    $now = now('Asia/Kathmandu')->utc();

    // 1. Active & expiring soon (in 3 days)
    Voucher::create([
        'merchant_id' => $merchant->id,
        'customer_id' => $customer->id,
        'stamp_card_id' => $card->id,
        'reward_id' => $reward->id,
        'code' => 'ACTV' . rand(1000, 9999),
        'source_type' => 'visit_reward',
        'reward_title' => 'Free Croissant',
        'reward_type' => 'free_item',
        'currency' => 'NPR',
        'status' => 'active',
        'issued_at' => $now->copy()->subDay(),
        'expires_at' => $now->copy()->addDays(3),
    ]);

    // 2. Active & expiring later (in 15 days)
    Voucher::create([
        'merchant_id' => $merchant->id,
        'customer_id' => $customer->id,
        'stamp_card_id' => $card->id,
        'reward_id' => $reward->id,
        'code' => 'LATE' . rand(1000, 9999),
        'source_type' => 'visit_reward',
        'reward_title' => 'Free Croissant',
        'reward_type' => 'free_item',
        'currency' => 'NPR',
        'status' => 'active',
        'issued_at' => $now->copy()->subDay(),
        'expires_at' => $now->copy()->addDays(15),
    ]);

    // 3. Redeemed today
    Voucher::create([
        'merchant_id' => $merchant->id,
        'customer_id' => $customer->id,
        'stamp_card_id' => $card->id,
        'reward_id' => $reward->id,
        'code' => 'REDE' . rand(1000, 9999),
        'source_type' => 'visit_reward',
        'reward_title' => 'Free Croissant',
        'reward_type' => 'free_item',
        'currency' => 'NPR',
        'status' => 'redeemed',
        'issued_at' => $now->copy()->subDays(2),
        'expires_at' => $now->copy()->addDays(20),
        'redeemed_at' => $now,
    ]);

    // 4. Stale active whose expiry passed (should NOT count as active)
    Voucher::create([
        'merchant_id' => $merchant->id,
        'customer_id' => $customer->id,
        'stamp_card_id' => $card->id,
        'reward_id' => $reward->id,
        'code' => 'EXPD' . rand(1000, 9999),
        'source_type' => 'visit_reward',
        'reward_title' => 'Free Croissant',
        'reward_type' => 'free_item',
        'currency' => 'NPR',
        'status' => 'active',
        'issued_at' => $now->copy()->subDays(10),
        'expires_at' => $now->copy()->subMinute(),
    ]);

    $statsRes = $this->actingAs($merchantUser, 'merchant')
        ->getJson('/api/merchant/vouchers/stats');

    $statsRes->assertStatus(200)
        ->assertJsonPath('data.active', 2)
        ->assertJsonPath('data.expiring_soon', 1)
        ->assertJsonPath('data.redeemed_today', 1)
        ->assertJsonPath('data.redeemed_this_month', 1);

    $listRes = $this->actingAs($merchantUser, 'merchant')
        ->getJson('/api/merchant/vouchers?status=active');

    $listRes->assertStatus(200)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.program_name', 'Pastry Perks');
});
