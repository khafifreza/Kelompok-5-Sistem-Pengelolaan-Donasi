<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'program_id', 'user_id', 'invoice', 'payment_method', 'payment_method_id',
    'payment_details', 'donor_name', 'donor_email', 'amount', 'message', 'is_anonymous', 'payment_proof',
    'status', 'paid_at', 'payment_proof_path',
    'payment_submitted_at', 'payment_proof_rejection_reason',
    'review_rating', 'review_comment', 'reviewed_at',
])]
class Donation extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    public const PAYMENT_METHOD_BANK_TRANSFER = 'bank_transfer';

    public const PAYMENT_METHOD_QRIS = 'qris';

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'is_anonymous' => 'boolean',
            'payment_details' => 'array',
            'paid_at' => 'datetime',
            'payment_submitted_at' => 'datetime',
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

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function scopeSuccess(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_SUCCESS);
    }

    public function paymentMethodLabel(): string
    {
        return match ($this->payment_method) {
            self::PAYMENT_METHOD_BANK_TRANSFER => $this->payment_details['name'] ?? 'Transfer Bank',
            self::PAYMENT_METHOD_QRIS => 'QRIS',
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
