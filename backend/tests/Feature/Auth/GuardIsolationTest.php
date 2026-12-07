<?php

use App\Models\Merchant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->withCredentials();
    $this->withHeaders([
        'Origin' => 'http://localhost:5173',
        'referer' => 'http://localhost:5173',
        'Accept' => 'application/json',
    ]);
});

function createGuardTestUsers(): array
{
    $merchantOwner = User::create([
        'name' => 'Iso Merchant Owner',
        'email' => 'iso_merchant_' . uniqid() . '@example.com',
        'password' => Hash::make('SecretPass123!'),
        'role' => 'merchant',
    ]);

    $merchant = Merchant::create([
        'user_id' => $merchantOwner->id,
        'business_name' => 'Iso Coffee Shop',
        'slug' => 'iso-coffee-shop-' . uniqid(),
        'status' => 'active',
    ]);

    $customer = User::create([
        'name' => 'Iso Customer',
        'email' => 'iso_customer_' . uniqid() . '@example.com',
        'password' => Hash::make('SecretPass123!'),
        'phone' => '98' . rand(10000000, 99999999),
        'role' => 'customer',
    ]);

    $admin = User::create([
        'name' => 'Iso Superadmin',
        'email' => 'iso_admin_' . uniqid() . '@example.com',
        'password' => Hash::make('SecretPass123!'),
        'role' => 'superadmin',
    ]);

    return [$merchantOwner, $merchant, $customer, $admin];
}

/**
 * Sync the test client's cookie jar & XSRF header from a response and clear
 * cached in-memory guard instances so the next request resolves solely from session.
 */
function syncSessionFromResponse($test, TestResponse $response): array
{
    $cookieName = config('session.cookie');
    $sessionCookie = $response->getCookie($cookieName)?->getValue();
    $xsrfToken = $response->getCookie('XSRF-TOKEN')?->getValue();

    if ($sessionCookie !== null) {
        $test->withCookie($cookieName, $sessionCookie);
    }

    if ($xsrfToken !== null) {
        $test->withCookie('XSRF-TOKEN', $xsrfToken);
        $test->withHeader('X-XSRF-TOKEN', $xsrfToken);
    }

    Auth::forgetGuards();

    return [$sessionCookie, $xsrfToken];
}

test('merchant, customer, and superadmin can log in together, session id rotates on login, and each me returns its own user', function () {
    [$merchantOwner, , $customer, $admin] = createGuardTestUsers();

    // Initialize session & CSRF cookie
    $csrfRes = $this->get('/sanctum/csrf-cookie');
    $csrfRes->assertStatus(204);
    [$initialSessionId] = syncSessionFromResponse($this, $csrfRes);
    expect($initialSessionId)->not->toBeNull();

    // 1. Merchant logs in -> session ID regenerates (fixation protection)
    $merchantLoginRes = $this->postJson('/api/login/merchant', [
        'email' => $merchantOwner->email,
        'password' => 'SecretPass123!',
    ]);
    $merchantLoginRes->assertStatus(200);
    [$afterMerchantSessionId] = syncSessionFromResponse($this, $merchantLoginRes);
    expect($afterMerchantSessionId)->not->toBeNull()
        ->and($afterMerchantSessionId)->not->toBe($initialSessionId);

    // 2. Customer logs in on same session cookie -> session ID regenerates, merchant stays logged in
    $customerLoginRes = $this->postJson('/api/login/customer', [
        'email' => $customer->email,
        'password' => 'SecretPass123!',
    ]);
    $customerLoginRes->assertStatus(200);
    [$afterCustomerSessionId] = syncSessionFromResponse($this, $customerLoginRes);
    expect($afterCustomerSessionId)->not->toBeNull()
        ->and($afterCustomerSessionId)->not->toBe($afterMerchantSessionId);

    // 3. Superadmin logs in on same session cookie -> session ID regenerates, merchant & customer stay logged in
    $adminLoginRes = $this->postJson('/api/login/admin', [
        'email' => $admin->email,
        'password' => 'SecretPass123!',
    ]);
    $adminLoginRes->assertStatus(200);
    [$afterAdminSessionId] = syncSessionFromResponse($this, $adminLoginRes);
    expect($afterAdminSessionId)->not->toBeNull()
        ->and($afterAdminSessionId)->not->toBe($afterCustomerSessionId);

    // All three /me endpoints resolve from the single shared session cookie and return their own user
    $this->getJson('/api/merchant/me')
        ->assertStatus(200)
        ->assertJsonPath('user.id', $merchantOwner->id);

    $this->getJson('/api/customer/me')
        ->assertStatus(200)
        ->assertJsonPath('data.id', $customer->id);

    $this->getJson('/api/admin/me')
        ->assertStatus(200)
        ->assertJsonPath('data.id', $admin->id);
});

