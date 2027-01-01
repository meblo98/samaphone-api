<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $tenant = $request->attributes->get(Tenant::class);
        abort_unless($tenant instanceof Tenant, 404);
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);
        $this->authorize('viewDashboard', [Transaction::class, $shop]);

        $startOfDay = now()->startOfDay();
        $endOfDay = now()->endOfDay();
        $sales = $tenant->transactions()
            ->where('shop_id', $shop->getKey())
            ->where('status', 'confirmed')
            ->whereBetween('occurred_at', [$startOfDay, $endOfDay]);
        $retailAndWholesale = clone $sales;
        $retailAndWholesale->whereIn('type', ['retail_sale', 'wholesale_sale']);
        $exchangeSales = clone $sales;
        $exchangeSales->where('type', 'exchange')->where('outgoing_amount', '>', 0);

        $salesAmount = (int) $retailAndWholesale->sum('total_amount') + (int) $exchangeSales->sum('outgoing_amount');
        $salesCount = $retailAndWholesale->count() + $exchangeSales->count();
        $devicesInStock = $tenant->devices()
            ->where('shop_id', $shop->getKey())
            ->where('status', 'in_stock')
            ->count();
        $openReceivables = (int) $tenant->receivables()
            ->where('shop_id', $shop->getKey())
            ->where('status', 'open')
            ->sum('outstanding_amount');
        $refundsAmount = (int) $tenant->payments()
            ->where('shop_id', $shop->getKey())
            ->where('kind', 'refund')
            ->whereBetween('paid_at', [$startOfDay, $endOfDay])
            ->sum('amount');

        $recentTransactions = $tenant->transactions()
            ->where('shop_id', $shop->getKey())
            ->with(['customer', 'supplier'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(static fn (Transaction $transaction): array => [
                'id' => $transaction->public_id,
                'reference' => $transaction->reference ?? strtoupper(substr($transaction->public_id, 0, 8)),
                'type' => $transaction->type,
                'status' => $transaction->status,
                'payment_status' => $transaction->payment_status,
                'counterparty_name' => match (true) {
                    $transaction->customer instanceof Customer => $transaction->customer->name,
                    $transaction->supplier instanceof Supplier => $transaction->supplier->name,
                    default => $transaction->counterparty_name,
                },
                'total_amount' => $transaction->total_amount,
                'incoming_amount' => $transaction->incoming_amount,
                'outgoing_amount' => $transaction->outgoing_amount,
                'balance_direction' => $transaction->balance_direction,
                'occurred_at' => $transaction->occurred_at,
            ])
            ->values();

        return response()->json([
            'data' => [
                'today' => [
                    'sales_xof' => $salesAmount,
                    'sales_count' => $salesCount,
                    'devices_in_stock' => $devicesInStock,
                    'receivables_xof' => $openReceivables,
                    'refunds_xof' => $refundsAmount,
                ],
                'recent_transactions' => $recentTransactions,
            ],
        ]);
    }
}
