<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AuditLogIndexRequest;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Models\Shop;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuditLogController extends Controller
{
    public function index(AuditLogIndexRequest $request): AnonymousResourceCollection
    {
        $tenant = $request->attributes->get(Tenant::class);
        abort_unless($tenant instanceof Tenant, 404);
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);
        $this->authorize('viewAny', [AuditLog::class, $shop]);
        $filters = $request->validated();

        $logs = $tenant->auditLogs()
            ->where('shop_id', $shop->getKey())
            ->with('actor')
            ->when(isset($filters['action']) && is_string($filters['action']), fn (Builder $query) => $query->where('action', $filters['action']))
            ->when(isset($filters['subject_type']) && is_string($filters['subject_type']), fn (Builder $query) => $query->where('subject_type', $filters['subject_type']))
            ->when(isset($filters['date_from']) && is_string($filters['date_from']), fn (Builder $query) => $query->whereDate('occurred_at', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']) && is_string($filters['date_to']), fn (Builder $query) => $query->whereDate('occurred_at', '<=', $filters['date_to']))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return AuditLogResource::collection($logs);
    }
}
