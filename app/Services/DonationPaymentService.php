<?php

namespace App\Services;

use App\Models\Donation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

class DonationPaymentService
{
    public function __construct(private MidtransSnapClient $midtrans) {}

    /**
     * @throws ConnectionException
     * @throws RequestException
     * @throws UnexpectedValueException
     */
    public function startOrResume(
        Donation $donation,
        string $finishUrl,
        ?string $paymentPreference = null,
    ): Donation {
        [$paymentDonation, $shouldCreate] = DB::transaction(function () use ($donation, $paymentPreference): array {
            $lockedDonation = Donation::query()
                ->whereKey($donation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedDonation->status !== Donation::STATUS_PENDING) {
                return [$lockedDonation, false];
            }

            $terminalStatuses = ['cancel', 'deny', 'error', 'expire', 'failure'];
            $canStartNewAttempt = $lockedDonation->midtrans_attempt === 0
                || in_array($lockedDonation->midtrans_status, $terminalStatuses, true);

            if (! $canStartNewAttempt) {
                return [$lockedDonation, false];
            }

            $attempt = $lockedDonation->midtrans_attempt + 1;
            $orderId = $lockedDonation->invoice.'-'.$attempt;
            $paymentPreference = $paymentPreference
                ?? $lockedDonation->midtrans_payment_preference
                ?? Donation::PAYMENT_PREFERENCE_BANK_TRANSFER;

            $lockedDonation->fill([
                'midtrans_order_id' => $orderId,
                'midtrans_snap_token' => null,
                'midtrans_redirect_url' => null,
                'midtrans_status' => 'creating',
                'midtrans_attempt' => $attempt,
                'midtrans_payment_preference' => $paymentPreference,
                'payment_method' => Donation::PAYMENT_METHOD_MIDTRANS,
            ])->save();

            return [$lockedDonation, true];
        });

        if (! $shouldCreate) {
            return $paymentDonation;
        }

        try {
            $transaction = $this->midtrans->createTransaction(
                $paymentDonation->loadMissing('program'),
                $paymentDonation->midtrans_order_id,
                $finishUrl,
                $paymentDonation->midtrans_payment_preference,
            );
        } catch (ConnectionException|RequestException|UnexpectedValueException $exception) {
            Donation::query()
                ->whereKey($paymentDonation->id)
                ->where('midtrans_order_id', $paymentDonation->midtrans_order_id)
                ->where('midtrans_status', 'creating')
                ->update(['midtrans_status' => $this->failureStatus($exception)]);

            throw $exception;
        }

        return DB::transaction(function () use ($paymentDonation, $transaction): Donation {
            $lockedDonation = Donation::query()
                ->whereKey($paymentDonation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedDonation->midtrans_order_id === $paymentDonation->midtrans_order_id) {
                $lockedDonation->midtrans_snap_token = $transaction['token'];
                $lockedDonation->midtrans_redirect_url = $transaction['redirect_url'];

                if ($lockedDonation->midtrans_status === 'creating') {
                    $lockedDonation->midtrans_status = 'pending';
                }

                $lockedDonation->save();
            }

            return $lockedDonation;
        });
    }

    /**
     * @param  array<string, mixed>  $notification
     */
    public function applyNotification(array $notification): bool
    {
        $orderId = $notification['order_id'];
        $grossAmount = $this->normalizeAmount($notification['gross_amount']);

        return DB::transaction(function () use ($notification, $orderId, $grossAmount): bool {
            $donation = Donation::query()
                ->where('midtrans_order_id', $orderId)
                ->lockForUpdate()
                ->first();

            if (
                ! $donation
                || $grossAmount !== number_format($donation->amount, 2, '.', '')
            ) {
                return false;
            }

            if ($donation->status === Donation::STATUS_SUCCESS) {
                return true;
            }

            $transactionStatus = $notification['transaction_status'];
            $donation->midtrans_status = $transactionStatus;
            $donation->midtrans_transaction_id = $notification['transaction_id'] ?? $donation->midtrans_transaction_id;
            $donation->midtrans_payment_type = $notification['payment_type'] ?? $donation->midtrans_payment_type;

            if (
                $transactionStatus === 'settlement'
                || ($transactionStatus === 'capture' && ($notification['fraud_status'] ?? null) === 'accept')
            ) {
                $donation->status = Donation::STATUS_SUCCESS;
                $donation->paid_at = now();
            }

            $donation->save();

            return true;
        });
    }

    private function normalizeAmount(string $amount): ?string
    {
        if (! preg_match('/\A\d+(?:\.\d{1,2})?\z/', $amount)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        $whole = ltrim($whole, '0');

        return ($whole === '' ? '0' : $whole).'.'.str_pad($fraction, 2, '0');
    }

    private function failureStatus(ConnectionException|RequestException|UnexpectedValueException $exception): string
    {
        if (
            $exception instanceof RequestException
            && $exception->response->status() >= 400
            && $exception->response->status() < 500
        ) {
            return 'error';
        }

        return 'unknown';
    }
}
