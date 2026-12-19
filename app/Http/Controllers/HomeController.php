<?php

namespace App\Http\Controllers;

use App\Models\Distribution;
use App\Models\Donation;
use App\Models\Program;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\URL;

class HomeController extends Controller
{
    public function index(): View
    {
        $programs = Program::active()
            ->with('category')
            ->withRaised()
            ->get()
            ->map(fn (Program $program) => $program->toCard())
            ->all();
        $reviews = Donation::query()
            ->where('status', Donation::STATUS_SUCCESS)
            ->whereNotNull('review_rating')
            ->with('program')
            ->latest('reviewed_at')
            ->latest('id')
            ->limit(8)
            ->get();
        $reviewStats = Donation::query()
            ->where('status', Donation::STATUS_SUCCESS)
            ->whereNotNull('review_rating')
            ->selectRaw('COUNT(*) as total, AVG(review_rating) as average')
            ->first();
        $reviewCount = (int) $reviewStats->total;
        $averageRating = $reviewCount > 0 ? (float) $reviewStats->average : null;
        $homeStats = [
            'raised_amount' => (int) Donation::success()->sum('amount'),
            'distributed_amount' => (int) Distribution::sum('amount'),
            'successful_donations' => Donation::success()->count(),
        ];

        return view('pages.home', compact('programs', 'reviews', 'reviewCount', 'averageRating', 'homeStats'));
    }

    public function donatur(): View
    {
        $user = request()->user();
        $userDonations = $user->donations()
            ->with('program')
            ->latest()
            ->get();

        $donations = $userDonations->map(fn (Donation $donation) => [
            'date' => $donation->created_at->locale('id')->isoFormat('D MMM YYYY'),
            'program' => $donation->program->title,
            'amount' => Program::rupiah($donation->amount),
            'status' => match ($donation->status) {
                Donation::STATUS_SUCCESS => 'Berhasil',
                Donation::STATUS_PENDING => $donation->payment_proof_path
                    ? (filled($donation->payment_proof_rejection_reason)
                        ? 'Bukti perlu diperbaiki'
                        : 'Menunggu verifikasi admin')
                    : 'Menunggu pembayaran',
                Donation::STATUS_FAILED => 'Gagal',
            },
            'status_class' => match ($donation->status) {
                Donation::STATUS_SUCCESS => 'berhasil',
                Donation::STATUS_PENDING => 'pending',
                Donation::STATUS_FAILED => 'gagal',
            },
            'payment_url' => $donation->status === Donation::STATUS_PENDING
                ? URL::temporarySignedRoute('donasi.checkout', now()->addDays(30), ['donation' => $donation])
                : null,
            'payment_action' => $donation->payment_proof_path
                ? (filled($donation->payment_proof_rejection_reason)
                    ? 'Unggah ulang bukti'
                    : 'Lihat status pembayaran')
                : 'Transfer & kirim bukti',
            'review_url' => $donation->status === Donation::STATUS_SUCCESS && $donation->review_rating === null
                ? URL::temporarySignedRoute('donasi.checkout', now()->addDays(30), ['donation' => $donation])
                : null,
        ]);
        $summary = [
            'total_amount' => (int) $userDonations
                ->where('status', Donation::STATUS_SUCCESS)
                ->sum('amount'),
            'successful_count' => $userDonations
                ->where('status', Donation::STATUS_SUCCESS)
                ->count(),
            'program_count' => $userDonations
                ->where('status', Donation::STATUS_SUCCESS)
                ->pluck('program_id')
                ->unique()
                ->count(),
        ];

        return view('pages.donatur', compact('donations', 'summary'));
    }
}
