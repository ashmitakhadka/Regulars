<?php

use App\Models\EarningRule;
use App\Models\EarningRuleProduct;
use App\Models\EarningRuleTier;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramVersion;
use App\Models\Merchant;
use App\Models\Product;
use App\Models\Reward;
use App\Models\StampCard;
use App\Models\StampTransaction;
use App\Models\User;
use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->withHeaders([
        'Origin' => 'http://localhost:5173',
        'referer' => 'http://localhost:5173',
        'Accept' => 'application/json',
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
});

function createTargetTestCustomer(): User
{
    return User::create([
        'name' => 'Target Customer',
        'email' => 'target_cust_' . uniqid() . '@example.com',
        'password' => 'secret1234',
        'phone' => '98' . rand(10000000, 99999999),
        'role' => 'customer',
    ]);
}

function createTargetMerchant(string $name = 'Target Merchant'): array
{
    $owner = User::create([
        'name' => $name . ' Owner',
        'email' => 'target_owner_' . uniqid() . '@example.com',
        'password' => 'secret1234',
        'role' => 'merchant',
    ]);

    $merchant = Merchant::create([
        'user_id' => $owner->id,
        'business_name' => $name,
        'slug' => Str::slug($name) . '-' . uniqid(),
        'category' => 'cafe',
        'timezone' => 'Asia/Kathmandu',
        'currency' => 'NPR',
        'status' => 'active',
    ]);

    return [$owner, $merchant];
}

test('visit program with stamps_awarded > 1 returns threshold * stamps_awarded and agrees with merchant awardStamp completion', function () {
    $customer = createTargetTestCustomer();
    [$owner, $merchant] = createTargetMerchant('Multi Stamp Visit Cafe');

    $program = LoyaltyProgram::create([
        'merchant_id' => $merchant->id,
        'name' => 'Double Stamp Visit',
        'status' => 'active',
    ]);

    $version = LoyaltyProgramVersion::create([
        'loyalty_program_id' => $program->id,
        'version_number' => 1,
        'status' => 'active',
        'effective_at' => now()->subDay(),
        'issues_voucher' => true,
    ]);

    EarningRule::create([
        'program_version_id' => $version->id,
        'earning_type' => 'visit',
        'threshold' => 3, // 3 qualifying visits
        'stamps_awarded' => 2, // 2 stamps per visit -> target = 6 stamps
        'daily_stamp_limit' => 2,
    ]);

    $reward = Reward::create([
        'program_version_id' => $version->id,
        'title' => 'Free Latte',
        'description' => 'One free latte',
        'reward_type' => 'free_item',
        'reward_value' => 300.00,
        'stamps_required' => null,
        'voucher_validity_days' => 30,
    ]);

    // 1. Check Business Detail, Program Detail, and Join Response BEFORE/ON join
    $bizRes = actingAsCustomer($customer)->getJson("/api/customer/businesses/{$merchant->slug}");
    $bizRes->assertStatus(200);
    $bizProg = collect($bizRes->json('data.programs'))->firstWhere('id', $program->id);
    expect($bizProg['earning_method'])->toBe('visit')
        ->and($bizProg['stamps_required'])->toBe(6)
        ->and($bizProg['issues_voucher'])->toBeTrue()
        ->and($bizProg['rewards'])->toHaveCount(1)
        ->and($bizProg['rewards'][0]['stamps_required'])->toBe(6);

    $progRes = actingAsCustomer($customer)->getJson("/api/customer/programs/{$program->id}");
    $progRes->assertStatus(200)
        ->assertJsonPath('data.stamps_required', 6)
        ->assertJsonPath('data.issues_voucher', true)
        ->assertJsonPath('data.rewards.0.stamps_required', 6);

    $joinRes = actingAsCustomer($customer)->postJson("/api/customer/programs/{$program->id}/join");
    $joinRes->assertStatus(201)
        ->assertJsonPath('data.card.stamps_required', 6)
        ->assertJsonPath('data.card.earning_method', 'visit')
        ->assertJsonPath('data.card.issues_voucher', true)
        ->assertJsonPath('data.card.rewards.0.stamps_required', 6);

    $cardId = $joinRes->json('data.card.id');

    // Wallet & Card Detail return stamps_required = 6
    $walletCard = collect(actingAsCustomer($customer)->getJson('/api/customer/wallet')->json('data.cards'))
        ->firstWhere('id', $cardId);
    expect($walletCard['stamps_required'])->toBe(6)
        ->and($walletCard['issues_voucher'])->toBeTrue();

    actingAsCustomer($customer)->getJson("/api/customer/stamp-cards/{$cardId}")
        ->assertStatus(200)
        ->assertJsonPath('data.stamps_required', 6);

    // 2. Award stamps through teammate's MerchantStampController::awardStamp across 3 days
    Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00', 'Asia/Kathmandu'));
    $award1 = $this->actingAs($owner, 'merchant')->postJson('/api/merchant/stamps/award', [
        'stamp_card_id' => $cardId,
        'idempotency_key' => (string) Str::uuid(),
    ]);
    $award1->assertStatus(201)
        ->assertJsonPath('total_stamps', 2)
        ->assertJsonPath('card_status', 'active')
        ->assertJsonPath('vouchers_issued', 0);

    Carbon::setTestNow(Carbon::parse('2026-12-02 10:00:00', 'Asia/Kathmandu'));
    $award2 = $this->actingAs($owner, 'merchant')->postJson('/api/merchant/stamps/award', [
        'stamp_card_id' => $cardId,
        'idempotency_key' => (string) Str::uuid(),
    ]);
    $award2->assertStatus(201)
        ->assertJsonPath('total_stamps', 4)
        ->assertJsonPath('card_status', 'active')
        ->assertJsonPath('vouchers_issued', 0);

    // Day 3 -> stamps_earned hits 6 === stamps_required returned by customer API -> card completes!
    Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00', 'Asia/Kathmandu'));
    $award3 = $this->actingAs($owner, 'merchant')->postJson('/api/merchant/stamps/award', [
        'stamp_card_id' => $cardId,
        'idempotency_key' => (string) Str::uuid(),
    ]);
    $award3->assertStatus(201)
        ->assertJsonPath('total_stamps', 6)
        ->assertJsonPath('card_status', 'completed')
        ->assertJsonPath('vouchers_issued', 1);

    actingAsCustomer($customer)->getJson("/api/customer/stamp-cards/{$cardId}")
        ->assertStatus(200)
        ->assertJsonPath('data.stamps_earned', 6)
        ->assertJsonPath('data.stamps_required', 6)
        ->assertJsonPath('data.status', 'completed');
});

