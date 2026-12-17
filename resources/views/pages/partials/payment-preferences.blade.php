@php
    $selectedBankLabel = match ($selectedPaymentPreference) {
        'bca_va' => 'BCA Virtual Account',
        'bni_va' => 'BNI Virtual Account',
        'bri_va' => 'BRI Virtual Account',
        'echannel' => 'Mandiri Bill Payment',
        'permata_va' => 'Permata Virtual Account',
        default => null,
    };
    $selectedWalletLabel = match ($selectedPaymentPreference) {
        'gopay' => 'GoPay',
        'shopeepay' => 'ShopeePay',
        default => null,
    };
@endphp

<div class="payment-method-options">
    <details class="payment-method-group" @if($selectedBankLabel !== null) open @endif>
        <summary class="payment-method-summary">
            <span class="payment-method-icon"><i class="bi bi-bank"></i></span>
            <span class="payment-method-copy">
                <strong>Transfer Bank</strong>
                <small>{{ $selectedBankLabel ? $selectedBankLabel.' dipilih' : 'Pilih bank: BCA, BNI, BRI, Mandiri, Permata' }}</small>
            </span>
            <i class="bi bi-chevron-down payment-method-chevron" aria-hidden="true"></i>
        </summary>
        <div class="payment-choice-grid" role="radiogroup" aria-label="Pilih bank">
            <label class="payment-choice">
                <input type="radio" name="payment_preference" value="bca_va" @checked($selectedPaymentPreference === 'bca_va') required>
                <span class="payment-choice-card">
                    <span class="payment-method-icon"><i class="bi bi-bank"></i></span>
                    <span class="payment-method-copy">
                        <strong>BCA</strong>
                        <small>Virtual Account BCA</small>
                    </span>
                </span>
            </label>
            <label class="payment-choice">
                <input type="radio" name="payment_preference" value="bni_va" @checked($selectedPaymentPreference === 'bni_va') required>
                <span class="payment-choice-card">
                    <span class="payment-method-icon"><i class="bi bi-bank"></i></span>
                    <span class="payment-method-copy">
                        <strong>BNI</strong>
                        <small>Virtual Account BNI</small>
                    </span>
                </span>
            </label>
            <label class="payment-choice">
                <input type="radio" name="payment_preference" value="bri_va" @checked($selectedPaymentPreference === 'bri_va') required>
                <span class="payment-choice-card">
                    <span class="payment-method-icon"><i class="bi bi-bank"></i></span>
                    <span class="payment-method-copy">
                        <strong>BRI</strong>
                        <small>Virtual Account BRI</small>
                    </span>
                </span>
            </label>
            <label class="payment-choice">
                <input type="radio" name="payment_preference" value="echannel" @checked($selectedPaymentPreference === 'echannel') required>
                <span class="payment-choice-card">
                    <span class="payment-method-icon"><i class="bi bi-bank"></i></span>
                    <span class="payment-method-copy">
                        <strong>Mandiri</strong>
                        <small>Mandiri Bill Payment</small>
                    </span>
                </span>
            </label>
            <label class="payment-choice">
                <input type="radio" name="payment_preference" value="permata_va" @checked($selectedPaymentPreference === 'permata_va') required>
                <span class="payment-choice-card">
                    <span class="payment-method-icon"><i class="bi bi-bank"></i></span>
                    <span class="payment-method-copy">
                        <strong>Permata</strong>
                        <small>Virtual Account Permata</small>
                    </span>
                </span>
            </label>
        </div>
    </details>

    <details class="payment-method-group" @if($selectedWalletLabel !== null) open @endif>
        <summary class="payment-method-summary">
            <span class="payment-method-icon"><i class="bi bi-wallet2"></i></span>
            <span class="payment-method-copy">
                <strong>E-Wallet</strong>
                <small>{{ $selectedWalletLabel ? $selectedWalletLabel.' dipilih' : 'GoPay, ShopeePay' }}</small>
            </span>
            <i class="bi bi-chevron-down payment-method-chevron" aria-hidden="true"></i>
        </summary>
        <div class="payment-choice-grid" role="radiogroup" aria-label="Pilih e-wallet">
            <label class="payment-choice">
                <input type="radio" name="payment_preference" value="gopay" @checked($selectedPaymentPreference === 'gopay') required>
                <span class="payment-choice-card">
                    <span class="payment-method-icon"><i class="bi bi-phone"></i></span>
                    <span class="payment-method-copy">
                        <strong>GoPay</strong>
                        <small>Bayar melalui aplikasi GoPay</small>
                    </span>
                </span>
            </label>
            <label class="payment-choice">
                <input type="radio" name="payment_preference" value="shopeepay" @checked($selectedPaymentPreference === 'shopeepay') required>
                <span class="payment-choice-card">
                    <span class="payment-method-icon"><i class="bi bi-wallet2"></i></span>
                    <span class="payment-method-copy">
                        <strong>ShopeePay</strong>
                        <small>Bayar melalui aplikasi ShopeePay</small>
                    </span>
                </span>
            </label>
        </div>
    </details>

    <div class="payment-choice-grid payment-choice-grid--single" role="radiogroup" aria-label="Pilih QRIS">
        <label class="payment-choice">
            <input type="radio" name="payment_preference" value="qris" @checked($selectedPaymentPreference === 'qris') required>
            <span class="payment-choice-card">
                <span class="payment-method-icon"><i class="bi bi-qr-code"></i></span>
                <span class="payment-method-copy">
                    <strong>QRIS</strong>
                    <small>Pindai dengan aplikasi yang mendukung QRIS</small>
                </span>
            </span>
        </label>
    </div>

    <div class="payment-choice-grid payment-choice-grid--single" role="radiogroup" aria-label="Pilih kartu">
        <label class="payment-choice">
            <input type="radio" name="payment_preference" value="credit_card" @checked($selectedPaymentPreference === 'credit_card') required>
            <span class="payment-choice-card">
                <span class="payment-method-icon"><i class="bi bi-credit-card"></i></span>
                <span class="payment-method-copy">
                    <strong>Kartu Kredit/Debit</strong>
                    <small>Pembayaran kartu melalui Midtrans</small>
                </span>
            </span>
        </label>
    </div>
</div>
