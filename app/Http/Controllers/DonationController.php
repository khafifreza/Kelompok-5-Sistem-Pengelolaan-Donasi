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

        if (! $this->midtrans->isConfigured()) {
            return back()
                ->withErrors(['payment_method' => 'Pembayaran online belum dikonfigurasi. Silakan hubungi pengelola.'])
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
            'status' => Donation::STATUS_PENDING,
        ]);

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
        $terminalStatuses = ['cancel', 'deny', 'error', 'expire', 'failure'];
        $retryPaymentUrl = $donation->status === Donation::STATUS_PENDING
            && in_array($donation->midtrans_status, $terminalStatuses, true)
            ? URL::temporarySignedRoute(
                'donasi.payments.retry',
                now()->addDays(30),
                ['donation' => $donation],
            )
            : null;
        $proofUrl = $donation->status === Donation::STATUS_PENDING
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

        return view('pages.donation_checkout', compact('donation', 'bankDetails', 'proofUrl', 'reviewUrl', 'retryPaymentUrl'));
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
