<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\PaymentMethod;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class DonationBackendTest extends TestCase
{
    use RefreshDatabase;

    public function test_program_pages_use_active_database_programs(): void
    {
        $this->createBankPaymentMethod();
        $activeProgram = Program::create($this->programData());
        Program::create($this->programData([
            'title' => 'Program Ditutup',
            'status' => Program::STATUS_CLOSED,
        ]));

        $this->get(route('program.index'))
            ->assertOk()
            ->assertSee($activeProgram->title)
            ->assertDontSee('Program Ditutup');

        $this->get(route('program.show', $activeProgram->id))
            ->assertOk()
            ->assertSee($activeProgram->description)
            ->assertSee('PILIH METODE PEMBAYARAN')
            ->assertSee('Bank Contoh')
            ->assertSee('1234567890')
            ->assertSee('Yayasan Contoh')
            ->assertDontSee('Midtrans')
            ->assertDontSee('payment_preference');
    }

    public function test_program_donation_form_disables_submission_when_bank_details_are_missing(): void
    {
        $program = Program::create($this->programData());

        $this->get(route('program.show', $program))
            ->assertOk()
            ->assertSee('Metode pembayaran belum tersedia.')
            ->assertSee('Donasi belum bisa dilanjutkan.')
            ->assertSee('Lanjutkan ke pembayaran')
            ->assertSee('disabled', false);
    }

    public function test_guest_donation_uses_manual_transfer_and_shows_proof_upload(): void
    {
        Http::preventStrayRequests();
        $bank = $this->createBankPaymentMethod();
        Storage::fake('local');
        $program = Program::create($this->programData());

        $response = $this->post(route('donasi.store', $program->id), [
            'amount' => '100.000',
            'payment_method_id' => $bank->id,
            'donor_name' => 'Donatur Tamu',
            'donor_email' => 'tamu@example.com',
            'is_anonymous' => '1',
        ]);

        $donation = Donation::firstOrFail();
        $response->assertRedirect()
            ->assertSessionHas('success', "Donasi {$donation->invoice} tercatat. Silakan ikuti instruksi pembayaran dan unggah bukti.");
        $this->assertDatabaseHas('donations', [
            'program_id' => $program->id,
            'user_id' => null,
            'donor_name' => 'Donatur Tamu',
            'amount' => 100000,
            'payment_method' => Donation::PAYMENT_METHOD_BANK_TRANSFER,
            'is_anonymous' => true,
            'status' => Donation::STATUS_PENDING,
        ]);
        $this->assertNull($donation->paid_at);

        $checkoutUrl = $response->headers->get('Location');
        $this->get($checkoutUrl)
            ->assertOk()
            ->assertSee('Transfer manual')
            ->assertSee('1234567890')
            ->assertSee('Menunggu transfer manual')
            ->assertSee('Unggah bukti pembayaran')
            ->assertDontSee('Midtrans')
            ->assertDontSee('snap.js');
    }

    public function test_donation_is_rejected_without_manual_bank_details(): void
    {
        Http::preventStrayRequests();
        $program = Program::create($this->programData());

        $response = $this->post(route('donasi.store', $program->id), [
            'amount' => '100.000',
            'donor_name' => 'Donatur Tamu',
            'donor_email' => 'tamu@example.com',
        ]);

        $response->assertRedirect()
            ->assertSessionHasErrors([
                'payment_method_id' => 'Metode pembayaran wajib dipilih.',
            ]);
        $this->assertDatabaseCount('donations', 0);
    }

    public function test_donation_is_not_created_when_manual_transfer_is_unconfigured(): void
    {
        $program = Program::create($this->programData());

        $this->from(route('program.show', $program))
            ->followingRedirects()
            ->post(route('donasi.store', $program->id), [
                '_form' => 'donation',
                'amount' => '100.000',
                'donor_name' => 'Donatur Tamu',
                'donor_email' => 'tamu@example.com',
            ])
            ->assertOk()
            ->assertSee('Metode pembayaran belum tersedia.')
            ->assertSee('Metode pembayaran wajib dipilih.')
            ->assertDontSee('Periksa kembali data donasi Anda:');

        $this->assertDatabaseCount('donations', 0);
    }

    public function test_donation_uses_manual_transfer_when_bank_details_are_configured(): void
    {
        $bank = $this->createBankPaymentMethod();
        Http::preventStrayRequests();
        $program = Program::create($this->programData());

        $response = $this->post(route('donasi.store', $program->id), [
            'amount' => '100.000',
            'payment_method_id' => $bank->id,
            'donor_name' => 'Donatur Tamu',
            'donor_email' => 'tamu@example.com',
        ]);
        $donation = Donation::firstOrFail();

        $response->assertRedirect();
        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'payment_method' => Donation::PAYMENT_METHOD_BANK_TRANSFER,
            'status' => Donation::STATUS_PENDING,
        ]);

        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('Transfer manual')
            ->assertSee('1234567890')
            ->assertSee('Yayasan Contoh')
            ->assertSee('Unggah bukti pembayaran')
            ->assertDontSee('Lanjutkan pembayaran');
    }

    public function test_donor_can_upload_payment_proof_for_a_manual_donation(): void
    {
        Storage::fake('local');
        $bank = $this->createBankPaymentMethod();
        $program = Program::create($this->programData());
        $this->post(route('donasi.store', $program), [
            'amount' => '100.000',
            'payment_method_id' => $bank->id,
            'donor_name' => 'Donatur Tamu',
            'donor_email' => 'tamu@example.com',
        ])->assertRedirect();
        $donation = Donation::firstOrFail();
        $proofUrl = URL::temporarySignedRoute(
            'donasi.proof.store',
            now()->addHour(),
            ['donation' => $donation],
        );

        $this->post($proofUrl, [
            'payment_proof' => UploadedFile::fake()->image('bukti.png'),
        ])->assertRedirect();

        $donation->refresh();
        $this->assertSame(Donation::STATUS_PENDING, $donation->status);
        $this->assertNotNull($donation->payment_submitted_at);
        $this->assertIsString($donation->payment_proof_path);
        Storage::disk('local')->assertExists($donation->payment_proof_path);
        $submittedProofPath = $donation->payment_proof_path;

        $this->post($proofUrl, [
            'payment_proof' => UploadedFile::fake()->image('bukti-duplikat.png'),
        ])->assertConflict();

        $this->assertSame($submittedProofPath, $donation->fresh()->payment_proof_path);
    }

    public function test_admin_can_request_a_corrected_proof_and_donor_can_resubmit(): void
    {
        Storage::fake('local');
        config(['services.donation_bank' => [
            'name' => 'Bank Contoh',
            'account_number' => '1234567890',
            'account_name' => 'Yayasan Contoh',
        ]]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $program = Program::create($this->programData());
        $oldProofPath = UploadedFile::fake()->image('bukti-lama.png')->store('payment-proofs', 'local');
        $donation = Donation::create($this->donationData($program, null, 'INV-PROOF-REUPLOAD') + [
            'payment_proof_path' => $oldProofPath,
            'payment_submitted_at' => now(),
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.donations.update', $donation), [
                'status' => 'proof_rejected',
                'rejection_reason_'.$donation->id => 'Nominal pada bukti tidak sesuai invoice.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'status' => Donation::STATUS_PENDING,
            'payment_proof_rejection_reason' => 'Nominal pada bukti tidak sesuai invoice.',
        ]);

        $checkoutUrl = URL::temporarySignedRoute(
            'donasi.checkout',
            now()->addHour(),
            ['donation' => $donation],
        );
        $this->get($checkoutUrl)
            ->assertOk()
            ->assertSee('Bukti perlu diperbaiki')
            ->assertSee('Nominal pada bukti tidak sesuai invoice.')
            ->assertSee('Kirim ulang bukti');

        $proofUrl = URL::temporarySignedRoute(
            'donasi.proof.store',
            now()->addHour(),
            ['donation' => $donation],
        );
        $this->post($proofUrl, [
            'payment_proof' => UploadedFile::fake()->image('bukti-baru.png'),
        ])->assertRedirect();

        $donation->refresh();
        $this->assertSame(Donation::STATUS_PENDING, $donation->status);
        $this->assertNull($donation->payment_proof_rejection_reason);
        $this->assertNotSame($oldProofPath, $donation->payment_proof_path);
        Storage::disk('local')->assertMissing($oldProofPath);
        Storage::disk('local')->assertExists($donation->payment_proof_path);
    }

    public function test_admin_cannot_reject_a_proof_without_a_reason_or_uploaded_file(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, null, 'INV-REJECT-VALIDATION'));

        $this->actingAs($admin)
            ->patch(route('admin.donations.update', $donation), [
                'status' => 'proof_rejected',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'rejection_reason_'.$donation->id => 'Alasan bukti perlu diperbaiki wajib diisi.',
            ]);

        $this->actingAs($admin)
            ->patch(route('admin.donations.update', $donation), [
                'status' => 'proof_rejected',
                'rejection_reason_'.$donation->id => 'Bukti tidak terbaca.',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'status' => Donation::STATUS_PENDING,
            'payment_proof_rejection_reason' => null,
        ]);
    }

    public function test_admin_cannot_approve_a_rejected_proof_before_a_replacement_is_uploaded(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $program = Program::create($this->programData());
        $proofPath = UploadedFile::fake()->image('bukti.png')->store('payment-proofs', 'local');
        $donation = Donation::create($this->donationData($program, null, 'INV-REJECT-APPROVAL') + [
            'payment_proof_path' => $proofPath,
            'payment_proof_rejection_reason' => 'Bukti tidak terbaca.',
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.donations.update', $donation), [
                'status' => Donation::STATUS_SUCCESS,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors([
                'status' => 'Bukti terbaru belum diunggah setelah bukti sebelumnya ditolak.',
            ]);

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'status' => Donation::STATUS_PENDING,
            'payment_proof_rejection_reason' => 'Bukti tidak terbaca.',
            'paid_at' => null,
        ]);
    }

    public function test_admin_cannot_mark_donation_successful_without_a_payment_proof(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, null, 'INV-NO-PROOF'));

        $this->actingAs($admin)
            ->patch(route('admin.donations.update', $donation), ['status' => Donation::STATUS_SUCCESS])
            ->assertRedirect()
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'status' => Donation::STATUS_PENDING,
            'paid_at' => null,
        ]);
        Storage::disk('local')->assertExists($donation->payment_proof);
    }

    public function test_registration_persists_a_donor_account_with_a_hashed_password(): void
    {
        $this->post(route('register.process'), [
            'name' => 'Donatur Baru',
            'email' => 'baru@example.com',
            'phone' => '081234567890',
            'password' => 'rahasia123',
        ])->assertRedirect(route('home'));

        $user = User::where('email', 'baru@example.com')->firstOrFail();

        $this->assertSame(User::ROLE_DONOR, $user->role);
        $this->assertSame('081234567890', $user->phone);
        $this->assertNotSame('rahasia123', $user->password);
    }

    public function test_donor_dashboard_requires_authentication_and_only_lists_the_current_users_donations(): void
    {
        $program = Program::create($this->programData());
        $otherProgram = Program::create($this->programData(['title' => 'Donasi Milik Orang Lain']));
        $user = User::factory()->create();

        Donation::create($this->donationData($program, $user, 'INV-OWNED'));
        Donation::create($this->donationData($otherProgram, User::factory()->create(), 'INV-OTHER'));

        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee($program->title)
            ->assertDontSee($otherProgram->title)
            ->assertSee('Transfer & kirim bukti')
            ->assertDontSee('Beri ulasan');
    }

    public function test_donor_dashboard_shows_when_a_payment_proof_needs_replacement(): void
    {
        $program = Program::create($this->programData());
        $user = User::factory()->create();
        $donation = Donation::create($this->donationData($program, $user, 'INV-PROOF-REPLACEMENT') + [
            'payment_proof_path' => 'payment-proofs/rejected.png',
            'payment_proof_rejection_reason' => 'Nominal tidak sesuai invoice.',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Bukti perlu diperbaiki')
            ->assertSee('Unggah ulang bukti')
            ->assertSee(route('donasi.checkout', $donation), false);
    }

    public function test_admin_donation_list_shows_manual_verification_statuses(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $program = Program::create($this->programData());
        Donation::create($this->donationData($program, null, 'INV-MANUAL-PENDING'));

        $this->actingAs($admin)
            ->get(route('admin.donasi'))
            ->assertOk()
            ->assertSee('Transfer Bank')
            ->assertSee('Menunggu bukti transfer')
            ->assertDontSee('Status Gateway')
            ->assertDontSee('Midtrans');
    }

    public function test_only_admins_can_access_admin_routes_and_confirm_pending_donations(): void
    {
        Storage::fake('local');
        $program = Program::create($this->programData());
        $proofPath = UploadedFile::fake()->image('bukti.png')->store('payment-proofs', 'local');
        $donation = Donation::create($this->donationData($program, null, 'INV-PENDING') + [
            'payment_proof_path' => $proofPath,
        ]);
        Storage::disk('local')->assertExists($proofPath);
        $this->assertSame($proofPath, $donation->payment_proof_path);

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get(route('admin.dashboard'))
            ->assertForbidden();

        $this->actingAs(User::factory()->create())
            ->get(route('admin.donations.proof', $donation))
            ->assertForbidden();

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->get(route('admin.donations.proof', $donation))
            ->assertOk()
            ->assertDownload('bukti-'.$donation->invoice.'-'.basename($proofPath));

        $this->actingAs($admin)
            ->patch(route('admin.donations.update', $donation), ['status' => Donation::STATUS_SUCCESS])
            ->assertRedirect();

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'status' => Donation::STATUS_SUCCESS,
        ]);
        $this->assertNotNull($donation->fresh()->paid_at);

        $this->get(route('program.show', $program->id))
            ->assertOk()
            ->assertSee('0.08%');
    }

    public function test_admin_can_create_a_program(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $programData = $this->programData();
        unset($programData['image']);
        unset($programData['status']);

        $this->actingAs($admin)
            ->post(route('admin.programs.store'), $programData)
            ->assertRedirect();

        $this->assertDatabaseHas('programs', [
            'title' => 'Program Pendidikan',
            'target_amount' => 120000000,
            'status' => Program::STATUS_ACTIVE,
        ]);
    }

    private function createBankPaymentMethod(): PaymentMethod
    {
        return PaymentMethod::create([
            'type' => PaymentMethod::TYPE_BANK_TRANSFER,
            'name' => 'Bank Contoh',
            'account_number' => '1234567890',
            'account_name' => 'Yayasan Contoh',
            'is_active' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function programData(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Program Pendidikan',
            'category_id' => \App\Models\Category::where('name', 'Pendidikan')->value('id'),
            'description' => 'Dukungan pendidikan untuk anak-anak.',
            'image' => 'https://example.com/program.jpg',
            'target_amount' => 120000000,
            'status' => Program::STATUS_ACTIVE,
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function donationData(Program $program, ?User $user, string $invoice): array
    {
        return [
            'program_id' => $program->id,
            'user_id' => $user?->id,
            'invoice' => $invoice,
            'donor_name' => $user?->name ?? 'Donatur Anonim',
            'donor_email' => $user?->email,
            'amount' => 100000,
            'is_anonymous' => false,
            'payment_method' => Donation::PAYMENT_METHOD_BANK_TRANSFER,
            'status' => Donation::STATUS_PENDING,
        ];
    }
}