test('visit program with null threshold falls back to rewards.stamps_required', function () {
    $customer = createTargetTestCustomer();
    [, $merchant] = createTargetMerchant('Visit Fallback Shop');

    $program = LoyaltyProgram::create([
        'merchant_id' => $merchant->id,
        'name' => 'Visit Fallback',
        'status' => 'active',
    ]);
    $version = LoyaltyProgramVersion::create([
        'loyalty_program_id' => $program->id,
        'version_number' => 1,
        'status' => 'active',
        'effective_at' => now()->subDay(),
        'issues_voucher' => true,
    ]);
    EarningRule::create([
        'program_version_id' => $version->id,
        'earning_type' => 'visit',
        'threshold' => null,
        'stamps_awarded' => 1,
    ]);
    Reward::create([
        'program_version_id' => $version->id,
        'title' => 'Fallback Coffee',
        'reward_type' => 'free_item',
        'stamps_required' => 7,
        'voucher_validity_days' => 30,
    ]);

    actingAsCustomer($customer)->getJson("/api/customer/programs/{$program->id}")
        ->assertStatus(200)
        ->assertJsonPath('data.stamps_required', 7)
        ->assertJsonPath('data.threshold', null)
        ->assertJsonPath('data.rewards.0.stamps_required', 7);
});

