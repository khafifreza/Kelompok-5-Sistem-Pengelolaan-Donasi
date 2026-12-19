@extends('layouts.app')

@section('title', 'Pembayaran Donasi')

@section('content')
<section class="checkout-page">
    <div class="wrap">
        @if(session('warning'))
            <div class="alert alert-warning" role="alert">{{ session('warning') }}</div>
        @endif
        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        <a href="{{ route('program.index') }}" class="back-link">
            <i class="bi bi-arrow-left"></i> Kembali ke program
        </a>

        <div class="checkout-layout">
            <main class="checkout-main-card">
                @if($donation->status === \App\Models\Donation::STATUS_SUCCESS)
                    <div class="checkout-status-icon is-success"><i class="bi bi-check-lg"></i></div>
                    <span class="checkout-eyebrow">PEMBAYARAN SELESAI</span>
                    <h1>Pembayaran berhasil</h1>
                    <p class="checkout-intro">Terima kasih. Donasi Anda sudah masuk ke total terkumpul program.</p>
                @elseif($donation->status === \App\Models\Donation::STATUS_FAILED)
                    <div class="checkout-status-icon is-failed"><i class="bi bi-x-lg"></i></div>
                    <span class="checkout-eyebrow">PEMBAYARAN TIDAK BERHASIL</span>
                    <h1>Donasi belum berhasil</h1>
                    <p class="checkout-intro">Transaksi ini belum dihitung sebagai dana terkumpul.</p>
                @elseif(filled($donation->payment_proof_rejection_reason))
                    <div class="checkout-status-icon is-failed"><i class="bi bi-exclamation-circle"></i></div>
                    <span class="checkout-eyebrow">BUKTI PERLU DIPERBAIKI</span>
                    <h1>Unggah ulang bukti pembayaran</h1>
                    <p class="checkout-intro">Admin belum dapat memverifikasi bukti sebelumnya. Perbaiki sesuai catatan di bawah, lalu kirim bukti baru.</p>
                    <div class="alert alert-warning" role="alert">
                        <strong>Catatan admin:</strong> {{ $donation->payment_proof_rejection_reason }}
                    </div>
                @elseif($donation->payment_proof_path)
                    <div class="checkout-status-icon is-pending"><i class="bi bi-hourglass-split"></i></div>
                    <span class="checkout-eyebrow">{{ $donation->payment_method === \App\Models\PaymentMethod::TYPE_QRIS ? 'PEMBAYARAN QRIS' : 'TRANSFER MANUAL' }}</span>
                    <h1>Menunggu verifikasi admin</h1>
                    <p class="checkout-intro">Bukti pembayaran sudah diterima. Donasi akan dihitung setelah admin memeriksa pembayaran.</p>
                @elseif($donation->status === \App\Models\Donation::STATUS_PENDING)
                    <div class="checkout-status-icon is-pending"><i class="bi {{ $donation->payment_method === \App\Models\PaymentMethod::TYPE_QRIS ? 'bi-qr-code' : 'bi-bank' }}"></i></div>
                    <span class="checkout-eyebrow">{{ $donation->payment_method === \App\Models\PaymentMethod::TYPE_QRIS ? 'PEMBAYARAN QRIS' : 'TRANSFER MANUAL' }}</span>
                    <h1>{{ $donation->payment_method === \App\Models\PaymentMethod::TYPE_QRIS ? 'Bayar dengan QRIS' : 'Transfer manual' }}</h1>
                    <p class="checkout-intro">Ikuti instruksi pembayaran berikut, lalu unggah bukti. Donasi akan masuk ke total terkumpul setelah admin memverifikasinya.</p>
                @endif

                <ol class="checkout-steps">
                    <li class="is-complete">
                        <span>1</span>
                        <div><strong>Donasi dicatat</strong><small>Invoice {{ $donation->invoice }}</small></div>
                    </li>
                    <li class="{{ $donation->status === \App\Models\Donation::STATUS_SUCCESS ? 'is-complete' : ($donation->status === \App\Models\Donation::STATUS_PENDING ? 'is-current' : '') }}">
                        <span>2</span>
                        <div>
                            <strong>Pilih metode dan bayar</strong>
                            <small>
                                @if($donation->status === \App\Models\Donation::STATUS_SUCCESS)
                                    {{ $donation->paymentMethodLabel() }}
                                @else
                                    {{ $donation->paymentMethodLabel() }}
                                @endif
                            </small>
                        </div>
                    </li>
                    <li class="{{ $donation->status === \App\Models\Donation::STATUS_SUCCESS ? 'is-complete' : ($donation->payment_proof_path ? 'is-current' : '') }}">
                        <span>3</span>
                        <div>
                            <strong>Verifikasi admin</strong>
                            <small>
                                @if($donation->status === \App\Models\Donation::STATUS_SUCCESS)
                                    Selesai
                                @elseif(filled($donation->payment_proof_rejection_reason))
                                    Bukti perlu diperbaiki
                                @elseif($donation->payment_proof_path)
                                    Bukti menunggu pemeriksaan admin
                                @else
                                    Unggah bukti setelah pembayaran
                                @endif
                            </small>
                        </div>
                    </li>
                </ol>

                <dl class="checkout-details">
                    <div><dt>Program</dt><dd>{{ $donation->program->title }}</dd></div>
                    <div><dt>Nominal donasi</dt><dd>{{ \App\Models\Program::rupiah($donation->amount) }}</dd></div>
                    <div><dt>Metode</dt><dd>{{ $donation->paymentMethodLabel() }}</dd></div>
                    <div><dt>Status</dt>
                        <dd>
                            @if($donation->status === \App\Models\Donation::STATUS_SUCCESS)
                                Berhasil
                            @elseif($donation->status === \App\Models\Donation::STATUS_FAILED)
                                Gagal
                            @elseif(filled($donation->payment_proof_rejection_reason))
                                Bukti perlu diperbaiki
                            @else
                                {{ $donation->payment_proof_path ? 'Menunggu verifikasi admin' : ($donation->payment_method === \App\Models\PaymentMethod::TYPE_QRIS ? 'Menunggu pembayaran QRIS' : 'Menunggu transfer manual') }}
                            @endif
                        </dd>
                    </div>
                </dl>

                @if($donation->status === \App\Models\Donation::STATUS_PENDING)
                    @php
                        $isQrisPayment = ($paymentDetails['type'] ?? $donation->payment_method) === \App\Models\PaymentMethod::TYPE_QRIS;
                        $hasPaymentDetails = $isQrisPayment
                            ? filled($paymentDetails['qr_image_path'] ?? null)
                            : (filled($paymentDetails['name'] ?? null) && filled($paymentDetails['account_number'] ?? null));
                    @endphp
                    <div class="payment-gateway-card">
                        <div class="payment-gateway-heading">
                            <span class="payment-gateway-icon"><i class="bi {{ $isQrisPayment ? 'bi-qr-code' : 'bi-bank' }}"></i></span>
                            <div>
                                <small>{{ $isQrisPayment ? 'PEMBAYARAN QRIS' : 'TRANSFER MANUAL' }}</small>
                                <strong>{{ $isQrisPayment ? 'Pindai kode QR' : 'Rekening tujuan' }}</strong>
                            </div>
                        </div>
                        @if($isQrisPayment && $hasPaymentDetails)
                            <img
                                src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($paymentDetails['qr_image_path']) }}"
                                alt="Kode pembayaran QRIS"
                                style="display: block; max-width: 240px; max-height: 240px; margin: 0 auto 1rem;"
                            >
                            <dl class="checkout-details">
                                <div><dt>Metode</dt><dd>QRIS</dd></div>
                                <div><dt>Nominal pembayaran</dt><dd>{{ \App\Models\Program::rupiah($donation->amount) }}</dd></div>
                            </dl>
                        @elseif($hasPaymentDetails)
                            <dl class="checkout-details">
                                <div><dt>Bank</dt><dd>{{ $paymentDetails['name'] }}</dd></div>
                                <div><dt>Nomor rekening</dt><dd>{{ $paymentDetails['account_number'] }}</dd></div>
                                @if(filled($paymentDetails['account_name'] ?? null))
                                    <div><dt>Atas nama</dt><dd>{{ $paymentDetails['account_name'] }}</dd></div>
                                @endif
                                <div><dt>Nominal transfer</dt><dd>{{ \App\Models\Program::rupiah($donation->amount) }}</dd></div>
                            </dl>
                        @endif
                        @if($hasPaymentDetails)
                            @if(filled($paymentDetails['instructions'] ?? null))
                                <p class="checkout-admin-note">{{ $paymentDetails['instructions'] }}</p>
                            @endif
                            @if($donation->payment_proof_path && ! filled($donation->payment_proof_rejection_reason))
                                <p class="checkout-admin-note">Bukti pembayaran diterima dan sedang menunggu verifikasi admin.</p>
                            @elseif($proofUrl)
                                <form class="payment-retry-form" method="POST" action="{{ $proofUrl }}" enctype="multipart/form-data">
                                    @csrf
                                    <label for="payment_proof">
                                        {{ filled($donation->payment_proof_rejection_reason) ? 'Unggah bukti pembayaran yang diperbaiki' : 'Unggah bukti pembayaran' }}
                                    </label>
                                    <input id="payment_proof" type="file" name="payment_proof" accept="image/jpeg,image/png,image/webp" required>
                                    @error('payment_proof')
                                        <span class="text-danger small" role="alert">{{ $message }}</span>
                                    @enderror
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-upload"></i>
                                        {{ filled($donation->payment_proof_rejection_reason) ? 'Kirim ulang bukti' : 'Kirim bukti untuk diverifikasi' }}
                                    </button>
                                </form>
                            @endif
                        @else
                            <p class="checkout-admin-note" role="alert">Informasi pembayaran belum tersedia. Hubungi pengelola sebelum melakukan pembayaran.</p>
                        @endif
                    </div>
                @elseif($donation->status === \App\Models\Donation::STATUS_SUCCESS)
                    <div class="checkout-progress">
                        <div>
                            <small>Total terkumpul</small>
                            <strong>{{ \App\Models\Program::rupiah($donation->program->raisedAmount()) }}</strong>
                        </div>
                        <span>{{ $donation->program->progressPercent() }}% dari target</span>
                    </div>
                    @if($donation->review_rating !== null)
                        <div class="donation-review-submitted">
                            <strong>Ulasan Anda</strong>
                            <span class="review-stars" aria-label="{{ $donation->review_rating }} dari 5 bintang">
                                @for($star = 1; $star <= 5; $star++)
                                    <i class="bi {{ $star <= $donation->review_rating ? 'bi-star-fill' : 'bi-star' }}" aria-hidden="true"></i>
                                @endfor
                            </span>
                            <p>{{ $donation->review_comment }}</p>
                        </div>
                    @elseif($reviewUrl)
                        <form class="donation-review-form" method="POST" action="{{ $reviewUrl }}">
                            @csrf
                            <h2>Beri ulasan</h2>
                            <label for="rating">Nilai pengalaman berdonasi</label>
                            <select id="rating" name="rating" required>
                                <option value="">Pilih bintang</option>
                                @for($star = 5; $star >= 1; $star--)
                                    <option value="{{ $star }}" @selected(old('rating') == $star)>{{ $star }} bintang</option>
                                @endfor
                            </select>
                            @error('rating')
                                <span class="text-danger small" role="alert">{{ $message }}</span>
                            @enderror
                            <label for="comment">Ulasan</label>
                            <textarea id="comment" name="comment" rows="4" maxlength="1000" required>{{ old('comment') }}</textarea>
                            @error('comment')
                                <span class="text-danger small" role="alert">{{ $message }}</span>
                            @enderror
                            @error('review')
                                <span class="text-danger small" role="alert">{{ $message }}</span>
                            @enderror
                            <button type="submit" class="btn btn-primary">Kirim ulasan</button>
                        </form>
                    @endif
                @elseif($donation->status === \App\Models\Donation::STATUS_FAILED)
                    <p class="checkout-admin-note">Pembayaran ini belum menambah total terkumpul program.</p>
                @endif
            </main>

            <aside class="checkout-summary-card">
                <span class="checkout-eyebrow">RINGKASAN</span>
                <h2>Donasi Anda</h2>
                <div class="checkout-summary-amount">{{ \App\Models\Program::rupiah($donation->amount) }}</div>
                <p>{{ $donation->program->title }}</p>
                @if($donation->status === \App\Models\Donation::STATUS_PENDING)
                    <div class="checkout-summary-total">
                        <span>Total terkumpul saat ini</span>
                        <strong>{{ \App\Models\Program::rupiah($donation->program->raisedAmount()) }}</strong>
                    </div>
                @endif
                <div class="checkout-invoice"><span>Nomor invoice</span><strong>{{ $donation->invoice }}</strong></div>
                <a class="checkout-program-link" href="{{ route('program.index') }}">
                    Lihat program lainnya <i class="bi bi-arrow-right"></i>
                </a>
            </aside>
        </div>
    </div>
</section>
@endsection
