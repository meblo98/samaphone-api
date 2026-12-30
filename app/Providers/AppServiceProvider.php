<?php

namespace App\Providers;

use App\Models\Payment;
use App\Models\Transaction;
use App\Observers\PaymentAuditObserver;
use App\Observers\TransactionAuditObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void {}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Transaction::observe(TransactionAuditObserver::class);
        Payment::observe(PaymentAuditObserver::class);

        RateLimiter::for('login', function (Request $request): array {
            $identity = mb_strtolower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(5)->by(hash('sha256', $identity.'|'.$request->ip())),
                Limit::perMinute(30)->by('login-ip|'.$request->ip()),
            ];
        });

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perMinute(5)->by('register|'.$request->ip())
        );
    }
}
