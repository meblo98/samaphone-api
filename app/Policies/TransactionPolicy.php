<?php

namespace App\Policies;

use App\Models\Shop;
use App\Models\Transaction;
use App\Models\User;

class TransactionPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('transactions.view');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Transaction $transaction, Shop $shop): bool
    {
        return $transaction->tenant_id === $shop->tenant_id
            && $transaction->shop_id === $shop->getKey()
            && $this->hasShopMembership($user, $shop)
            && $user->can('transactions.view');
    }

    /**
     * Determine whether the user can create models.
     */
    public function createPurchase(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('purchases.create');
    }

    public function createRetailSale(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('sales.retail.create');
    }

    public function createWholesaleSale(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('sales.wholesale.create');
    }

    public function createExchange(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('exchanges.create');
    }

    public function viewDashboard(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('dashboard.view');
    }

    public function viewPayments(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('payments.view');
    }

    public function createPayment(User $user, Transaction $transaction, Shop $shop): bool
    {
        return $transaction->tenant_id === $shop->tenant_id
            && $transaction->shop_id === $shop->getKey()
            && $this->hasShopMembership($user, $shop)
            && $user->can('payments.create');
    }

    public function refundTransaction(User $user, Transaction $transaction, Shop $shop): bool
    {
        return $transaction->tenant_id === $shop->tenant_id
            && $transaction->shop_id === $shop->getKey()
            && $this->hasShopMembership($user, $shop)
            && $user->can('payments.refund');
    }

    public function viewReceivables(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('receivables.view');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Transaction $transaction): bool
    {
        return false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Transaction $transaction): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Transaction $transaction): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Transaction $transaction): bool
    {
        return false;
    }

    private function hasShopMembership(User $user, Shop $shop): bool
    {
        return $user->shops()
            ->whereKey($shop->getKey())
            ->where('shops.tenant_id', $shop->tenant_id)
            ->wherePivot('is_active', true)
            ->exists();
    }
}
