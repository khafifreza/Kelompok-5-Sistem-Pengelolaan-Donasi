@extends('layouts.app')

@section('title', 'Pembayaran Donasi')

@section('content')
@php($selectedPaymentPreference = old('payment_preference', $donation->midtrans_payment_preference ?? 'bank_transfer'))
<section class="checkout-page">
    <div class="wrap">
        @if(session('warning'))
            <div class="alert alert-warning" role="alert">{{ session('warning') }}</div>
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
                @elseif(in_array($donation->midtrans_status, ['cancel', 'deny', 'error', 'expire', 'failure'], true))
                    <div class="checkout-status-icon is-failed"><i class="bi bi-arrow-clockwise"></i></div>
                    <span class="checkout-eyebrow">PEMBAYARAN BELUM BERHASIL</span>
                    <h1>Pilih metode pembayaran</h1>
                    <p class="checkout-intro">Donasi belum masuk ke total terkumpul. Pilih metode lain atau coba lagi.</p>
                @elseif($donation->midtrans_status === 'unknown')
                    <div class="checkout-status-icon is-pending"><i class="bi bi-shield-exclamation"></i></div>
                    <span class="checkout-eyebrow">STATUS PERLU DIPERIKSA</span>
                    <h1>Jangan ulangi pembayaran dulu</h1>
                    <p class="checkout-intro">Status transaksi belum dapat dipastikan. Hubungi pengelola untuk pengecekan.</p>
                @else
                    <div class="checkout-status-icon is-pending"><i class="bi bi-hourglass-split"></i></div>
                    <span class="checkout-eyebrow">PEMBAYARAN ONLINE</span>
                    <h1>Pembayaran donasi</h1>
                    <p class="checkout-intro">Selesaikan pembayaran melalui halaman Midtrans. Donasi akan otomatis masuk ke total terkumpul setelah pembayaran dikonfirmasi oleh gateway.</p>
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
                            <small>{{ $donation->status === \App\Models\Donation::STATUS_SUCCESS ? $donation->paymentMethodLabel() : 'Aman melalui Midtrans' }}</small>
                        </div>
                    </li>
                    <li class="{{ $donation->status === \App\Models\Donation::STATUS_SUCCESS ? 'is-complete' : ($donation->midtrans_status === 'pending' ? 'is-current' : '') }}">
                        <span>3</span>
                        <div>
                            <strong>Konfirmasi otomatis</strong>
                            <small>{{ $donation->status === \App\Models\Donation::STATUS_SUCCESS ? 'Selesai' : 'Status diperbarui otomatis oleh Midtrans' }}</small>
                        </div>
                    </li>
                </ol>

                <dl class="checkout-details">
                    <div><dt>Program</dt><dd>{{ $donation->program->title }}</dd></div>
                    <div><dt>Nominal donasi</dt><dd>{{ \App\Models\Program::rupiah($donation->amount) }}</dd></div>
                    <div><dt>Metode</dt><dd>{{ $donation->midtrans_payment_type ? $donation->paymentMethodLabel() : $donation->paymentPreferenceLabel($selectedPaymentPreference) }}</dd></div>
                    <div><dt>Status</dt>
                        <dd>
                            @if($donation->status === \App\Models\Donation::STATUS_SUCCESS)
                                Berhasil
                            @elseif($donation->status === \App\Models\Donation::STATUS_FAILED)
                                Gagal
                            @else
                                @switch($donation->midtrans_status)
                                    @case('expire')
                                        Pembayaran kedaluwarsa
                                        @break
                                    @case('deny')
                                    @case('cancel')
                                    @case('failure')
                                        Pembayaran gagal
                                        @break
                                    @case('error')
                                        Pembayaran belum disiapkan
                                        @break
                                    @case('creating')
                                        Sedang menyiapkan pembayaran
                                        @break
                                    @case('unknown')
                                        Status transaksi perlu diperiksa
                                        @break
                                    @default
                                        {{ $donation->midtrans_attempt > 0 ? 'Menunggu pembayaran' : 'Belum dimulai' }}
                                @endswitch
                            @endif
                        </dd>
                    </div>
                </dl>

                @if($donation->status === \App\Models\Donation::STATUS_PENDING)
                    <div class="payment-gateway-card">
                        <div class="payment-gateway-heading">
                            <span class="payment-gateway-icon"><i class="bi bi-shield-check"></i></span>
                            <div>
                                <small>PEMBAYARAN AMAN</small>
                                <strong>{{ $donation->paymentPreferenceLabel($selectedPaymentPreference) }}</strong>
                            </div>
                        </div>
                        <div class="payment-method-list" aria-label="Metode pembayaran terpilih">
                            <span>{{ $donation->paymentPreferenceLabel($selectedPaymentPreference) }}</span>
                            @if($selectedPaymentPreference === \App\Models\Donation::PAYMENT_PREFERENCE_BANK_TRANSFER)
                                <span>Virtual Account bank</span>
                            @endif
                        </div>
                        <p>Lanjutkan pembayaran melalui halaman aman Midtrans. Ketersediaan metode mengikuti aktivasi akun merchant.</p>
                    </div>

                    @if($donation->midtrans_redirect_url && !in_array($donation->midtrans_status, ['cancel', 'deny', 'error', 'expire', 'failure'], true))
                        <div class="checkout-actions">
                            <a class="btn btn-primary" href="{{ $donation->midtrans_redirect_url }}" target="_blank" rel="noopener">
                                <i class="bi bi-credit-card"></i> {{ $donation->midtrans_status === 'pending' ? 'Lanjutkan pembayaran' : 'Pilih metode pembayaran' }}
                            </a>
                        </div>
                    @elseif($retryPaymentUrl)
                        <form class="payment-retry-form" method="POST" action="{{ $retryPaymentUrl }}">
                            @csrf
                            <span class="payment-step-label">PILIH METODE PEMBAYARAN</span>
                            <div class="payment-choice-grid" role="radiogroup" aria-label="Pilih metode pembayaran">
                                <label class="payment-choice">
                                    <input type="radio" name="payment_preference" value="bank_transfer" @checked($selectedPaymentPreference === 'bank_transfer') required>
                                    <span class="payment-choice-card">
                                        <span class="payment-method-icon"><i class="bi bi-bank"></i></span>
                                        <span class="payment-method-copy">
                                            <strong>Transfer Bank</strong>
                                            <small>BCA, BNI, BRI, Mandiri, Permata</small>
                                        </span>
                                    </span>
                                </label>
                                <label class="payment-choice">
                                    <input type="radio" name="payment_preference" value="gopay" @checked($selectedPaymentPreference === 'gopay') required>
                                    <span class="payment-choice-card">
                                        <span class="payment-method-icon"><i class="bi bi-phone"></i></span>
                                        <span class="payment-method-copy"><strong>GoPay</strong></span>
                                    </span>
                                </label>
                                <label class="payment-choice">
                                    <input type="radio" name="payment_preference" value="shopeepay" @checked($selectedPaymentPreference === 'shopeepay') required>
                                    <span class="payment-choice-card">
                                        <span class="payment-method-icon"><i class="bi bi-wallet2"></i></span>
                                        <span class="payment-method-copy"><strong>ShopeePay</strong></span>
                                    </span>
                                </label>
                                <label class="payment-choice">
                                    <input type="radio" name="payment_preference" value="credit_card" @checked($selectedPaymentPreference === 'credit_card') required>
                                    <span class="payment-choice-card">
                                        <span class="payment-method-icon"><i class="bi bi-credit-card"></i></span>
                                        <span class="payment-method-copy"><strong>Kartu Kredit/Debit</strong></span>
                                    </span>
                                </label>
                            </div>
                            @error('payment_preference')
                                <span class="text-danger small" role="alert">{{ $message }}</span>
                            @enderror
                            @error('payment')
                                <span class="text-danger small" role="alert">{{ $message }}</span>
                            @enderror
                            <div class="checkout-actions">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-arrow-clockwise"></i> Coba pembayaran lagi
                                </button>
                            </div>
                        </form>
                    @elseif($donation->midtrans_status === 'unknown')
                        <p class="checkout-admin-note" role="alert">Status transaksi belum dapat dipastikan. Jangan lakukan pembayaran ulang; hubungi pengelola untuk pengecekan. Status akan diperbarui otomatis jika Midtrans mengirimkan konfirmasi.</p>
                    @else
                        <p class="checkout-admin-note">Pembayaran sedang disiapkan. Muat ulang halaman beberapa saat lagi.</p>
                    @endif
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
