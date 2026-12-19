<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDonationRequest;
use App\Models\Donation;
use App\Models\PaymentMethod;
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
        $paymentMethod = PaymentMethod::active()->findOrFail($validated['payment_method_id']);

        $user = $request->user();

        $donation = Donation::create([
            'program_id' => $program->id,
            'user_id' => $user?->id,
            'invoice' => Donation::generateInvoice(),
            'donor_name' => $validated['donor_name'] ?? $user?->name,
            'donor_email' => $validated['donor_email'] ?? $user?->email,
            'payment_method' => $paymentMethod->type,
            'payment_method_id' => $paymentMethod->id,
            'payment_details' => $paymentMethod->donationDetails(),
            'amount' => $validated['amount'],
            'message' => $validated['message'] ?? null,
            'is_anonymous' => $request->boolean('is_anonymous'),
            'status' => Donation::STATUS_PENDING,
        ]);

        return redirect()->to($this->checkoutUrl($donation))
            ->with('success', "Donasi {$donation->invoice} tercatat. Silakan ikuti instruksi pembayaran dan unggah bukti.");
    }

    public function checkout(Donation $donation): View
    {
        $donation->load([
            'program' => fn ($query) => $query->withRaised(),
            'paymentMethod',
        ]);
        $paymentDetails = $donation->payment_details
            ?? $donation->paymentMethod?->donationDetails()
            ?? [];

        if ($paymentDetails === [] && $donation->payment_method === Donation::PAYMENT_METHOD_BANK_TRANSFER) {
            $legacyBankDetails = config('services.donation_bank', []);
            $legacyBankDetails = is_array($legacyBankDetails) ? $legacyBankDetails : [];

            if (filled($legacyBankDetails['name'] ?? null) && filled($legacyBankDetails['account_number'] ?? null)) {
                $paymentDetails = [
                    'type' => PaymentMethod::TYPE_BANK_TRANSFER,
                    'name' => $legacyBankDetails['name'],
                    'account_number' => $legacyBankDetails['account_number'],
                    'account_name' => $legacyBankDetails['account_name'] ?? null,
                    'instructions' => null,
                    'qr_image_path' => null,
                ];
            }
        }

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

        return view('pages.donation_checkout', compact('donation', 'paymentDetails', 'proofUrl', 'reviewUrl'));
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