test('purchase programs (flat and tiered) return rewards.stamps_required across all customer endpoints and match awardStamp completion', function () {
    $customer = createTargetTestCustomer();
    [$owner, $merchant] = createTargetMerchant('Purchase Bookstore');

    // Flat purchase program
    $flatProgram = LoyaltyProgram::create([
        'merchant_id' => $merchant->id,
        'name' => 'Flat Spend Card',
        'status' => 'active',
    ]);
    $flatVersion = LoyaltyProgramVersion::create([
        'loyalty_program_id' => $flatProgram->id,
        'version_number' => 1,
        'status' => 'active',
        'effective_at' => now()->subDay(),
        'issues_voucher' => true,
    ]);
    EarningRule::create([
        'program_version_id' => $flatVersion->id,
        'earning_type' => 'purchase',
        'threshold' => 500.00, // minimum spend (money)
        'stamps_awarded' => 2,
        'daily_stamp_limit' => 2,
    ]);
    Reward::create([
        'program_version_id' => $flatVersion->id,
        'title' => 'Rs. 250 Off',
        'reward_type' => 'discount',
        'reward_value' => 250.00,
        'stamps_required' => 4,
        'voucher_validity_days' => 30,
    ]);

    // Tiered purchase program (threshold null)
    $tieredProgram = LoyaltyProgram::create([
        'merchant_id' => $merchant->id,
        'name' => 'Tiered Spend Card',
        'status' => 'active',
    ]);
    $tieredVersion = LoyaltyProgramVersion::create([
        'loyalty_program_id' => $tieredProgram->id,
        'version_number' => 1,
        'status' => 'active',
        'effective_at' => now()->subDay(),
        'issues_voucher' => true,
    ]);
    $tieredRule = EarningRule::create([
        'program_version_id' => $tieredVersion->id,
        'earning_type' => 'purchase',
        'threshold' => null,
        'stamps_awarded' => 1,
    ]);
    EarningRuleTier::create([
        'earning_rule_id' => $tieredRule->id,
        'min_amount' => 1000.00,
        'max_amount' => null,
        'stamps_awarded' => 3,
    ]);
    Reward::create([
        'program_version_id' => $tieredVersion->id,
        'title' => 'Free Tote Bag',
        'reward_type' => 'free_item',
        'stamps_required' => 6,
        'voucher_validity_days' => 30,
    ]);

    // Check Business Detail for both
    $bizRes = actingAsCustomer($customer)->getJson("/api/customer/businesses/{$merchant->slug}");
    $bizRes->assertStatus(200);
    $programs = collect($bizRes->json('data.programs'));

    $flatBiz = $programs->firstWhere('id', $flatProgram->id);
    expect($flatBiz['earning_method'])->toBe('purchase')
        ->and($flatBiz['stamps_required'])->toBe(4)
        ->and((float) $flatBiz['threshold'])->toBe(500.0)
        ->and($flatBiz['rewards'][0]['stamps_required'])->toBe(4);

    $tieredBiz = $programs->firstWhere('id', $tieredProgram->id);
    expect($tieredBiz['earning_method'])->toBe('purchase')
        ->and($tieredBiz['stamps_required'])->toBe(6)
        ->and($tieredBiz['threshold'])->toBeNull();

    // Check Program Detail & Join for flat
    actingAsCustomer($customer)->getJson("/api/customer/programs/{$flatProgram->id}")
        ->assertStatus(200)
        ->assertJsonPath('data.stamps_required', 4)
        ->assertJsonPath('data.rewards.0.stamps_required', 4);

    $joinRes = actingAsCustomer($customer)->postJson("/api/customer/programs/{$flatProgram->id}/join");
    $joinRes->assertStatus(201)
        ->assertJsonPath('data.card.stamps_required', 4)
        ->assertJsonPath('data.card.earning_method', 'purchase');
    $cardId = $joinRes->json('data.card.id');

    // Check Wallet & Card Detail
    $walletCard = collect(actingAsCustomer($customer)->getJson('/api/customer/wallet')->json('data.cards'))
        ->firstWhere('id', $cardId);
    expect($walletCard['stamps_required'])->toBe(4)
        ->and((float) $walletCard['threshold'])->toBe(500.0);

    actingAsCustomer($customer)->getJson("/api/customer/stamp-cards/{$cardId}")
        ->assertStatus(200)
        ->assertJsonPath('data.stamps_required', 4);

    // Award stamps via teammate's controller until reaching stamps_required (4)
    Carbon::setTestNow(Carbon::parse('2026-12-01 11:00:00', 'Asia/Kathmandu'));
    $this->actingAs($owner, 'merchant')->postJson('/api/merchant/stamps/award', [
        'stamp_card_id' => $cardId,
        'purchase_amount' => 600,
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(201)
        ->assertJsonPath('total_stamps', 2)
        ->assertJsonPath('card_status', 'active');

    Carbon::setTestNow(Carbon::parse('2026-12-02 11:00:00', 'Asia/Kathmandu'));
    $this->actingAs($owner, 'merchant')->postJson('/api/merchant/stamps/award', [
        'stamp_card_id' => $cardId,
        'purchase_amount' => 600,
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(201)
        ->assertJsonPath('total_stamps', 4)
        ->assertJsonPath('card_status', 'completed')
        ->assertJsonPath('vouchers_issued', 1);
});

test('purchase program with null rewards.stamps_required returns null and does not fall back to money threshold', function () {
    $customer = createTargetTestCustomer();
    [, $merchant] = createTargetMerchant('Null Purchase Target');

    $program = LoyaltyProgram::create([
        'merchant_id' => $merchant->id,
        'name' => 'Legacy Purchase',
        'status' => 'active',
    ]);
    $version = LoyaltyProgramVersion::create([
        'loyalty_program_id' => $program->id,
        'version_number' => 1,
        'status' => 'active',
        'effective_at' => now()->subDay(),
        'issues_voucher' => true,
    ]);
    EarningRule::create([
        'program_version_id' => $version->id,
        'earning_type' => 'purchase',
        'threshold' => 1500.00,
        'stamps_awarded' => 1,
    ]);
    Reward::create([
        'program_version_id' => $version->id,
        'title' => 'Gift Card',
        'reward_type' => 'free_item',
        'stamps_required' => null,
        'voucher_validity_days' => 30,
    ]);

    $progRes = actingAsCustomer($customer)->getJson("/api/customer/programs/{$program->id}");
    $progRes->assertStatus(200)
        ->assertJsonPath('data.stamps_required', null)
        ->assertJsonPath('data.rewards.0.stamps_required', null);
    expect((float) $progRes->json('data.threshold'))->toBe(1500.0);
});

test('quantity program returns null top-level stamps_required, all rewards, and accurate per-product progress across all endpoints', function () {
    $customer = createTargetTestCustomer();
    [$owner, $merchant] = createTargetMerchant('Quantity Bakery');

    $program = LoyaltyProgram::create([
        'merchant_id' => $merchant->id,
        'name' => 'Bakery Combo',
        'status' => 'active',
    ]);
    $version = LoyaltyProgramVersion::create([
        'loyalty_program_id' => $program->id,
        'version_number' => 1,
        'status' => 'active',
        'effective_at' => now()->subDay(),
        'issues_voucher' => true,
    ]);
    $rule = EarningRule::create([
        'program_version_id' => $version->id,
        'earning_type' => 'quantity',
        'threshold' => null,
        'stamps_awarded' => 1,
        'daily_stamp_limit' => 20,
    ]);

    $espresso = Product::create(['merchant_id' => $merchant->id, 'name' => 'Espresso', 'price' => 200, 'status' => 'active']);
    $muffin = Product::create(['merchant_id' => $merchant->id, 'name' => 'Muffin', 'price' => 150, 'status' => 'active']);

    $ruleEspresso = EarningRuleProduct::create([
        'earning_rule_id' => $rule->id,
        'product_id' => $espresso->id,
        'quantity_required' => 5,
    ]);
    $ruleMuffin = EarningRuleProduct::create([
        'earning_rule_id' => $rule->id,
        'product_id' => $muffin->id,
        'quantity_required' => 4,
    ]);

    Reward::create([
        'program_version_id' => $version->id,
        'earning_rule_product_id' => $ruleEspresso->id,
        'title' => 'Free Espresso',
        'reward_type' => 'free_item',
        'stamps_required' => null,
        'voucher_validity_days' => 30,
    ]);
    Reward::create([
        'program_version_id' => $version->id,
        'earning_rule_product_id' => $ruleMuffin->id,
        'title' => 'Free Muffin',
        'reward_type' => 'free_item',
        'stamps_required' => null,
        'voucher_validity_days' => 30,
    ]);

    // Before joining: Business Detail & Program Detail show 2 rewards with product_name & stamps_required, top-level stamps_required = null, and no per-reward progress yet
    $bizRes = actingAsCustomer($customer)->getJson("/api/customer/businesses/{$merchant->slug}");
    $bizRes->assertStatus(200);
    $bizProg = collect($bizRes->json('data.programs'))->firstWhere('id', $program->id);
    expect($bizProg['earning_method'])->toBe('quantity')
        ->and($bizProg['stamps_required'])->toBeNull()
        ->and($bizProg['rewards'])->toHaveCount(2)
        ->and($bizProg['rewards'][0]['product_name'])->toBe('Espresso')
        ->and($bizProg['rewards'][0]['stamps_required'])->toBe(5)
        ->and($bizProg['rewards'][1]['product_name'])->toBe('Muffin')
        ->and($bizProg['rewards'][1]['stamps_required'])->toBe(4)
        ->and(array_key_exists('progress', $bizProg['rewards'][0]))->toBeFalse();

    // Join program
    $joinRes = actingAsCustomer($customer)->postJson("/api/customer/programs/{$program->id}/join");
    $joinRes->assertStatus(201)
        ->assertJsonPath('data.card.stamps_required', null)
        ->assertJsonPath('data.card.earning_method', 'quantity');
    $cardId = $joinRes->json('data.card.id');

    // Award 7 Espressos and 3 Muffins via teammate's MerchantStampController::awardStamp
    $this->actingAs($owner, 'merchant')->postJson('/api/merchant/stamps/award', [
        'stamp_card_id' => $cardId,
        'product_id' => $espresso->id,
        'quantity' => 7,
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(201)
        ->assertJsonPath('card_status', 'active')
        ->assertJsonPath('vouchers_issued', 1);

    $this->actingAs($owner, 'merchant')->postJson('/api/merchant/stamps/award', [
        'stamp_card_id' => $cardId,
        'product_id' => $muffin->id,
        'quantity' => 3,
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(201)
        ->assertJsonPath('card_status', 'active')
        ->assertJsonPath('vouchers_issued', 0);

    // Verify Wallet, Card Detail, Program Detail, and Business Detail after awards
    $walletCard = collect(actingAsCustomer($customer)->getJson('/api/customer/wallet')->json('data.cards'))
        ->firstWhere('id', $cardId);
    expect($walletCard['stamps_required'])->toBeNull()
        ->and($walletCard['rewards'])->toHaveCount(2)
        ->and($walletCard['rewards'][0]['progress'])->toBe([
            'total_awarded' => 7,
            'current_progress' => 2,
            'remaining' => 3,
            'rewards_earned' => 1,
        ])
        ->and($walletCard['rewards'][1]['progress'])->toBe([
            'total_awarded' => 3,
            'current_progress' => 3,
            'remaining' => 1,
            'rewards_earned' => 0,
        ]);

    $detailRes = actingAsCustomer($customer)->getJson("/api/customer/stamp-cards/{$cardId}");
    $detailRes->assertStatus(200)
        ->assertJsonPath('data.stamps_required', null)
        ->assertJsonPath('data.rewards.0.progress.total_awarded', 7)
        ->assertJsonPath('data.rewards.1.progress.total_awarded', 3);

    $progRes = actingAsCustomer($customer)->getJson("/api/customer/programs/{$program->id}");
    $progRes->assertStatus(200)
        ->assertJsonPath('data.stamps_required', null)
        ->assertJsonPath('data.rewards.0.progress.rewards_earned', 1)
        ->assertJsonPath('data.rewards.1.progress.remaining', 1);
});

test('stamps-only program (issues_voucher = false) exposes issues_voucher false and completes without creating voucher', function () {
    $customer = createTargetTestCustomer();
    [$owner, $merchant] = createTargetMerchant('Stamps Only Shop');

    $program = LoyaltyProgram::create([
        'merchant_id' => $merchant->id,
        'name' => 'Stamps Only Tracker',
        'status' => 'active',
    ]);
    $version = LoyaltyProgramVersion::create([
        'loyalty_program_id' => $program->id,
        'version_number' => 1,
        'status' => 'active',
        'effective_at' => now()->subDay(),
        'issues_voucher' => false,
    ]);
    EarningRule::create([
        'program_version_id' => $version->id,
        'earning_type' => 'visit',
        'threshold' => 1,
        'stamps_awarded' => 1,
    ]);
    Reward::create([
        'program_version_id' => $version->id,
        'title' => 'Counter Stamp Reward',
        'reward_type' => 'free_item',
        'voucher_validity_days' => 30,
    ]);

    $joinRes = actingAsCustomer($customer)->postJson("/api/customer/programs/{$program->id}/join");
    $joinRes->assertStatus(201)
        ->assertJsonPath('data.card.issues_voucher', false)
        ->assertJsonPath('data.card.stamps_required', 1);
    $cardId = $joinRes->json('data.card.id');

    actingAsCustomer($customer)->getJson("/api/customer/businesses/{$merchant->slug}")
        ->assertStatus(200)
        ->assertJsonPath('data.programs.0.issues_voucher', false);

    actingAsCustomer($customer)->getJson("/api/customer/programs/{$program->id}")
        ->assertStatus(200)
        ->assertJsonPath('data.issues_voucher', false);

    $this->actingAs($owner, 'merchant')->postJson('/api/merchant/stamps/award', [
        'stamp_card_id' => $cardId,
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(201)
        ->assertJsonPath('card_status', 'completed')
        ->assertJsonPath('vouchers_issued', 0);

    expect(Voucher::where('stamp_card_id', $cardId)->count())->toBe(0);

    actingAsCustomer($customer)->getJson("/api/customer/stamp-cards/{$cardId}")
        ->assertStatus(200)
        ->assertJsonPath('data.issues_voucher', false)
        ->assertJsonPath('data.status', 'completed');
});

test('version pinning keeps v1 target and reward across business details, program details, join, wallet, and card detail after v2 is released', function () {
    $customer = createTargetTestCustomer();
    $otherCustomer = createTargetTestCustomer();
    [, $merchant] = createTargetMerchant('Versioned Cafe');

    $program = LoyaltyProgram::create([
        'merchant_id' => $merchant->id,
        'name' => 'Versioned Loyalty',
        'status' => 'active',
    ]);
    $v1 = LoyaltyProgramVersion::create([
        'loyalty_program_id' => $program->id,
        'version_number' => 1,
        'status' => 'active',
        'effective_at' => now()->subDays(10),
        'issues_voucher' => true,
    ]);
    EarningRule::create([
        'program_version_id' => $v1->id,
        'earning_type' => 'purchase',
        'threshold' => 200.00,
        'stamps_awarded' => 1,
    ]);
    Reward::create([
        'program_version_id' => $v1->id,
        'title' => 'V1 Espresso',
        'reward_type' => 'free_item',
        'stamps_required' => 4,
        'voucher_validity_days' => 30,
    ]);

    // Customer joins on V1
    $join1 = actingAsCustomer($customer)->postJson("/api/customer/programs/{$program->id}/join");
    $join1->assertStatus(201);
    $cardId = $join1->json('data.card.id');

    // Merchant creates Version 2 (different target 9 & new reward)
    $v2 = LoyaltyProgramVersion::create([
        'loyalty_program_id' => $program->id,
        'version_number' => 2,
        'status' => 'active',
        'effective_at' => now()->subMinute(),
        'issues_voucher' => false,
    ]);
    EarningRule::create([
        'program_version_id' => $v2->id,
        'earning_type' => 'purchase',
        'threshold' => 500.00,
        'stamps_awarded' => 1,
    ]);
    Reward::create([
        'program_version_id' => $v2->id,
        'title' => 'V2 Deluxe Meal',
        'reward_type' => 'free_item',
        'stamps_required' => 9,
        'voucher_validity_days' => 30,
    ]);

    // Customer who joined v1 MUST see v1 target (4) & V1 reward across ALL 5 endpoints
    $walletCard = collect(actingAsCustomer($customer)->getJson('/api/customer/wallet')->json('data.cards'))
        ->firstWhere('id', $cardId);
    expect($walletCard['stamps_required'])->toBe(4)
        ->and($walletCard['reward_title'])->toBe('V1 Espresso')
        ->and($walletCard['issues_voucher'])->toBeTrue();

    actingAsCustomer($customer)->getJson("/api/customer/stamp-cards/{$cardId}")
        ->assertStatus(200)
        ->assertJsonPath('data.stamps_required', 4)
        ->assertJsonPath('data.reward_title', 'V1 Espresso')
        ->assertJsonPath('data.issues_voucher', true);

    actingAsCustomer($customer)->getJson("/api/customer/businesses/{$merchant->slug}")
        ->assertStatus(200)
        ->assertJsonPath('data.programs.0.stamps_required', 4)
        ->assertJsonPath('data.programs.0.reward_title', 'V1 Espresso')
        ->assertJsonPath('data.programs.0.issues_voucher', true);

    actingAsCustomer($customer)->getJson("/api/customer/programs/{$program->id}")
        ->assertStatus(200)
        ->assertJsonPath('data.stamps_required', 4)
        ->assertJsonPath('data.reward_title', 'V1 Espresso')
        ->assertJsonPath('data.issues_voucher', true);

    actingAsCustomer($customer)->postJson("/api/customer/programs/{$program->id}/join")
        ->assertStatus(200)
        ->assertJsonPath('data.already_joined', true)
        ->assertJsonPath('data.card.stamps_required', 4)
        ->assertJsonPath('data.card.reward_title', 'V1 Espresso');

    // New customer who has NOT joined sees V2
    actingAsCustomer($otherCustomer)->getJson("/api/customer/programs/{$program->id}")
        ->assertStatus(200)
        ->assertJsonPath('data.stamps_required', 9)
        ->assertJsonPath('data.reward_title', 'V2 Deluxe Meal')
        ->assertJsonPath('data.issues_voucher', false);
});

test('wallet with 5 mixed cards runs constant queries with no N+1', function () {
    $customer = createTargetTestCustomer();

    // Create 5 businesses with mixed earning types (2 visit, 1 purchase, 2 multi-product quantity)
    for ($i = 1; $i <= 5; $i++) {
        [, $merchant] = createTargetMerchant("No NPlus1 Shop {$i}");
        $program = LoyaltyProgram::create([
            'merchant_id' => $merchant->id,
            'name' => "Program {$i}",
            'status' => 'active',
        ]);
        $version = LoyaltyProgramVersion::create([
            'loyalty_program_id' => $program->id,
            'version_number' => 1,
            'status' => 'active',
            'effective_at' => now()->subDay(),
            'issues_voucher' => true,
        ]);

        if ($i <= 2) {
            EarningRule::create([
                'program_version_id' => $version->id,
                'earning_type' => 'visit',
                'threshold' => 10,
                'stamps_awarded' => 1,
            ]);
            Reward::create([
                'program_version_id' => $version->id,
                'title' => "Visit Reward {$i}",
                'reward_type' => 'free_item',
                'voucher_validity_days' => 30,
            ]);
            StampCard::create([
                'customer_id' => $customer->id,
                'loyalty_program_id' => $program->id,
                'program_version_id' => $version->id,
                'stamps_earned' => 2,
                'status' => 'active',
                'started_at' => now(),
            ]);
        } elseif ($i === 3) {
            EarningRule::create([
                'program_version_id' => $version->id,
                'earning_type' => 'purchase',
                'threshold' => 500,
                'stamps_awarded' => 1,
            ]);
            Reward::create([
                'program_version_id' => $version->id,
                'title' => 'Purchase Reward',
                'reward_type' => 'discount',
                'stamps_required' => 5,
                'voucher_validity_days' => 30,
            ]);
            StampCard::create([
                'customer_id' => $customer->id,
                'loyalty_program_id' => $program->id,
                'program_version_id' => $version->id,
                'stamps_earned' => 3,
                'status' => 'active',
                'started_at' => now(),
            ]);
        } else {
            $rule = EarningRule::create([
                'program_version_id' => $version->id,
                'earning_type' => 'quantity',
                'threshold' => null,
                'stamps_awarded' => 1,
            ]);
            $prodA = Product::create(['merchant_id' => $merchant->id, 'name' => "Item A{$i}", 'price' => 100, 'status' => 'active']);
            $prodB = Product::create(['merchant_id' => $merchant->id, 'name' => "Item B{$i}", 'price' => 120, 'status' => 'active']);
            $rpA = EarningRuleProduct::create(['earning_rule_id' => $rule->id, 'product_id' => $prodA->id, 'quantity_required' => 4]);
            $rpB = EarningRuleProduct::create(['earning_rule_id' => $rule->id, 'product_id' => $prodB->id, 'quantity_required' => 6]);

            Reward::create(['program_version_id' => $version->id, 'earning_rule_product_id' => $rpA->id, 'title' => "Free A{$i}", 'reward_type' => 'free_item', 'voucher_validity_days' => 30]);
            Reward::create(['program_version_id' => $version->id, 'earning_rule_product_id' => $rpB->id, 'title' => "Free B{$i}", 'reward_type' => 'free_item', 'voucher_validity_days' => 30]);

            $qCard = StampCard::create([
                'customer_id' => $customer->id,
                'loyalty_program_id' => $program->id,
                'program_version_id' => $version->id,
                'stamps_earned' => 5,
                'status' => 'active',
                'started_at' => now(),
            ]);
            StampTransaction::create([
                'stamp_card_id' => $qCard->id,
                'program_version_id' => $version->id,
                'earning_rule_product_id' => $rpA->id,
                'source_type' => 'merchant_award',
                'source_id' => 900 + $i,
                'stamps_awarded' => 5,
            ]);
        }
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $response = actingAsCustomer($customer)->getJson('/api/customer/wallet');

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $response->assertStatus(200);
    expect($response->json('data.cards'))->toHaveCount(5)
        ->and(count($queries))->toBeLessThanOrEqual(12);
});

test('CustomerDemoSeeder is idempotent and seeds visit, purchase, and two-product quantity cards', function () {
    $this->seed(\Database\Seeders\CustomerDemoSeeder::class);
    $this->seed(\Database\Seeders\CustomerDemoSeeder::class);

    $demoCustomer = User::where('email', 'demo-customer@example.com')->firstOrFail();

    $res = actingAsCustomer($demoCustomer)->getJson('/api/customer/wallet');
    $res->assertStatus(200);

    $cards = collect($res->json('data.cards'));
    expect($cards)->toHaveCount(5);

    $purchaseCard = $cards->firstWhere('earning_method', 'purchase');
    expect($purchaseCard)->not->toBeNull()
        ->and($purchaseCard['stamps_earned'])->toBe(3)
        ->and($purchaseCard['stamps_required'])->toBe(5)
        ->and((float) $purchaseCard['threshold'])->toBe(500.0);

    $quantityCard = $cards->firstWhere('earning_method', 'quantity');
    expect($quantityCard)->not->toBeNull()
        ->and($quantityCard['stamps_required'])->toBeNull()
        ->and($quantityCard['rewards'])->toHaveCount(2)
        ->and($quantityCard['rewards'][0]['progress']['total_awarded'])->toBe(7)
        ->and($quantityCard['rewards'][0]['progress']['rewards_earned'])->toBe(1)
        ->and($quantityCard['rewards'][1]['progress']['total_awarded'])->toBe(3)
        ->and($quantityCard['rewards'][1]['progress']['remaining'])->toBe(1);
});
