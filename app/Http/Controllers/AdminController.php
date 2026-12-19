<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProgramRequest;
use App\Models\Category;
use App\Models\Distribution;
use App\Models\Donation;
use App\Models\Program;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    public function index(): View
    {
        $stats = [
            'total_raised' => Donation::success()->sum('amount'),
            'pending_count' => Donation::where('status', Donation::STATUS_PENDING)->count(),
            'active_program_count' => Program::active()->count(),
            'donor_count' => User::where('role', User::ROLE_DONOR)->count(),
        ];
        $recentDonations = Donation::with('program')
            ->latest()
            ->limit(10)
            ->get();

        return view('pages.admin', compact('stats', 'recentDonations'));
    }

    public function donasi(Request $request): View
    {
        $querySearch = $request->query('q');
        $search = is_string($querySearch) ? trim($querySearch) : '';
        $status = $request->query('status');

        $donations = Donation::query()
            ->with(['program', 'user'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('invoice', 'like', "%{$search}%")
                        ->orWhere('donor_name', 'like', "%{$search}%")
                        ->orWhere('donor_email', 'like', "%{$search}%")
                        ->orWhereHas('program', fn ($programQuery) => $programQuery->where('title', 'like', "%{$search}%"));
                });
            })
            ->when(
                in_array($status, [Donation::STATUS_PENDING, Donation::STATUS_SUCCESS, Donation::STATUS_FAILED], true),
                fn ($query) => $query->where('status', $status),
            )
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('pages.admin_donasi', compact('donations', 'search', 'status'));
    }

    public function donationProof(Donation $donation): StreamedResponse
    {
        $proofPath = $donation->getRawOriginal('payment_proof_path')
            ?? $donation->getRawOriginal('payment_proof');

        abort_unless(
            is_string($proofPath) && Storage::disk('local')->exists($proofPath),
            404,
        );

        return Storage::disk('local')->download(
            $proofPath,
            'bukti-'.$donation->invoice.'-'.basename($proofPath),
        );
    }

    public function paymentProof(Donation $donation)
    {
        abort_unless($donation->payment_proof, 404);

        return Storage::disk('local')->download($donation->payment_proof);
    }

    public function program(Request $request): View
    {
        $querySearch = $request->query('q');
        $search = is_string($querySearch) ? trim($querySearch) : '';
        $status = $request->query('status');
        $queryCategory = $request->query('category');
        $category = is_string($queryCategory) && ctype_digit($queryCategory) ? (int) $queryCategory : null;
        $categories = Category::orderBy('name')->get();

        $programs = Program::query()
            ->with('category')
            ->withRaised()
            ->withCount('donations')
            ->when($search !== '', fn ($query) => $query->where('title', 'like', "%{$search}%"))
            ->when(
                in_array($status, [Program::STATUS_ACTIVE, Program::STATUS_CLOSED], true),
                fn ($query) => $query->where('status', $status),
            )
            ->when($category !== null, fn ($query) => $query->where('category_id', $category))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('pages.admin_program', compact('programs', 'categories', 'search', 'status', 'category'));
    }

    public function penyaluran(Request $request): View
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        $programId = $request->query('program');
        $programId = is_string($programId) && ctype_digit($programId) ? (int) $programId : null;

        $distributions = Distribution::query()
            ->with('program')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('recipient_name', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%")
                        ->orWhereHas('program', fn ($programQuery) => $programQuery->where('title', 'like', "%{$search}%"));
                });
            })
            ->when($programId !== null, fn ($query) => $query->where('program_id', $programId))
            ->latest('distributed_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $programs = Program::query()
            ->withRaised()
            ->withSum('distributions', 'amount')
            ->orderBy('title')
            ->get();
        $successfulAmount = (int) Donation::success()->sum('amount');
        $distributedAmount = (int) Distribution::sum('amount');

        $stats = [
            'successful_amount' => $successfulAmount,
            'distributed_amount' => $distributedAmount,
            'available_amount' => max(0, $successfulAmount - $distributedAmount),
        ];

        return view('pages.admin_penyaluran', compact('distributions', 'programs', 'stats', 'search', 'programId'));
    }

    public function storeDistribution(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'program_id' => ['required', 'exists:programs,id'],
            'recipient_name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'integer', 'min:1'],
            'distributed_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'proof' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'program_id.required' => 'Program bantuan wajib dipilih.',
            'program_id.exists' => 'Program bantuan tidak ditemukan.',
            'recipient_name.required' => 'Nama penerima wajib diisi.',
            'recipient_name.max' => 'Nama penerima maksimal 255 karakter.',
            'amount.required' => 'Nominal penyaluran wajib diisi.',
            'amount.integer' => 'Nominal penyaluran harus berupa angka.',
            'amount.min' => 'Nominal penyaluran minimal Rp 1.',
            'distributed_at.required' => 'Tanggal penyaluran wajib diisi.',
            'distributed_at.date' => 'Tanggal penyaluran tidak valid.',
            'proof.image' => 'Bukti penyaluran harus berupa gambar.',
            'proof.mimes' => 'Bukti penyaluran hanya boleh JPG, JPEG, PNG, atau WEBP.',
            'proof.max' => 'Ukuran bukti penyaluran maksimal 2 MB.',
        ]);

        $program = Program::query()->withRaised()->withSum('distributions', 'amount')->findOrFail($validated['program_id']);
        $availableAmount = max(0, $program->raisedAmount() - (int) ($program->distributions_sum_amount ?? 0));

        if ((int) $validated['amount'] > $availableAmount) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal penyaluran melebihi dana tersedia sebesar '.Program::rupiah($availableAmount).'.',
            ]);
        }

        $proofPath = null;
        if ($request->hasFile('proof')) {
            $proofPath = $request->file('proof')->store('distributions', 'public');
        }

        Distribution::create([
            'program_id' => $program->id,
            'recipient_name' => $validated['recipient_name'],
            'amount' => $validated['amount'],
            'distributed_at' => $validated['distributed_at'],
            'notes' => $validated['notes'] ?? null,
            'proof_path' => $proofPath,
        ]);

        return back()->with('success', 'Penyaluran bantuan berhasil dicatat.');
    }

    public function destroyDistribution(Distribution $distribution): RedirectResponse
    {
        $proofPath = $distribution->getRawOriginal('proof_path');
        $distribution->delete();

        if ($proofPath && ! Str::startsWith($proofPath, ['http://', 'https://'])) {
            Storage::disk('public')->delete($proofPath);
        }

        return back()->with('success', 'Catatan penyaluran berhasil dihapus.');
    }

    public function donatur(Request $request): View
    {
        $querySearch = $request->query('q');
        $search = is_string($querySearch) ? trim($querySearch) : '';
        $donors = User::query()
            ->where('role', User::ROLE_DONOR)
            ->withCount('donations')
            ->withSum([
                'donations as successful_donations_amount' => fn ($query) => $query->where('status', Donation::STATUS_SUCCESS),
            ], 'amount')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('pages.admin_donatur', compact('donors', 'search'));
    }

    public function laporan(): View
    {
        $stats = [
            'successful_amount' => Donation::success()->sum('amount'),
            'pending_amount' => Donation::where('status', Donation::STATUS_PENDING)->sum('amount'),
            'donor_count' => User::where('role', User::ROLE_DONOR)->count(),
            'distributed_amount' => Distribution::sum('amount'),
        ];
        $monthlyReports = collect(range(5, 0))->map(function (int $monthsAgo): array {
            $month = now()->startOfMonth()->subMonths($monthsAgo);
            $totals = Donation::query()
                ->selectRaw('status, SUM(amount) as total, COUNT(*) as transactions')
                ->whereBetween('created_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
                ->groupBy('status')
                ->get()
                ->keyBy('status');

            return [
                'period' => $month->locale('id')->isoFormat('MMMM YYYY'),
                'success' => (int) ($totals->get(Donation::STATUS_SUCCESS)?->total ?? 0),
                'pending' => (int) ($totals->get(Donation::STATUS_PENDING)?->total ?? 0),
                'transactions' => (int) $totals->sum('transactions'),
            ];
        });

        return view('pages.admin_laporan', compact('stats', 'monthlyReports'));
    }

    public function storeProgram(ProgramRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        unset($validated['image']);

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store('programs', 'public');
        }

        Program::create($validated);

        return back()->with('success', 'Program berhasil dibuat.');
    }

    public function updateProgram(ProgramRequest $request, Program $program): RedirectResponse
    {
        $validated = $request->validated();
        unset($validated['image']);

        if ($request->hasFile('image')) {
            $previousImage = $program->getRawOriginal('image');
            $validated['image'] = $request->file('image')->store('programs', 'public');
            $program->update($validated);

            if ($previousImage && ! Str::startsWith($previousImage, ['http://', 'https://'])) {
                Storage::disk('public')->delete($previousImage);
            }
        } else {
            $program->update($validated);
        }

        return back()->with('success', 'Program berhasil diperbarui.');
    }

    public function destroyProgram(Program $program): RedirectResponse
    {
        DB::transaction(function () use ($program): void {
            $lockedProgram = Program::query()
                ->whereKey($program->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if(
                $lockedProgram->donations()->exists(),
                409,
                'Program tidak dapat dihapus karena sudah memiliki riwayat donasi.',
            );

            $lockedProgram->delete();
        });

        return back()->with('success', 'Program berhasil dihapus.');
    }

    public function updateDonation(Request $request, Donation $donation): RedirectResponse
    {
        $rejectionReasonField = 'rejection_reason_'.$donation->id;
        $validated = $request->validate([
            'status' => ['required', 'in:success,failed,proof_rejected'],
            $rejectionReasonField => ['required_if:status,proof_rejected', 'nullable', 'string', 'max:500'],
        ], [
            $rejectionReasonField.'.required_if' => 'Alasan bukti perlu diperbaiki wajib diisi.',
            $rejectionReasonField.'.max' => 'Alasan maksimal 500 karakter.',
        ]);

        DB::transaction(function () use ($donation, $validated, $rejectionReasonField): void {
            $lockedDonation = Donation::query()
                ->whereKey($donation->id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedDonation->status === Donation::STATUS_PENDING, 409);

            if ($validated['status'] === Donation::STATUS_SUCCESS) {
                if (filled($lockedDonation->payment_proof_rejection_reason)) {
                    throw ValidationException::withMessages([
                        'status' => 'Bukti terbaru belum diunggah setelah bukti sebelumnya ditolak.',
                    ]);
                }

                if (
                    ! $lockedDonation->payment_proof_path
                    || ! Storage::disk('local')->exists($lockedDonation->payment_proof_path)
                ) {
                    throw ValidationException::withMessages([
                        'status' => 'Pembayaran belum dapat dikonfirmasi karena bukti transfer belum tersedia.',
                    ]);
                }

                $lockedDonation->markAsPaid();

                return;
            }

            if ($validated['status'] === 'proof_rejected') {
                if (
                    ! $lockedDonation->payment_proof_path
                    || ! Storage::disk('local')->exists($lockedDonation->payment_proof_path)
                ) {
                    throw ValidationException::withMessages([
                        'status' => 'Tidak ada bukti transfer yang dapat ditolak.',
                    ]);
                }

                $lockedDonation->payment_proof_rejection_reason = $validated[$rejectionReasonField];
                $lockedDonation->save();

                return;
            }

            $lockedDonation->update([
                'status' => Donation::STATUS_FAILED,
                'paid_at' => null,
                'payment_proof_rejection_reason' => null,
            ]);
        });

        return back()->with('success', 'Status donasi berhasil diperbarui.');
    }
}
