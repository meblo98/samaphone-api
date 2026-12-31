<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreateEmployeeInvitation;
use App\Actions\ResendEmployeeInvitation;
use App\Actions\RevokeEmployeeInvitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEmployeeInvitationRequest;
use App\Http\Resources\EmployeeInvitationResource;
use App\Models\EmployeeInvitation;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EmployeeInvitationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $this->authorize('manageTeam', $shop);

        $invitations = $tenant->employeeInvitations()
            ->whereHas('shops', fn ($query) => $query->whereKey($shop->getKey()))
            ->with('shops')
            ->orderByDesc('created_at')
            ->paginate(min(max($request->integer('per_page', 20), 1), 100));

        return EmployeeInvitationResource::collection($invitations);
    }

    public function store(StoreEmployeeInvitationRequest $request, CreateEmployeeInvitation $createInvitation): JsonResponse
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $user = $this->user($request);
        $attributes = $request->validated();
        $invitation = $createInvitation->handle($tenant, $shop, $user, [
            'email' => $attributes['email'],
            'role' => $attributes['role'],
            'shop_ids' => $attributes['shop_ids'] ?? [$shop->public_id],
        ]);

        return EmployeeInvitationResource::make($invitation)->response()->setStatusCode(201);
    }

    public function resend(Request $request, ResendEmployeeInvitation $resendInvitation): EmployeeInvitationResource
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $user = $this->user($request);
        $this->authorize('manageTeam', $shop);
        $invitation = $this->invitation($request, $tenant, $shop);

        return EmployeeInvitationResource::make($resendInvitation->handle($tenant, $user, $invitation));
    }

    public function destroy(Request $request, RevokeEmployeeInvitation $revokeInvitation): JsonResponse
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $user = $this->user($request);
        $this->authorize('manageTeam', $shop);
        $invitation = $this->invitation($request, $tenant, $shop);
        $revokeInvitation->handle($tenant, $user, $invitation);

        return response()->json(status: 204);
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get(Tenant::class);
        abort_unless($tenant instanceof Tenant, 404);

        return $tenant;
    }

    private function shop(Request $request): Shop
    {
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);

        return $shop;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function invitation(Request $request, Tenant $tenant, Shop $shop): EmployeeInvitation
    {
        $publicId = $request->route('invitation');
        abort_unless(is_string($publicId), 404);

        return $tenant->employeeInvitations()
            ->where('public_id', $publicId)
            ->whereHas('shops', fn ($query) => $query->whereKey($shop->getKey()))
            ->with('shops')
            ->firstOrFail();
    }
}
