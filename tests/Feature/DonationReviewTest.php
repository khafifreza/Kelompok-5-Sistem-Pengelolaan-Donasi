<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\Program;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class DonationReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_donors_can_review_and_homepage_rotates_real_reviews(): void
    {
        $program = Program::create($this->programData());
        $anonymousDonation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-REVIEW-ANONYMOUS',
            'donor_name' => 'Nama Rahasia',
            'is_anonymous' => true,
        ]));
        $namedDonation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-REVIEW-NAMED',
            'donor_name' => 'Rina Uji',
        ]));
        $anonymousReviewUrl = $this->reviewUrl($anonymousDonation);
        $namedReviewUrl = $this->reviewUrl($namedDonation);

        $this->post($anonymousReviewUrl, [
            'rating' => 5,
            'comment' => 'Mudah dan cepat <script>alert("x")</script>',
        ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Terima kasih, ulasan Anda sudah ditampilkan di beranda.');

        $this->post($namedReviewUrl, [
            'rating' => 3,
            'comment' => 'Senang bisa membantu program ini.',
        ])->assertRedirect();

        $this->assertDatabaseHas('donations', [
            'id' => $anonymousDonation->id,
            'review_rating' => 5,
            'review_comment' => 'Mudah dan cepat <script>alert("x")</script>',
        ]);
        $this->assertNotNull($anonymousDonation->fresh()->reviewed_at);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-bs-ride="carousel"', false)
            ->assertSee('Mudah dan cepat')
            ->assertSee('Senang bisa membantu program ini.')
            ->assertSee('Anonim')
            ->assertSee('Rina Uji')
            ->assertSee('4.0/5')
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert', false);

        $this->post($anonymousReviewUrl, [
            'rating' => 4,
            'comment' => 'Ulasan kedua.',
        ])->assertForbidden();

        $this->assertDatabaseHas('donations', [
            'id' => $anonymousDonation->id,
            'review_rating' => 5,
        ]);
    }

    public function test_pending_donation_cannot_submit_a_review(): void
    {
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-REVIEW-PENDING',
            'status' => Donation::STATUS_PENDING,
        ]));

        $this->post($this->reviewUrl($donation), [
            'rating' => 5,
            'comment' => 'Belum berhasil dibayar.',
        ])->assertForbidden();

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'review_rating' => null,
            'review_comment' => null,
        ]);
    }

    public function test_review_rating_outside_one_to_five_is_rejected(): void
    {
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-REVIEW-RATING',
        ]));

        $this->post($this->reviewUrl($donation), [
            'rating' => 6,
            'comment' => 'Nilai di luar rentang.',
        ])
            ->assertRedirect()
            ->assertSessionHasErrors(['rating' => 'Nilai ulasan maksimal 5 bintang.']);

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'review_rating' => null,
        ]);
    }

    private function reviewUrl(Donation $donation): string
    {
        return URL::temporarySignedRoute(
            'donasi.reviews.store',
            now()->addHour(),
            ['donation' => $donation],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function programData(): array
    {
        return [
            'title' => 'Program Pendidikan',
            'category_id' => \App\Models\Category::where('name', 'Pendidikan')->value('id'),
            'description' => 'Dukungan pendidikan untuk anak-anak.',
            'image' => 'https://example.com/program.jpg',
            'target_amount' => 120000000,
            'status' => Program::STATUS_ACTIVE,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function donationData(Program $program, array $overrides = []): array
    {
        return array_merge([
            'program_id' => $program->id,
            'invoice' => 'INV-REVIEW',
            'donor_name' => 'Donatur Uji',
            'donor_email' => 'donatur@example.com',
            'amount' => 100000,
            'is_anonymous' => false,
            'payment_method' => Donation::PAYMENT_METHOD_BANK_TRANSFER,
            'status' => Donation::STATUS_SUCCESS,
            'paid_at' => now(),
        ], $overrides);
    }
}
