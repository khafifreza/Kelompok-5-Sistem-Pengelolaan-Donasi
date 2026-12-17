<?php

namespace App\Services;

use App\Models\Donation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class MidtransSnapClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.midtrans.server_key'));
    }

    /**
     * @return array{token: string, redirect_url: string}
     *
     * @throws ConnectionException
     * @throws RequestException
     * @throws UnexpectedValueException
     */
    public function createTransaction(
        Donation $donation,
        string $orderId,
        string $finishUrl,
        string $paymentPreference,
    ): array {
        $serverKey = config('services.midtrans.server_key');

        if (! is_string($serverKey) || $serverKey === '') {
            throw new UnexpectedValueException('Midtrans server key is not configured.');
        }

        $customerDetails = [
            'first_name' => mb_substr($donation->donor_name, 0, 50),
        ];

        if (filled($donation->donor_email)) {
            $customerDetails['email'] = $donation->donor_email;
        }

        $baseUrl = rtrim((string) config('services.midtrans.snap_base_url'), '/');
        $response = Http::acceptJson()
            ->asJson()
            ->withBasicAuth($serverKey, '')
            ->connectTimeout(3)
            ->timeout(15)
            ->post($baseUrl.'/snap/v1/transactions', [
                'transaction_details' => [
                    'order_id' => $orderId,
                    'gross_amount' => $donation->amount,
                ],
                'enabled_payments' => $this->enabledPayments($paymentPreference),
                'credit_card' => [
                    'secure' => true,
                ],
                'customer_details' => $customerDetails,
                'item_details' => [[
                    'id' => (string) $donation->program_id,
                    'price' => $donation->amount,
                    'quantity' => 1,
                    'name' => mb_substr($donation->program->title, 0, 50),
                ]],
                'callbacks' => [
                    'finish' => $finishUrl,
                ],
            ])
            ->throw();

        $token = $response->json('token');
        $redirectUrl = $response->json('redirect_url');
        $expectedHost = parse_url($baseUrl, PHP_URL_HOST);
        $redirectHost = is_string($redirectUrl) ? parse_url($redirectUrl, PHP_URL_HOST) : null;

        if (
            ! is_string($token)
            || $token === ''
            || ! is_string($redirectUrl)
            || filter_var($redirectUrl, FILTER_VALIDATE_URL) === false
            || parse_url($redirectUrl, PHP_URL_SCHEME) !== 'https'
            || ! is_string($expectedHost)
            || ! is_string($redirectHost)
            || strtolower($redirectHost) !== strtolower($expectedHost)
        ) {
            throw new UnexpectedValueException('Midtrans returned an invalid Snap transaction response.');
        }

        return [
            'token' => $token,
            'redirect_url' => $redirectUrl,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function enabledPayments(string $paymentPreference): array
    {
        return match ($paymentPreference) {
            Donation::PAYMENT_PREFERENCE_BANK_TRANSFER => ['bank_transfer'],
            Donation::PAYMENT_PREFERENCE_BCA_VA => ['bca_va'],
            Donation::PAYMENT_PREFERENCE_BNI_VA => ['bni_va'],
            Donation::PAYMENT_PREFERENCE_BRI_VA => ['bri_va'],
            Donation::PAYMENT_PREFERENCE_MANDIRI_BILL => ['echannel'],
            Donation::PAYMENT_PREFERENCE_PERMATA_VA => ['permata_va'],
            Donation::PAYMENT_PREFERENCE_GOPAY => ['gopay'],
            Donation::PAYMENT_PREFERENCE_SHOPEEPAY => ['shopeepay'],
            Donation::PAYMENT_PREFERENCE_QRIS => ['qris'],
            Donation::PAYMENT_PREFERENCE_CREDIT_CARD => ['credit_card'],
            default => throw new UnexpectedValueException('Unsupported Midtrans payment preference.'),
        };
    }

    /**
     * @param  array<string, mixed>  $notification
     */
    public function hasValidNotificationSignature(array $notification): bool
    {
        $serverKey = config('services.midtrans.server_key');
        $orderId = $notification['order_id'] ?? null;
        $statusCode = $notification['status_code'] ?? null;
        $grossAmount = $notification['gross_amount'] ?? null;
        $signature = $notification['signature_key'] ?? null;

        if (
            ! is_string($serverKey)
            || $serverKey === ''
            || ! is_string($orderId)
            || ! is_string($statusCode)
            || ! is_string($grossAmount)
            || ! is_string($signature)
        ) {
            return false;
        }

        $expectedSignature = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expectedSignature, strtolower($signature));
    }
}
