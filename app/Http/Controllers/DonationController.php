<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDonationRequest;
use App\Models\Donation;
use App\Models\Program;
use App\Services\DonationPaymentService;
use App\Services\MidtransSnapClient;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;
use UnexpectedValueException;

class DonationController extends Controller
{
    public function __construct(
        private DonationPaymentService $paymentService,
        private MidtransSnapClient $midtrans,
    ) {}

    public function store(StoreDonationRequest $request, int $id): RedirectResponse
    {
        $program = Program::active()->findOrFail($id);
        $validated = $request->validated();
        $midtransConfigured = $this->midtrans->isConfigured();
        $bankDetails = config('services.donation_bank', []);
        $manualTransferConfigured = is_array($bankDetails)
            && filled($bankDetails['name'] ?? null)
            && filled($bankDetails['account_number'] ?? null);

        if (! $midtransConfigured && ! $manualTransferConfigured) {
            return back()
                ->withErrors(['payment_method' => 'Pembayaran online dan transfer manual belum dikonfigurasi.'])
                ->withInput();
        }

        $user = $request->user();

        $donation = Donation::create([
            'program_id' => $program->id,
            'user_id' => $user?->id,
            'invoice' => Donation::generateInvoice(),
            'donor_name' => $validated['donor_name'] ?? $user?->name,
            'donor_email' => $validated['donor_email'] ?? $user?->email,
            'amount' => $validated['amount'],
            'message' => $validated['message'] ?? null,
            'is_anonymous' => $request->boolean('is_anonymous'),
            'payment_method' => $midtransConfigured
                ? null
                : Donation::PAYMENT_METHOD_BANK_TRANSFER,
            'status' => Donation::STATUS_PENDING,
        ]);

        if (! $midtransConfigured) {
            return redirect()->to($this->checkoutUrl($donation))
                ->with('warning', 'Pembayaran online sedang tidak tersedia. Anda dapat menggunakan transfer manual sebagai cadangan.');
        }

        try {
            $finishUrl = $this->checkoutUrl($donation);
            $payment = $this->paymentService->startOrResume(
                $donation,
                $finishUrl,
                $validated['payment_preference'] ?? Donation::PAYMENT_PREFERENCE_BANK_TRANSFER,
            );
        } catch (ConnectionException|RequestException|UnexpectedValueException $exception) {
            if ($exception instanceof RequestException && $exception->response->status() >= 400 && $exception->response->status() < 500) {
                return redirect()->to($this->checkoutUrl($donation));
            }

            return redirect()->to($this->checkoutUrl($donation));
        }

        return redirect()->to($this->checkoutUrl($payment))
            ->with('success', "Donasi {$payment->invoice} tercatat. Silakan lanjutkan pembayaran.");
    }

    public function checkout(Donation $donation): View
    {
        $donation->load(['program' => fn ($query) => $query->withRaised()]);
        $bankDetails = config('services.donation_bank', []);
        $bankDetails = is_array($bankDetails) ? $bankDetails : [];
        $manualTransferConfigured = filled($bankDetails['name'] ?? null)
            && filled($bankDetails['account_number'] ?? null);
        $terminalStatuses = ['cancel', 'deny', 'error', 'expire', 'failure'];
        $retryPaymentUrl = $donation->status === Donation::STATUS_PENDING
            && in_array($donation->midtrans_status, $terminalStatuses, true)
            ? URL::temporarySignedRoute(
                'donasi.payments.retry',
                now()->addDays(30),
                ['donation' => $donation],
            )
            : null;
        $canUseManualTransfer = $donation->status === Donation::STATUS_PENDING
            && ! filled($donation->payment_proof_path)
            && $donation->payment_submitted_at === null
            && (
                $donation->payment_method === Donation::PAYMENT_METHOD_BANK_TRANSFER
                || (
                    $donation->payment_method !== Donation::PAYMENT_METHOD_MIDTRANS
                    && $donation->midtrans_attempt === 0
                )
                || in_array($donation->midtrans_status, $terminalStatuses, true)
            )
            && $manualTransferConfigured;
        $manualPaymentUrl = $canUseManualTransfer
            && $donation->payment_method !== Donation::PAYMENT_METHOD_BANK_TRANSFER
            ? URL::temporarySignedRoute(
                'donasi.manual.store',
                now()->addDays(30),
                ['donation' => $donation],
            )
            : null;
        $proofUrl = $donation->status === Donation::STATUS_PENDING
            && $donation->payment_method !== Donation::PAYMENT_METHOD_MIDTRANS
            ? URL::temporarySignedRoute(
                'donasi.proof.store',
                now()->addDays(30),
                ['donation' => $donation],
            )
            : null;
        $reviewUrl = $donation->status === Donation::STATUS_SUCCESS && $donation->review_rating === null
            ? URL::temporarySignedRoute(
                'donasi.reviews.store',
                now()->addDays(30),
                ['donation' => $donation],
            )
            : null;

        return view('pages.donation_checkout', compact(
            'donation',
            'bankDetails',
            'proofUrl',
            'reviewUrl',
            'retryPaymentUrl',
            'manualPaymentUrl',
        ));
    }

    private function checkoutUrl(Donation $donation): string
    {
        return URL::temporarySignedRoute(
            'donasi.checkout',
            now()->addDays(30),
            ['donation' => $donation],
        );
    }
}
