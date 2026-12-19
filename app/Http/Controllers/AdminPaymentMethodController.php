<?php

namespace App\Http\Controllers;

use App\Models\Donation;
use App\Models\PaymentMethod;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AdminPaymentMethodController extends Controller
{
    public function index(): View
    {
        $paymentMethods = PaymentMethod::query()
            ->where('type', PaymentMethod::TYPE_BANK_TRANSFER)
            ->orderBy('name')
            ->get();
        $qris = PaymentMethod::query()->where('qris_slot', 'primary')->first();

        return view('pages.admin_payment_methods', compact('paymentMethods', 'qris'));
    }

    public function storeBank(Request $request): RedirectResponse
    {
        PaymentMethod::create([
            ...$this->validatedBankData($request),
            'type' => PaymentMethod::TYPE_BANK_TRANSFER,
        ]);

        return back()->with('success', 'Rekening bank berhasil ditambahkan.');
    }

    public function updateBank(Request $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        abort_unless($paymentMethod->type === PaymentMethod::TYPE_BANK_TRANSFER, 404);

        $paymentMethod->update($this->validatedBankData($request));

        return back()->with('success', 'Rekening bank berhasil diperbarui.');
    }

    public function destroyBank(PaymentMethod $paymentMethod): RedirectResponse
    {
        abort_unless($paymentMethod->type === PaymentMethod::TYPE_BANK_TRANSFER, 404);

        $paymentMethod->delete();

        return back()->with('success', 'Rekening bank berhasil dihapus.');
    }

    public function updateQris(Request $request): RedirectResponse
    {
        $qris = PaymentMethod::query()->where('qris_slot', 'primary')->first();
        $validated = $request->validate([
            'instructions' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
            'qr_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'qr_image.image' => 'Gambar QRIS harus berupa gambar yang valid.',
            'qr_image.mimes' => 'Gambar QRIS hanya boleh JPG, JPEG, PNG, atau WEBP.',
            'qr_image.max' => 'Ukuran gambar QRIS maksimal 2 MB.',
        ]);

        if (
            (bool) $validated['is_active']
            && ! $request->hasFile('qr_image')
            && ! filled($qris?->qr_image_path)
        ) {
            throw ValidationException::withMessages([
                'qr_image' => 'Unggah gambar QRIS sebelum mengaktifkan metode ini.',
            ]);
        }

        $previousImagePath = $qris?->qr_image_path;
        $imagePath = $previousImagePath;

        if ($request->hasFile('qr_image')) {
            $storedPath = $request->file('qr_image')->store('payment-methods', 'public');

            if (! is_string($storedPath)) {
                throw new RuntimeException('Gambar QRIS gagal disimpan.');
            }

            $imagePath = $storedPath;
        }

        $qris ??= new PaymentMethod;
        $qris->fill([
            'type' => PaymentMethod::TYPE_QRIS,
            'qris_slot' => 'primary',
            'name' => 'QRIS',
            'account_number' => null,
            'account_name' => null,
            'qr_image_path' => $imagePath,
            'instructions' => $validated['instructions'] ?? null,
            'is_active' => $validated['is_active'],
        ]);
        $qris->save();

        if (
            filled($previousImagePath)
            && $previousImagePath !== $imagePath
            && ! Donation::query()
                ->where('payment_method_id', $qris->id)
                ->where('status', Donation::STATUS_PENDING)
                ->exists()
        ) {
            Storage::disk('public')->delete($previousImagePath);
        }

        return back()->with('success', 'Pengaturan QRIS berhasil diperbarui.');
    }

    /**
     * @return array{name: string, account_number: string, account_name: string, instructions: string|null, is_active: string|int|bool}
     */
    private function validatedBankData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'account_number' => ['required', 'string', 'max:80'],
            'account_name' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ], [
            'name.required' => 'Nama bank wajib diisi.',
            'account_number.required' => 'Nomor rekening wajib diisi.',
            'account_name.required' => 'Nama pemilik rekening wajib diisi.',
        ]);
    }
}
