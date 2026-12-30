<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Receipt;
use App\Models\Shop;
use App\Models\Tenant;
use App\Services\ReceiptService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ReceiptController extends Controller
{
    public function show(Request $request, ReceiptService $receiptService): Response
    {
        $tenant = $request->attributes->get(Tenant::class);
        abort_unless($tenant instanceof Tenant, 404);
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);
        $transactionPublicId = $request->route('transaction');
        abort_unless(is_string($transactionPublicId), 404);

        $transaction = $tenant->transactions()
            ->where('shop_id', $shop->getKey())
            ->where('public_id', $transactionPublicId)
            ->with('receipt')
            ->firstOrFail();
        $this->authorize('view', [$transaction, $shop]);
        abort_unless($transaction->status === 'confirmed', 404);

        $receipt = $transaction->receipt;
        if (! $receipt instanceof Receipt) {
            $receipt = $receiptService->issue($transaction);
        }

        $content = Pdf::loadView('receipts.transaction', [
            'snapshot' => $receipt->snapshot,
        ])->setPaper('a4')->output();

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$receipt->receipt_number.'.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
