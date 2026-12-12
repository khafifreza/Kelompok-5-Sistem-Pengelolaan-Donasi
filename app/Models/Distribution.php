<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable(['program_id', 'recipient_name', 'amount', 'distributed_at', 'notes', 'proof_path'])]
class Distribution extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'distributed_at' => 'date',
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function proofUrl(): ?string
    {
        $proofPath = $this->getRawOriginal('proof_path');

        if (! $proofPath) {
            return null;
        }

        return Str::startsWith($proofPath, ['http://', 'https://'])
            ? $proofPath
            : Storage::disk('public')->url($proofPath);
    }
}
