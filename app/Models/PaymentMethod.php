<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'type', 'qris_slot', 'name', 'account_number', 'account_name', 'qr_image_path', 'instructions', 'is_active',
])]
class PaymentMethod extends Model
{
    public const TYPE_BANK_TRANSFER = 'bank_transfer';

    public const TYPE_QRIS = 'qris';

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @return array<string, string|null>
     */
    public function donationDetails(): array
    {
        return [
            'type' => $this->type,
            'name' => $this->name,
            'account_number' => $this->account_number,
            'account_name' => $this->account_name,
            'instructions' => $this->instructions,
            'qr_image_path' => $this->qr_image_path,
        ];
    }

    public function qrImageUrl(): ?string
    {
        return filled($this->qr_image_path)
            ? Storage::disk('public')->url($this->qr_image_path)
            : null;
    }
}
