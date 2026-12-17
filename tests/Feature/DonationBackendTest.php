<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DonationBackendTest extends TestCase
{
    use RefreshDatabase;

    public function test_program_pages_use_active_database_programs(): void
    {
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
            ->assertSee('Transfer Bank')
            ->assertSee('Virtual Account BCA')
            ->assertSee('Virtual Account BNI')
            ->assertSee('Virtual Account BRI')
            ->assertSee('Mandiri Bill Payment')
            ->assertSee('Virtual Account Permata')
            ->assertSee('E-Wallet')
            ->assertSee('GoPay')
            ->assertSee('ShopeePay')
            ->assertSee('QRIS')
            ->assertSee('Kartu Kredit/Debit')
            ->assertDontSee('OVO')
            ->assertDontSee('DANA')
            ->assertSee('value="bca_va"', false)
            ->assertDontSee('value="bca_va" checked', false);
    }

    public function test_guest_donation_stays_pending_and_shows_midtrans_payment_options(): void
    {
        $this->configureMidtrans();
        Http::preventStrayRequests();
        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-123',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-123',
            ], 201),
        ]);
        Storage::fake('local');
        $program = Program::create($this->programData());

        $response = $this->post(route('donasi.store', $program->id), [
            'amount' => '100.000',
            'donor_name' => 'Donatur Tamu',
            'donor_email' => 'tamu@example.com',
            'payment_method' => Donation::PAYMENT_BANK_TRANSFER,
            'payment_proof' => UploadedFile::fake()->create('bukti-transfer.pdf', 100, 'application/pdf'),
            'is_anonymous' => '1',
            'payment_preference' => 'gopay',
        ]);

        $donation = Donation::firstOrFail();
        $response->assertRedirect()
            ->assertSessionHas('success', "Donasi {$donation->invoice} tercatat. Silakan lanjutkan pembayaran.");
        $donation = Donation::firstOrFail();
        $this->assertDatabaseHas('donations', [
            'program_id' => $program->id,
            'user_id' => null,
            'donor_name' => 'Donatur Tamu',
            'amount' => 100000,
            'payment_method' => Donation::PAYMENT_METHOD_MIDTRANS,
            'is_anonymous' => true,
            'status' => Donation::STATUS_PENDING,
            'midtrans_status' => 'pending',
            'midtrans_payment_preference' => 'gopay',
            'midtrans_snap_token' => 'snap-token-123',
        ]);
        $this->assertNull($donation->paid_at);
        $this->assertSame('https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-123', $donation->fresh()->midtrans_redirect_url);

        $checkoutUrl = $response->headers->get('Location');
        $this->get($checkoutUrl)
            ->assertOk()
            ->assertSee('Pembayaran donasi')
            ->assertSee('Menunggu pembayaran')
            ->assertSee('GoPay')
            ->assertDontSee('QRIS')
            ->assertSee('Lanjutkan pembayaran')
            ->assertSee('https://app.sandbox.midtrans.com/snap/snap.js')
            ->assertSee('data-client-key="test-client-key"', false)
            ->assertSee('data-snap-pay="snap-token-123"', false)
            ->assertDontSee('Simulasi')
            ->assertDontSee('Demo');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
            && data_get($request->data(), 'transaction_details.gross_amount') === 100000
            && data_get($request->data(), 'enabled_payments') === ['gopay']
            && data_get($request->data(), 'transaction_details.order_id') === $donation->midtrans_order_id);
    }

    public function test_default_bank_transfer_option_uses_a_midtrans_virtual_account(): void
    {
        $this->configureMidtrans();
        Http::preventStrayRequests();
        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-bank-transfer-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-bank-transfer-token',
            ], 201),
        ]);
        $program = Program::create($this->programData());

        $response = $this->post(route('donasi.store', $program->id), [
            'amount' => '100.000',
            'donor_name' => 'Donatur Tamu',
            'donor_email' => 'tamu@example.com',
        ])->assertRedirect();
        $donation = Donation::firstOrFail();

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'payment_method' => Donation::PAYMENT_METHOD_MIDTRANS,
            'midtrans_payment_preference' => Donation::PAYMENT_PREFERENCE_BANK_TRANSFER,
            'status' => Donation::STATUS_PENDING,
        ]);

        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('Virtual Account bank')
            ->assertSee('Lanjutkan pembayaran')
            ->assertDontSee('Transfer manual');

        Http::assertSent(fn (Request $request) => data_get($request->data(), 'enabled_payments') === ['bank_transfer']);
    }

    public function test_each_supported_payment_preference_limits_snap_to_the_selected_channel(): void
    {
        $this->configureMidtrans();
        Http::preventStrayRequests();
        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-channel-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-channel-token',
            ], 201),
        ]);
        $program = Program::create($this->programData());
        $paymentChannels = [
            Donation::PAYMENT_PREFERENCE_BANK_TRANSFER => ['bank_transfer'],
            Donation::PAYMENT_PREFERENCE_BCA_VA => ['bca_va'],
            Donation::PAYMENT_PREFERENCE_BNI_VA => ['bni_va'],
            Donation::PAYMENT_PREFERENCE_BRI_VA => ['bri_va'],
            Donation::PAYMENT_PREFERENCE_MANDIRI_BILL => ['echannel'],
            Donation::PAYMENT_PREFERENCE_PERMATA_VA => ['permata_va'],
            Donation::PAYMENT_PREFERENCE_GOPAY => ['gopay'],
            Donation::PAYMENT_PREFERENCE_SHOPEEPAY => ['shopeepay'],
            Donation::PAYMENT_PREFERENCE_QRIS => ['qris'],
            Donation::PAYMENT_PREFERENCE_CREDIT_CARD => ['credit_card'],
        ];

        foreach ($paymentChannels as $preference => $enabledPayments) {
            $this->post(route('donasi.store', $program->id), [
                'amount' => '100.000',
                'donor_name' => 'Donatur Tamu',
                'donor_email' => 'tamu@example.com',
                'payment_preference' => $preference,
            ])->assertRedirect();

            $donation = Donation::query()->latest('id')->firstOrFail();

            $this->assertSame($preference, $donation->midtrans_payment_preference);
            $this->assertSame(Donation::STATUS_PENDING, $donation->status);
            Http::assertSent(fn (Request $request) => data_get($request->data(), 'transaction_details.order_id') === $donation->midtrans_order_id
                && data_get($request->data(), 'enabled_payments') === $enabledPayments);
        }
    }

    public function test_unavailable_payment_preference_is_rejected(): void
    {
        $program = Program::create($this->programData());

        $this->post(route('donasi.store', $program->id), [
            'amount' => '100.000',
            'donor_name' => 'Donatur Tamu',
            'donor_email' => 'tamu@example.com',
            'payment_preference' => 'ovo',
        ])
            ->assertRedirect()
            ->assertSessionHasErrors(['payment_preference' => 'Metode pembayaran tidak valid.']);

        $this->assertDatabaseCount('donations', 0);
    }

    public function test_donation_is_not_created_when_midtrans_and_manual_transfer_are_unconfigured(): void
    {
        config([
            'services.midtrans.server_key' => null,
            'services.donation_bank' => [
                'name' => null,
                'account_number' => null,
                'account_name' => null,
            ],
        ]);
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
            ->assertSee('Pembayaran online belum siap.')
            ->assertSee('donasi belum tersimpan')
            ->assertDontSee('Periksa kembali data donasi Anda:');

        $this->assertDatabaseCount('donations', 0);
    }

    public function test_donation_uses_manual_transfer_as_a_fallback_when_midtrans_is_unconfigured(): void
    {
        config([
            'services.midtrans.server_key' => null,
            'services.donation_bank' => [
                'name' => 'Bank Contoh',
                'account_number' => '1234567890',
                'account_name' => 'Yayasan Contoh',
            ],
        ]);
        Http::preventStrayRequests();
        $program = Program::create($this->programData());

        $response = $this->post(route('donasi.store', $program->id), [
            'amount' => '100.000',
            'donor_name' => 'Donatur Tamu',
            'donor_email' => 'tamu@example.com',
        ]);
        $donation = Donation::firstOrFail();

        $response->assertRedirect();
        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'payment_method' => Donation::PAYMENT_METHOD_BANK_TRANSFER,
            'status' => Donation::STATUS_PENDING,
            'midtrans_attempt' => 0,
        ]);

        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('Transfer manual')
            ->assertSee('1234567890')
            ->assertSee('Yayasan Contoh')
            ->assertSee('Unggah bukti pembayaran')
            ->assertDontSee('Lanjutkan pembayaran');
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

    /**
     * @return array<string, mixed>
     */
    private function programData(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Program Pendidikan',
            'category' => 'Pendidikan',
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

    private function configureMidtrans(): void
    {
        config([
            'services.midtrans.server_key' => 'test-server-key',
            'services.midtrans.client_key' => 'test-client-key',
            'services.midtrans.snap_base_url' => 'https://app.sandbox.midtrans.com',
        ]);
    }
}
