<?php

namespace App\Http\Requests;

use App\Models\Donation;
use Illuminate\Foundation\Http\FormRequest;

class StoreDonationReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        $donation = $this->route('donation');

        return $donation instanceof Donation
            && $donation->status === Donation::STATUS_SUCCESS
            && $donation->review_rating === null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rating.required' => 'Pilih nilai ulasan dari 1 sampai 5 bintang.',
            'rating.integer' => 'Nilai ulasan tidak valid.',
            'rating.min' => 'Nilai ulasan minimal 1 bintang.',
            'rating.max' => 'Nilai ulasan maksimal 5 bintang.',
            'comment.required' => 'Tulis ulasan singkat sebelum dikirim.',
            'comment.max' => 'Ulasan maksimal 1.000 karakter.',
        ];
    }
}
