<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDonationRequest;
use App\Models\Donation;
use App\Models\Program;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;

class DonationController extends Controller
{
    public function store(StoreDonationRequest $request, int $id): RedirectResponse
    {
        $program = Program::active()->findOrFail($id);
        $validated = $request->validated();
        $bankDetails = config('services.donation_bank', []);

        if (
            ! is_array($bankDetails)
            || blank($bankDetails['name'] ?? null)
            || blank($bankDetails['account_number'] ?? null)
            || blank($bankDetails['account_name'] ?? null)
        ) {
            return back()
                ->withErrors(['payment_method' => 'Rekening donasi belum dikonfigurasi. Silakan hubungi pengelola.'])
                ->withInput();
        }

        $user = $request->user();
        $paymentProof = $request->file('payment_proof')->store('donation-proofs', 'local');

        $donation = Donation::create([
            'program_id' => $program->id,
            'user_id' => $user?->id,
            'invoice' => Donation::generateInvoice(),
            'payment_method' => Donation::PAYMENT_METHOD_BANK_TRANSFER,
            'donor_name' => $validated['donor_name'] ?? $user?->name,
            'donor_email' => $validated['donor_email'] ?? $user?->email,
            'amount' => $validated['amount'],
            'message' => $validated['message'] ?? null,
            'is_anonymous' => $request->boolean('is_anonymous'),
            'payment_method' => $validated['payment_method'],
            'payment_proof' => $paymentProof,
            'status' => Donation::STATUS_PENDING,
        ]);

        return redirect()->to($this->checkoutUrl($donation))
            ->with('success', "Donasi {$donation->invoice} tercatat. Silakan transfer dan unggah bukti pembayaran.");
    }

    public function checkout(Donation $donation): View
    {
        $donation->load(['program' => fn ($query) => $query->withRaised()]);
        $bankDetails = config('services.donation_bank', []);
        $bankDetails = is_array($bankDetails) ? $bankDetails : [];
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

        return view('pages.donation_checkout', compact('donation', 'bankDetails', 'proofUrl', 'reviewUrl'));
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
