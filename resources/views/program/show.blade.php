@extends('layouts.app')

@section('title', $program['title'])

@section('content')
<section class="program-detail">
    <div class="wrap">
        <a href="{{ route('program.index') }}" class="back-link"><i class="bi bi-arrow-left"></i> Kembali ke Program</a>
        <div class="detail-grid">
            <div class="detail-image">
                <img src="{{ $program['image'] }}" alt="{{ $program['title'] }}">
            </div>
            <div class="detail-content">
                <span class="badge-category">{{ $program['category'] }}</span>
                <h1>{{ $program['title'] }}</h1>
                <p class="description">{{ $program['description'] }}</p>
                
                <div class="progress-info">
                    <div class="progress-label"><span>Terkumpul</span><strong>{{ $program['progress'] }}%</strong></div>
                    <div class="progress"><i style="width: {{ $program['progress'] }}%;"></i></div>
                    <div class="amount-detail">
                        <strong>{{ $program['raised'] }}</strong>
                        <span>dari target {{ $program['target'] }}</span>
                    </div>
                </div>
                
                <div class="donor-list">
                    <h3>Donatur Terbaru</h3>
                    <ul>
                        @foreach($program['donors'] as $donor)
                        <li>
                            <span class="donor-name">{{ $donor['name'] }}</span>
                            <span class="donor-amount">{{ $donor['amount'] }}</span>
                        </li>
                        @endforeach
                    </ul>
                </div>
                
                <button class="btn btn-primary btn-block" onclick="openModal('donasiModalProgram')">Donasi Sekarang</button>
            </div>
        </div>
    </div>
</section>

<div class="modal-overlay" id="donasiModalProgram">
    <div class="modal-box donasi-modal">
        <button class="modal-close" onclick="closeModal('donasiModalProgram')">✕</button>
        <div class="modal-header">
            <span class="modal-eyebrow">LANGKAH 1 DARI 2 · DETAIL DONASI</span>
            <h2>Donasi untuk: {{ $program['title'] }}</h2>
            <p>Isi nominal dan data donatur, pilih metode, lalu ikuti instruksi pembayaran.</p>
        </div>
        
        <form method="POST" action="{{ route('donasi.store', $program['id']) }}">
            @csrf
            <input type="hidden" name="_form" value="donation">
            @if(old('_form') === 'donation' && $errors->has('payment_method_id'))
                <div class="alert alert-warning" role="alert">
                    <strong>Metode pembayaran belum tersedia.</strong>
                    <p class="mb-0">{{ $errors->first('payment_method_id') }}</p>
                </div>
            @endif
            @php
                $donationErrors = $errors->getMessages();
                unset($donationErrors['payment_method_id']);
            @endphp
            @if(old('_form') === 'donation' && count($donationErrors) > 0)
                <div class="alert alert-danger" role="alert">
                    <p class="mb-1">Periksa kembali data donasi Anda:</p>
                    <ul class="mb-0">
                        @foreach($donationErrors as $messages)
                            @foreach($messages as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        @endforeach
                    </ul>
                </div>
            @endif
            <div class="form-group">
                <label for="donasiAmount">Nominal Donasi (Rp)</label>
                <div class="input-with-prefix">
                    <span class="prefix">Rp</span>
                    <input type="text" name="amount" id="donasiAmount" value="{{ old('amount', '100.000') }}" aria-describedby="donation-amount-error" required>
                </div>
                <small class="form-hint">Minimal Rp 10.000</small>
                @error('amount')
                    <small class="text-danger" id="donation-amount-error" role="alert">{{ $message }}</small>
                @enderror
            </div>

            <div class="form-group">
                <p class="payment-step-label">LANGKAH 2 · PILIH METODE PEMBAYARAN</p>
                @if($manualTransferConfigured)
                    <div class="payment-choice-grid">
                        @foreach($paymentMethods as $paymentMethod)
                            <label class="payment-choice">
                                <input
                                    type="radio"
                                    name="payment_method_id"
                                    value="{{ $paymentMethod->id }}"
                                    @checked((string) old('payment_method_id') === (string) $paymentMethod->id)
                                    required
                                >
                                <span class="payment-choice-card">
                                    <span class="payment-method-icon">
                                        <i class="bi {{ $paymentMethod->type === \App\Models\PaymentMethod::TYPE_QRIS ? 'bi-qr-code' : 'bi-bank' }}"></i>
                                    </span>
                                    <span class="payment-method-copy">
                                        <strong>{{ $paymentMethod->name }}</strong>
                                        @if($paymentMethod->type === \App\Models\PaymentMethod::TYPE_QRIS)
                                            <small>QRIS · scan setelah donasi dicatat</small>
                                            @if($paymentMethod->qrImageUrl())
                                                <img src="{{ $paymentMethod->qrImageUrl() }}" alt="QRIS {{ $paymentMethod->name }}" style="display: block; max-width: 160px; max-height: 160px; margin-top: 0.75rem;">
                                            @endif
                                        @else
                                            <small>{{ $paymentMethod->account_number }} · {{ $paymentMethod->account_name }}</small>
                                        @endif
                                        @if(filled($paymentMethod->instructions))
                                            <small>{{ $paymentMethod->instructions }}</small>
                                        @endif
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                @else
                    <div class="alert alert-warning" role="alert">
                        <strong>Metode pembayaran belum tersedia.</strong>
                        <p class="mb-0">Pengelola belum mengatur metode pembayaran. Donasi belum bisa dilanjutkan.</p>
                    </div>
                @endif
            </div>

            @guest
            <div class="form-group">
                <label for="donor_name">Nama Donatur</label>
                <input id="donor_name" type="text" name="donor_name" value="{{ old('donor_name') }}" required placeholder="Nama Anda">
                @error('donor_name')
                    <small class="text-danger" role="alert">{{ $message }}</small>
                @enderror
            </div>
            <div class="form-group">
                <label for="donor_email">Email</label>
                <input id="donor_email" type="email" name="donor_email" value="{{ old('donor_email') }}" required placeholder="email@contoh.com">
                @error('donor_email')
                    <small class="text-danger" role="alert">{{ $message }}</small>
                @enderror
            </div>
            @endguest

            <div class="form-group">
                <label class="checkbox-label-custom">
                    <input type="checkbox" name="is_anonymous" value="1" @checked(old('is_anonymous'))>
                    <span>Sembunyikan nama saya (Hamba Allah)</span>
                </label>
            </div>

            <div class="form-group">
                <label for="donation_message">Pesan/Doa (Opsional)</label>
                <textarea id="donation_message" name="message" class="form-select-custom" rows="3" placeholder="Tuliskan pesan atau doa...">{{ old('message') }}</textarea>
                @error('message')
                    <small class="text-danger" role="alert">{{ $message }}</small>
                @enderror
            </div>

            <button type="submit" class="modal-btn" @disabled(! $manualTransferConfigured)>Lanjutkan ke pembayaran <i class="bi bi-arrow-right"></i></button>
        </form>
    </div>
</div>

<script>
    document.getElementById('donasiAmount').addEventListener('input', function(e) {
        let value = e.target.value.replace(/\D/g, '');
        e.target.value = new Intl.NumberFormat('id-ID').format(value);
    });
</script>
@endsection