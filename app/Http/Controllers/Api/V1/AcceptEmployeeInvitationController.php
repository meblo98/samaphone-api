<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\AcceptEmployeeInvitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\AcceptEmployeeInvitationRequest;
use App\Http\Resources\AuthUserResource;
use Illuminate\Support\Facades\Auth;

class AcceptEmployeeInvitationController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(AcceptEmployeeInvitationRequest $request, AcceptEmployeeInvitation $acceptInvitation): AuthUserResource
    {
        $attributes = $request->validated();
        $user = $acceptInvitation->handle(
            $attributes['token'],
            $attributes['name'] ?? null,
            $attributes['password'] ?? null,
        );
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return AuthUserResource::make($user->loadMissing('tenants'));
    }
}
