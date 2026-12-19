<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDonationProofRequest;
use App\Http\Requests\StoreDonationReviewRequest;
use App\Models\Donation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;

class DonationPaymentController extends Controller
{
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
            ->where(function (Builder $query): void {
                $query->whereNull('payment_proof_path')
                    ->orWhereNotNull('payment_proof_rejection_reason');
            })
            ->update([
                'payment_proof_path' => $proofPath,
                'payment_submitted_at' => now(),
                'payment_proof_rejection_reason' => null,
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
