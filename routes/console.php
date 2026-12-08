<?php

use App\Http\Controllers\WebhookController;
use App\Models\ActivityBooking;
use App\Models\DriverServiceBooking;
use App\Models\Order;
use App\Services\DisplayCurrency;
use App\Services\DokuClient;
use App\Services\DokuConfiguration;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('currency:refresh', function (DisplayCurrency $currency): void {
    $snapshot = $currency->refresh();
    $this->info('Exchange rates updated: '.$snapshot['date']);
})->purpose('Refresh IDR display exchange rates for USD and GBP');

Schedule::command('currency:refresh')->dailyAt('17:00')->timezone('UTC')->withoutOverlapping();

Artisan::command('doku:reconcile {invoice}', function (
    DokuClient $client,
    DokuConfiguration $configuration,
    WebhookController $payments,
): int {
    $invoice = (string) $this->argument('invoice');
    $payment = DB::table('doku_payments')->where('invoice_number', $invoice)->first();
    if (! $payment || ! preg_match('/^D[A-F0-9]{24}$/D', $invoice)) {
        $this->error('DOKU invoice not found.');

        return 1;
    }
    if ($payment->status === 'paid') {
        $this->info('This invoice is already paid.');

        return 0;
    }

    $secret = $payment->webhook_credential
        ? Crypt::decryptString($payment->webhook_credential)
        : $configuration->secretFor($payment->environment, $payment->client_id);
    if (blank($secret)) {
        $this->error('The credentials used to create this invoice are unavailable.');

        return 1;
    }

    $response = $client->checkStatus($invoice, [
        'environment' => $payment->environment,
        'client_id' => $payment->client_id,
        'secret_key' => $secret,
    ]);
    $amount = $response->json('order.amount');
    $status = $response->json('transaction.status');
    if ($response->json('order.invoice_number') !== $invoice || (! is_int($amount) && ! is_string($amount))
        || ! preg_match('/^\d+(\.0{1,2})?$/D', (string) $amount)
        || bccomp((string) $amount, (string) $payment->amount, 2) !== 0
        || $response->json('order.currency', 'IDR') !== 'IDR' || ! is_string($status)) {
        $this->error('DOKU returned a status that could not be matched to the invoice.');

        return 1;
    }

    if ($status === 'SUCCESS') {
        $payments->settleDokuInvoice($invoice, (string) $amount, $payment->client_id, $status);
    } elseif ($status === 'EXPIRED' && now()->gte($payment->expires_at)) {
        DB::transaction(function () use ($payment): void {
            $changed = DB::table('doku_payments')->where('id', $payment->id)
                ->whereIn('status', ['pending', 'processing', 'unknown'])
                ->update(['status' => 'expired', 'updated_at' => now()]);
            $bookingClass = $payment->booking_type;
            if ($changed && in_array($bookingClass, [Order::class, ActivityBooking::class, DriverServiceBooking::class], true)) {
                $bookingClass::query()->whereKey($payment->booking_id)
                    ->where('payment_status', 'pending')
                    ->where('payment_reference', $payment->payment_url)
                    ->update(['payment_reference' => null]);
            }
        });
    }

    $this->info('DOKU status: '.$status);

    return 0;
})->purpose('Reconcile a DOKU checkout against the provider status API');