test('logging out customer leaves merchant and superadmin logged in with unchanged CSRF token and session cookie value', function () {
    [$merchantOwner, , $customer, $admin] = createGuardTestUsers();

    $csrfRes = $this->get('/sanctum/csrf-cookie')->assertStatus(204);
    syncSessionFromResponse($this, $csrfRes);

    $mRes = $this->postJson('/api/login/merchant', [
        'email' => $merchantOwner->email,
        'password' => 'SecretPass123!',
    ])->assertStatus(200);
    syncSessionFromResponse($this, $mRes);

    $cRes = $this->postJson('/api/login/customer', [
        'email' => $customer->email,
        'password' => 'SecretPass123!',
    ])->assertStatus(200);
    syncSessionFromResponse($this, $cRes);

    $aRes = $this->postJson('/api/login/admin', [
        'email' => $admin->email,
        'password' => 'SecretPass123!',
    ])->assertStatus(200);
    [$sessionCookieBefore, $xsrfBefore] = syncSessionFromResponse($this, $aRes);
    $csrfTokenBefore = session()->token();

    // Logout customer only
    $logoutRes = $this->postJson('/api/logout/customer');
    $logoutRes->assertStatus(200);
    [$sessionCookieAfter, $xsrfAfter] = syncSessionFromResponse($this, $logoutRes);
    $csrfTokenAfter = session()->token();

    expect($sessionCookieAfter)->toBe($sessionCookieBefore)
        ->and($csrfTokenAfter)->toBe($csrfTokenBefore)
        ->and($xsrfAfter)->toBe($xsrfBefore);

    // Customer is now 401; merchant and superadmin remain 200 on the same session cookie
    $this->getJson('/api/customer/me')->assertStatus(401);

    $this->getJson('/api/merchant/me')
        ->assertStatus(200)
        ->assertJsonPath('user.id', $merchantOwner->id);

    $this->getJson('/api/admin/me')
        ->assertStatus(200)
        ->assertJsonPath('data.id', $admin->id);
});

test('logging out superadmin leaves merchant and customer logged in with unchanged CSRF token and session cookie value', function () {
    [$merchantOwner, , $customer, $admin] = createGuardTestUsers();

    $csrfRes = $this->get('/sanctum/csrf-cookie')->assertStatus(204);
    syncSessionFromResponse($this, $csrfRes);

    $mRes = $this->postJson('/api/login/merchant', [
        'email' => $merchantOwner->email,
        'password' => 'SecretPass123!',
    ])->assertStatus(200);
    syncSessionFromResponse($this, $mRes);

    $cRes = $this->postJson('/api/login/customer', [
        'email' => $customer->email,
        'password' => 'SecretPass123!',
    ])->assertStatus(200);
    syncSessionFromResponse($this, $cRes);

    $aRes = $this->postJson('/api/login/admin', [
        'email' => $admin->email,
        'password' => 'SecretPass123!',
    ])->assertStatus(200);
    [$sessionCookieBefore, $xsrfBefore] = syncSessionFromResponse($this, $aRes);
    $csrfTokenBefore = session()->token();

    // Logout superadmin only
    $logoutRes = $this->postJson('/api/logout/admin');
    $logoutRes->assertStatus(200);
    [$sessionCookieAfter, $xsrfAfter] = syncSessionFromResponse($this, $logoutRes);
    $csrfTokenAfter = session()->token();

    expect($sessionCookieAfter)->toBe($sessionCookieBefore)
        ->and($csrfTokenAfter)->toBe($csrfTokenBefore)
        ->and($xsrfAfter)->toBe($xsrfBefore);

    // Superadmin is now 401; merchant and customer remain 200 on the same session cookie
    $this->getJson('/api/admin/me')->assertStatus(401);

    $this->getJson('/api/merchant/me')
        ->assertStatus(200)
        ->assertJsonPath('user.id', $merchantOwner->id);

    $this->getJson('/api/customer/me')
        ->assertStatus(200)
        ->assertJsonPath('data.id', $customer->id);
});

