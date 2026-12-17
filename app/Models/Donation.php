<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'program_id', 'user_id', 'invoice', 'payment_method', 'donor_name', 'donor_email',
    'amount', 'message', 'is_anonymous', 'payment_method', 'payment_proof',
    'status', 'paid_at', 'payment_proof_path',
    'payment_submitted_at', 'midtrans_order_id', 'midtrans_snap_token', 'midtrans_redirect_url',
    'midtrans_status', 'midtrans_payment_type', 'midtrans_transaction_id', 'midtrans_attempt',
    'midtrans_payment_preference', 'review_rating', 'review_comment', 'reviewed_at',
])]
class Donation extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    public const PAYMENT_METHOD_BANK_TRANSFER = 'bank_transfer';

    public const PAYMENT_METHOD_MIDTRANS = 'midtrans_snap';

    public const PAYMENT_BANK_TRANSFER = 'bank_transfer';

    public const PAYMENT_QRIS = 'qris';

    public const PAYMENT_EWALLET = 'ewallet';

    public const PAYMENT_PREFERENCE_BANK_TRANSFER = 'bank_transfer';

    public const PAYMENT_PREFERENCE_BCA_VA = 'bca_va';

    public const PAYMENT_PREFERENCE_BNI_VA = 'bni_va';

    public const PAYMENT_PREFERENCE_BRI_VA = 'bri_va';

    public const PAYMENT_PREFERENCE_MANDIRI_BILL = 'echannel';

    public const PAYMENT_PREFERENCE_PERMATA_VA = 'permata_va';

    public const PAYMENT_PREFERENCE_GOPAY = 'gopay';

    public const PAYMENT_PREFERENCE_SHOPEEPAY = 'shopeepay';

    public const PAYMENT_PREFERENCE_QRIS = 'qris';

    public const PAYMENT_PREFERENCE_CREDIT_CARD = 'credit_card';

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'is_anonymous' => 'boolean',
            'paid_at' => 'datetime',
            'payment_submitted_at' => 'datetime',
            'midtrans_attempt' => 'integer',
            'review_rating' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeSuccess(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_SUCCESS);
    }

    public function paymentMethodLabel(): string
    {
        $paymentType = $this->midtrans_payment_type ?? $this->payment_method;

        return match ($paymentType) {
            self::PAYMENT_METHOD_BANK_TRANSFER, 'bank_transfer' => 'Transfer Bank',
            'credit_card' => 'Kartu',
            'qris' => 'QRIS',
            'gopay' => 'GoPay',
            'shopeepay' => 'ShopeePay',
            'permata_va' => 'Permata Virtual Account',
            'bca_va' => 'BCA Virtual Account',
            'bni_va' => 'BNI Virtual Account',
            'bri_va' => 'BRI Virtual Account',
            'echannel' => 'Mandiri Bill Payment',
            'akulaku' => 'Akulaku',
            'cstore' => 'Gerai retail',
            self::PAYMENT_METHOD_MIDTRANS => 'Midtrans',
            default => 'Belum dipilih',
        };
    }

    public function paymentPreferenceLabel(string $paymentPreference): string
    {
        return match ($paymentPreference) {
            self::PAYMENT_PREFERENCE_BANK_TRANSFER => 'Transfer Bank',
            self::PAYMENT_PREFERENCE_BCA_VA => 'BCA Virtual Account',
            self::PAYMENT_PREFERENCE_BNI_VA => 'BNI Virtual Account',
            self::PAYMENT_PREFERENCE_BRI_VA => 'BRI Virtual Account',
            self::PAYMENT_PREFERENCE_MANDIRI_BILL => 'Mandiri Bill Payment',
            self::PAYMENT_PREFERENCE_PERMATA_VA => 'Permata Virtual Account',
            self::PAYMENT_PREFERENCE_GOPAY => 'GoPay',
            self::PAYMENT_PREFERENCE_SHOPEEPAY => 'ShopeePay',
            self::PAYMENT_PREFERENCE_QRIS => 'QRIS',
            self::PAYMENT_PREFERENCE_CREDIT_CARD => 'Kartu Kredit/Debit',
            default => 'Belum dipilih',
        };
    }

    /** Nama yang ditampilkan ke publik ("Anonim" bila donatur menyembunyikan nama). */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn () => $this->is_anonymous ? 'Anonim' : $this->donor_name);
    }

    public static function generateInvoice(): string
    {
        do {
            $invoice = 'INV-'.now()->format('ymd').'-'.Str::upper(Str::random(6));
        } while (self::where('invoice', $invoice)->exists());

        return $invoice;
    }

    /** Dipanggil setelah admin memverifikasi bukti pembayaran. */
    public function markAsPaid(): bool
    {
        return $this->update([
            'status' => self::STATUS_SUCCESS,
            'paid_at' => now(),
        ]);
    }
}
