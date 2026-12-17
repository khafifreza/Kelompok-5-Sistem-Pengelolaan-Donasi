<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDonationProofRequest;
use App\Http\Requests\StoreDonationReviewRequest;
use App\Models\Donation;
use App\Services\DonationPaymentService;
use App\Services\MidtransSnapClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use UnexpectedValueException;

class DonationPaymentController extends Controller
{
    public function __construct(
        private DonationPaymentService $paymentService,
        private MidtransSnapClient $midtrans,
    ) {}

    public function retry(Request $request, Donation $donation): RedirectResponse
    {
        if (
            $donation->status === Donation::STATUS_PENDING
            && $donation->midtrans_status === 'pending'
            && filled($donation->midtrans_redirect_url)
        ) {
            return redirect()->to($donation->midtrans_redirect_url);
        }

        $request->validate([
            'payment_preference' => ['required', 'string', 'in:bank_transfer,gopay,shopeepay,credit_card'],
        ], [
            'payment_preference.required' => 'Metode pembayaran wajib dipilih.',
            'payment_preference.in' => 'Metode pembayaran tidak valid.',
        ]);

        if (! $this->midtrans->isConfigured()) {
            $donation->midtrans_payment_preference = $request->string('payment_preference')->toString();
            $donation->save();

            return redirect()->to($this->checkoutUrl($donation))
                ->withErrors(['payment' => 'Pembayaran online belum dikonfigurasi.']);
        }

        try {
            $payment = $this->paymentService->startOrResume(
                $donation,
                $this->checkoutUrl($donation),
                $request->string('payment_preference')->toString(),
            );

            return redirect()->to($payment->midtrans_redirect_url ?: $this->checkoutUrl($payment));
        } catch (ConnectionException|RequestException|UnexpectedValueException) {
            return redirect()->to($this->checkoutUrl($donation))
                ->withErrors(['payment' => 'Pembayaran online belum dapat disiapkan.']);
        }
    }

    public function storeProof(StoreDonationProofRequest $request, Donation $donation): RedirectResponse
    {
        $file = $request->file('payment_proof');

        if ($file === null) {
            abort(422, 'Bukti pembayaran wajib diunggah.');
        }

        $proofPath = $file->store('payment-proofs', 'local');

        if (! is_string($proofPath)) {
            throw new RuntimeException('Bukti pembayaran gagal disimpan.');
        }

        $oldProofPath = $donation->payment_proof_path;
        $updated = Donation::query()
            ->whereKey($donation->id)
            ->where('status', Donation::STATUS_PENDING)
            ->update([
                'payment_method' => Donation::PAYMENT_METHOD_BANK_TRANSFER,
                'payment_proof_path' => $proofPath,
                'payment_submitted_at' => now(),
                'updated_at' => now(),
            ]);

        if ($updated !== 1) {
            Storage::disk('local')->delete($proofPath);
            abort(409, 'Status donasi sudah berubah. Muat ulang halaman untuk melihat status terbaru.');
        }

        if (filled($oldProofPath) && $oldProofPath !== $proofPath) {
            Storage::disk('local')->delete($oldProofPath);
        }

        return redirect()->to($this->checkoutUrl($donation))
            ->with('success', 'Bukti pembayaran diterima. Donasi menunggu verifikasi admin.');
    }

    public function storeReview(StoreDonationReviewRequest $request, Donation $donation): RedirectResponse
    {
        $updated = Donation::query()
            ->whereKey($donation->id)
            ->where('status', Donation::STATUS_SUCCESS)
            ->whereNull('review_rating')
            ->update([
                'review_rating' => $request->validated('rating'),
                'review_comment' => $request->validated('comment'),
                'reviewed_at' => now(),
                'updated_at' => now(),
            ]);

        if ($updated !== 1) {
            return back()->withErrors([
                'review' => 'Ulasan ini sudah dikirim atau pembayaran belum berhasil.',
            ]);
        }

        return redirect()->to($this->checkoutUrl($donation))
            ->with('success', 'Terima kasih, ulasan Anda sudah ditampilkan di beranda.');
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
