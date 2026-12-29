<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\RegisterTenantOwner;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterTenantRequest;
use App\Http\Resources\AuthUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function register(RegisterTenantRequest $request, RegisterTenantOwner $registerTenantOwner): JsonResponse
    {
        /** @var array{name: string, email: string, password: string, tenant_name: string, shop_name: string, shop_address?: ?string, timezone?: string} $attributes */
        $attributes = $request->validated();
        $user = $registerTenantOwner->handle($attributes);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return AuthUserResource::make($user)->response()->setStatusCode(201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->safe()->only(['email', 'password']);

        if (! Auth::guard('web')->attempt($credentials)) {
            return response()->json(['message' => 'Les identifiants fournis sont incorrects.'], 422);
        }

        $request->session()->regenerate();
        $user = Auth::guard('web')->user();

        abort_unless($user instanceof User, 401);

        return AuthUserResource::make($user->load('tenants'))->response();
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Auth::forgetGuards();

        return response()->json(status: 204);
    }

    public function me(Request $request): AuthUserResource
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return AuthUserResource::make($user->loadMissing('tenants'));
    }
}
