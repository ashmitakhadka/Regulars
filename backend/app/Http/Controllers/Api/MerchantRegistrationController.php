<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MerchantRegistrationRequest;
use App\Http\Requests\MerchantLoginRequest;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use App\Models\Merchant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;


class MerchantRegistrationController extends Controller
{
    public function store(MerchantRegistrationRequest $request)
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated) {

            // Create merchant user account
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => 'merchant',
            ]);

            // Generate unique business slug
            $slug = Str::slug($validated['business_name']);

            $originalSlug = $slug;
            $count = 1;

            while (Merchant::where('slug', $slug)->exists()) {
                $slug = $originalSlug . '-' . $count;
                $count++;
            }

            // Create merchant profile
            $user->merchant()->create([
                'business_name' => $validated['business_name'],
                'slug' => $slug,
                'phone' => $validated['phone'],
                'address' => $validated['address'],
                'description' => $validated['description'] ?? null,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Merchant registered successfully. Please log in.',
        ], 201);
    }

  public function login(MerchantLoginRequest $request)
{
    $credentials = $request->validated();

    $user = User::where('email', $credentials['email'])->first();

    if (!$user || !Hash::check($credentials['password'], $user->password)) {
        return response()->json([
            'success' => false,
            'message' => 'Invalid email or password.',
        ], 401);
    }

    if ($user->role !== 'merchant') {
        return response()->json([
            'success' => false,
            'message' => 'This account is not registered as a merchant.',
        ], 403);
    }

    $merchant = Merchant::where('user_id', $user->id)->first();

    if (!$merchant || $merchant->status !== 'active') {
        return response()->json([
            'success' => false,
            'message' => 'Your merchant account is not active.',
        ], 403);
    }

    // Log in using Laravel's session guard
    Auth::guard('merchant')->login($user);

    // Regenerate session ID for security
    $request->session()->regenerate();

    return response()->json([
        'success' => true,
        'message' => 'Merchant login successful!',
        'user' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
        ],
        'merchant' => [
            'id' => $merchant->id,
            'business_name' => $merchant->business_name,
            'slug' => $merchant->slug,
        ],
    ], 200);
}

public function logout(Request $request)
{
    Auth::guard('merchant')->logout();

    return response()->json([
        'success' => true,
        'message' => 'Merchant logged out successfully.',
    ]);
}


public function forgotPassword(Request $request)
{
    $request->validate([
        'email' => 'required|email',
    ]);

    $merchant = User::where('email', $request->email)
        ->where('role', 'merchant')
        ->first();

    // Return a generic response if the merchant doesn't exist
    if (!$merchant) {
        return response()->json([
            'message' => 'If the account exists, a password reset link will be sent.'
        ]);
    }

    // Send password reset email
    $status = Password::broker('users')->sendResetLink([
        'email' => $request->email,
    ]);

    if ($status === Password::RESET_THROTTLED) {
        return response()->json([
            'message' => 'Please wait before requesting another reset link.'
        ], 429);
    }

    return response()->json([
        'message' => 'If the account exists, a password reset link will be sent.'
    ]);
}


public function resetPassword(Request $request)
{
    $request->validate([
        'token' => 'required',
        'email' => 'required|email',
        'password' => 'required|string|min:8|confirmed',
    ]);

    $status = Password::broker('users')->reset(
        $request->only('email', 'password', 'password_confirmation', 'token'),

        function ($user) use ($request) {

            if ($user->role !== 'merchant') {
                throw ValidationException::withMessages([
                    'email' => ['This reset link is not valid for a merchant account.'],
                ]);
            }

            $user->password = $request->password;
            $user->setRememberToken(Str::random(60));
            $user->save();
        }
    );

    if ($status === Password::PASSWORD_RESET) {
        return response()->json([
            'message' => 'Your password has been reset successfully.'
        ]);
    }

    return response()->json([
        'message' => 'Invalid or expired password reset link.'
    ], 400);
}
}