test('customer-only session gets 401 on admin and merchant endpoints', function () {
    [, , $customer] = createGuardTestUsers();

    $csrfRes = $this->get('/sanctum/csrf-cookie')->assertStatus(204);
    syncSessionFromResponse($this, $csrfRes);

    $cRes = $this->postJson('/api/login/customer', [
        'email' => $customer->email,
        'password' => 'SecretPass123!',
    ])->assertStatus(200);
    syncSessionFromResponse($this, $cRes);

    $this->getJson('/api/admin/me')->assertStatus(401);
    $this->getJson('/api/admin/stats')->assertStatus(401);
    $this->getJson('/api/merchant/me')->assertStatus(401);
    $this->getJson('/api/merchant/dashboard')->assertStatus(401);
});

test('merchant-only session gets 401 on customer and admin endpoints', function () {
    [$merchantOwner] = createGuardTestUsers();

    $csrfRes = $this->get('/sanctum/csrf-cookie')->assertStatus(204);
    syncSessionFromResponse($this, $csrfRes);

    $mRes = $this->postJson('/api/login/merchant', [
        'email' => $merchantOwner->email,
        'password' => 'SecretPass123!',
    ])->assertStatus(200);
    syncSessionFromResponse($this, $mRes);

    $this->getJson('/api/customer/me')->assertStatus(401);
    $this->getJson('/api/customer/wallet')->assertStatus(401);
    $this->getJson('/api/admin/me')->assertStatus(401);
    $this->getJson('/api/admin/stats')->assertStatus(401);
});

test('customer register logs in on customer guard only and keeps existing merchant and superadmin sessions active', function () {
    [$merchantOwner, , , $admin] = createGuardTestUsers();

    $csrfRes = $this->get('/sanctum/csrf-cookie')->assertStatus(204);
    syncSessionFromResponse($this, $csrfRes);

    $mRes = $this->postJson('/api/login/merchant', [
        'email' => $merchantOwner->email,
        'password' => 'SecretPass123!',
    ])->assertStatus(200);
    syncSessionFromResponse($this, $mRes);

    $aRes = $this->postJson('/api/login/admin', [
        'email' => $admin->email,
        'password' => 'SecretPass123!',
    ])->assertStatus(200);
    [$sessionCookieBeforeRegister] = syncSessionFromResponse($this, $aRes);

    $regRes = $this->postJson('/api/register/customer', [
        'name' => 'Newly Registered Customer',
        'email' => 'new_cust_' . uniqid() . '@example.com',
        'password' => 'SecretPass123!',
        'password_confirmation' => 'SecretPass123!',
        'phone' => '98' . rand(10000000, 99999999),
    ]);

    $regRes->assertStatus(201);
    $newCustomerId = $regRes->json('data.id');
    [$sessionCookieAfterRegister] = syncSessionFromResponse($this, $regRes);

    // Session ID rotated on register while merchant & superadmin guards stayed logged in, and web guard untouched
    expect($sessionCookieAfterRegister)->not->toBeNull()
        ->and($sessionCookieAfterRegister)->not->toBe($sessionCookieBeforeRegister);

    $this->getJson('/api/customer/me')
        ->assertStatus(200)
        ->assertJsonPath('data.id', $newCustomerId);

    $this->getJson('/api/merchant/me')
        ->assertStatus(200)
        ->assertJsonPath('user.id', $merchantOwner->id);

    $this->getJson('/api/admin/me')
        ->assertStatus(200)
        ->assertJsonPath('data.id', $admin->id);

    expect(Auth::guard('customer')->id())->toBe($newCustomerId)
        ->and(Auth::guard('merchant')->id())->toBe($merchantOwner->id)
        ->and(Auth::guard('superadmin')->id())->toBe($admin->id)
        ->and(Auth::guard('web')->check())->toBeFalse();
});
