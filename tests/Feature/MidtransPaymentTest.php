<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class MidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_settlement_notification_marks_donation_paid_and_updates_progress(): void
    {
        $this->configureMidtrans();
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-MIDTRANS-SETTLE',
            'midtrans_order_id' => 'INV-MIDTRANS-SETTLE-1',
            'midtrans_attempt' => 1,
        ]));
        $notification = $this->notificationFor($donation, [
            'transaction_status' => 'settlement',
            'transaction_id' => 'transaction-123',
            'payment_type' => 'qris',
        ]);
        Http::preventStrayRequests();

        $this->postJson(route('midtrans.notifications'), $notification)
            ->assertOk()
            ->assertJson(['received' => true]);

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'status' => Donation::STATUS_SUCCESS,
            'midtrans_status' => 'settlement',
            'midtrans_payment_type' => 'qris',
            'midtrans_transaction_id' => 'transaction-123',
        ]);
        $this->assertNotNull($donation->fresh()->paid_at);
        $this->get(route('program.show', $program))
            ->assertOk()
            ->assertSee('0.08%');
        $this->assertSame('/api/midtrans/notifications', route('midtrans.notifications', [], false));
    }

    public function test_notification_with_invalid_signature_does_not_change_donation_status(): void
    {
        $this->configureMidtrans();
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-MIDTRANS-INVALID',
            'midtrans_order_id' => 'INV-MIDTRANS-INVALID-1',
            'midtrans_attempt' => 1,
        ]));
        $notification = $this->notificationFor($donation, [
            'transaction_status' => 'settlement',
            'signature_key' => str_repeat('0', 128),
        ]);
        Http::preventStrayRequests();

        $this->postJson(route('midtrans.notifications'), $notification)
            ->assertForbidden();

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'status' => Donation::STATUS_PENDING,
            'paid_at' => null,
        ]);
    }

    public function test_notification_with_a_valid_signature_but_wrong_amount_is_rejected(): void
    {
        $this->configureMidtrans();
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-MIDTRANS-AMOUNT',
            'midtrans_order_id' => 'INV-MIDTRANS-AMOUNT-1',
            'midtrans_attempt' => 1,
        ]));
        $notification = $this->notificationFor($donation, [
            'gross_amount' => '200000.00',
            'transaction_status' => 'settlement',
        ]);
        Http::preventStrayRequests();

        $this->postJson(route('midtrans.notifications'), $notification)
            ->assertNotFound();

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'status' => Donation::STATUS_PENDING,
            'paid_at' => null,
        ]);
    }

    public function test_expired_payment_can_be_retried_without_creating_a_duplicate_donation(): void
    {
        $this->configureMidtrans();
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-MIDTRANS-RETRY',
            'midtrans_order_id' => 'INV-MIDTRANS-RETRY-1',
            'midtrans_attempt' => 1,
            'midtrans_status' => 'expire',
        ]));
        $retryUrl = URL::temporarySignedRoute(
            'donasi.payments.retry',
            now()->addHour(),
            ['donation' => $donation],
        );
        $checkoutUrl = URL::temporarySignedRoute(
            'donasi.checkout',
            now()->addHour(),
            ['donation' => $donation],
        );
        Http::preventStrayRequests();
        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-retry-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-retry-token',
            ], 201),
        ]);

        $this->get($checkoutUrl)
            ->assertOk()
            ->assertSee('Pilih metode pembayaran')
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
            ->assertDontSee('Pilih di Midtrans');

        $response = $this->post($retryUrl, ['payment_preference' => 'shopeepay'])
            ->assertRedirect();
        $checkoutUrl = $response->headers->get('Location');
        $this->assertStringNotContainsString('app.sandbox.midtrans.com/snap/v2/vtweb', $checkoutUrl);
        $this->get($checkoutUrl)
            ->assertOk()
            ->assertSee('data-snap-pay="snap-retry-token"', false);

        $this->assertDatabaseCount('donations', 1);
        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'status' => Donation::STATUS_PENDING,
            'midtrans_attempt' => 2,
            'midtrans_order_id' => 'INV-MIDTRANS-RETRY-2',
            'midtrans_status' => 'pending',
            'midtrans_payment_preference' => 'shopeepay',
        ]);
        Http::assertSent(fn (Request $request) => data_get($request->data(), 'transaction_details.order_id') === 'INV-MIDTRANS-RETRY-2'
            && data_get($request->data(), 'enabled_payments') === ['shopeepay']);
    }

    public function test_expired_payment_can_be_retried_with_qris(): void
    {
        $this->configureMidtrans();
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-MIDTRANS-QRIS-RETRY',
            'midtrans_order_id' => 'INV-MIDTRANS-QRIS-RETRY-1',
            'midtrans_attempt' => 1,
            'midtrans_status' => 'expire',
        ]));
        $retryUrl = URL::temporarySignedRoute(
            'donasi.payments.retry',
            now()->addHour(),
            ['donation' => $donation],
        );
        Http::preventStrayRequests();
        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-qris-retry-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-qris-retry-token',
            ], 201),
        ]);

        $response = $this->post($retryUrl, ['payment_preference' => 'qris'])
            ->assertRedirect();
        $checkoutUrl = $response->headers->get('Location');
        $this->assertStringNotContainsString('app.sandbox.midtrans.com/snap/v2/vtweb', $checkoutUrl);
        $this->get($checkoutUrl)
            ->assertOk()
            ->assertSee('data-snap-pay="snap-qris-retry-token"', false);

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'midtrans_attempt' => 2,
            'midtrans_payment_preference' => Donation::PAYMENT_PREFERENCE_QRIS,
        ]);
        Http::assertSent(fn (Request $request) => data_get($request->data(), 'enabled_payments') === ['qris']);
    }

    public function test_retry_without_gateway_configuration_preserves_selected_payment_method(): void
    {
        config(['services.midtrans.server_key' => null]);
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-MIDTRANS-NO-KEY',
            'midtrans_order_id' => 'INV-MIDTRANS-NO-KEY-1',
            'midtrans_attempt' => 1,
            'midtrans_status' => 'expire',
        ]));
        $checkoutUrl = URL::temporarySignedRoute(
            'donasi.checkout',
            now()->addHour(),
            ['donation' => $donation],
        );
        $retryUrl = URL::temporarySignedRoute(
            'donasi.payments.retry',
            now()->addHour(),
            ['donation' => $donation],
        );
        Http::preventStrayRequests();

        $this->from($checkoutUrl)
            ->followingRedirects()
            ->post($retryUrl, ['payment_preference' => 'gopay'])
            ->assertOk()
            ->assertSee('value="gopay" checked', false)
            ->assertSee('<dt>Metode</dt><dd>GoPay</dd>', false)
            ->assertSee('Pembayaran online belum dikonfigurasi.');
    }

    public function test_pending_payment_can_be_reopened_without_creating_another_snap_transaction(): void
    {
        $this->configureMidtrans();
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-MIDTRANS-RESUME',
            'midtrans_order_id' => 'INV-MIDTRANS-RESUME-1',
            'midtrans_attempt' => 1,
            'midtrans_status' => 'pending',
            'midtrans_snap_token' => 'existing-snap-token',
            'midtrans_redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/existing-snap-token',
        ]));
        $retryUrl = URL::temporarySignedRoute(
            'donasi.payments.retry',
            now()->addHour(),
            ['donation' => $donation],
        );
        Http::preventStrayRequests();

        $response = $this->post($retryUrl)->assertRedirect();
        $checkoutUrl = $response->headers->get('Location');
        $this->assertStringNotContainsString('app.sandbox.midtrans.com/snap/v2/vtweb', $checkoutUrl);
        $this->get($checkoutUrl)
            ->assertOk()
            ->assertSee('data-snap-pay="existing-snap-token"', false);

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'midtrans_attempt' => 1,
            'midtrans_order_id' => 'INV-MIDTRANS-RESUME-1',
        ]);
    }

    public function test_checkout_keeps_redirect_fallback_when_client_key_is_missing(): void
    {
        $this->configureMidtrans();
        config(['services.midtrans.client_key' => null]);
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-MIDTRANS-NO-CLIENT-KEY',
            'midtrans_order_id' => 'INV-MIDTRANS-NO-CLIENT-KEY-1',
            'midtrans_attempt' => 1,
            'midtrans_status' => 'pending',
            'midtrans_snap_token' => 'redirect-fallback-token',
            'midtrans_redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/redirect-fallback-token',
        ]));
        $checkoutUrl = URL::temporarySignedRoute(
            'donasi.checkout',
            now()->addHour(),
            ['donation' => $donation],
        );

        $this->get($checkoutUrl)
            ->assertOk()
            ->assertSee('href="https://app.sandbox.midtrans.com/snap/v2/vtweb/redirect-fallback-token"', false)
            ->assertDontSee('snap.js')
            ->assertDontSee('data-snap-pay=');
    }

    public function test_ambiguous_gateway_timeout_does_not_offer_a_new_payment_attempt(): void
    {
        $this->configureMidtrans();
        $program = Program::create($this->programData());
        Http::preventStrayRequests();
        Http::fake(fn () => throw new ConnectionException('Connection timed out.'));

        $response = $this->post(route('donasi.store', $program->id), [
            'amount' => '100.000',
            'donor_name' => 'Donatur Tamu',
            'donor_email' => 'tamu@example.com',
        ])->assertRedirect();

        $donation = Donation::firstOrFail();
        $this->assertSame('unknown', $donation->midtrans_status);

        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('Jangan lakukan pembayaran ulang')
            ->assertDontSee('Coba pembayaran lagi')
            ->assertDontSee('Gunakan transfer manual');

        $this->assertDatabaseCount('donations', 1);
    }

    public function test_admin_cannot_manually_confirm_a_midtrans_payment(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-MIDTRANS-ADMIN',
            'payment_method' => Donation::PAYMENT_METHOD_MIDTRANS,
        ]));

        $this->actingAs($admin)
            ->patch(route('admin.donations.update', $donation), ['status' => Donation::STATUS_SUCCESS])
            ->assertConflict();

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'status' => Donation::STATUS_PENDING,
            'paid_at' => null,
        ]);
    }

    public function test_expired_midtrans_payment_can_switch_to_manual_transfer_and_submit_proof(): void
    {
        Storage::fake('local');
        config([
            'services.donation_bank' => [
                'name' => 'Bank Contoh',
                'account_number' => '1234567890',
                'account_name' => 'Yayasan Contoh',
            ],
        ]);
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-MIDTRANS-MANUAL',
            'midtrans_order_id' => 'INV-MIDTRANS-MANUAL-1',
            'midtrans_attempt' => 1,
            'midtrans_status' => 'expire',
            'midtrans_payment_type' => 'bca_va',
        ]));
        $manualUrl = URL::temporarySignedRoute(
            'donasi.manual.store',
            now()->addHour(),
            ['donation' => $donation],
        );

        $response = $this->post($manualUrl)->assertRedirect();

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'payment_method' => Donation::PAYMENT_METHOD_BANK_TRANSFER,
            'midtrans_status' => 'expire',
            'status' => Donation::STATUS_PENDING,
        ]);

        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('Transfer manual')
            ->assertDontSee('BCA Virtual Account')
            ->assertSee('1234567890')
            ->assertSee('Unggah bukti pembayaran')
            ->assertDontSee('Lanjutkan pembayaran');

        $proofUrl = URL::temporarySignedRoute(
            'donasi.proof.store',
            now()->addHour(),
            ['donation' => $donation],
        );
        $this->post($proofUrl, [
            'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Bukti pembayaran diterima. Donasi menunggu verifikasi admin.');

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'payment_method' => Donation::PAYMENT_METHOD_BANK_TRANSFER,
            'status' => Donation::STATUS_PENDING,
        ]);
        $this->assertNotNull($donation->fresh()->payment_submitted_at);
        $proofPath = $donation->fresh()->payment_proof_path;
        $this->assertIsString($proofPath);
        Storage::disk('local')->assertExists($proofPath);

        $retryUrl = URL::temporarySignedRoute(
            'donasi.payments.retry',
            now()->addHour(),
            ['donation' => $donation],
        );
        $this->post($retryUrl, ['payment_preference' => 'bank_transfer'])->assertConflict();
    }

    public function test_manual_fallback_and_proof_submission_are_rejected_while_midtrans_is_active(): void
    {
        Storage::fake('local');
        config([
            'services.donation_bank' => [
                'name' => 'Bank Contoh',
                'account_number' => '1234567890',
                'account_name' => 'Yayasan Contoh',
            ],
        ]);
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, [
            'invoice' => 'INV-MIDTRANS-ACTIVE',
            'midtrans_order_id' => 'INV-MIDTRANS-ACTIVE-1',
            'midtrans_attempt' => 1,
            'midtrans_status' => 'pending',
        ]));
        $manualUrl = URL::temporarySignedRoute(
            'donasi.manual.store',
            now()->addHour(),
            ['donation' => $donation],
        );
        $proofUrl = URL::temporarySignedRoute(
            'donasi.proof.store',
            now()->addHour(),
            ['donation' => $donation],
        );

        $this->post($manualUrl)->assertConflict();
        $this->post($proofUrl, [
            'payment_proof' => UploadedFile::fake()->image('bukti.jpg'),
        ])->assertConflict();

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'payment_method' => Donation::PAYMENT_METHOD_MIDTRANS,
            'status' => Donation::STATUS_PENDING,
            'payment_proof_path' => null,
            'payment_submitted_at' => null,
        ]);
    }

    public function test_admin_can_distinguish_waiting_and_failed_midtrans_payments(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $program = Program::create($this->programData());
        Donation::create($this->donationData($program, [
            'invoice' => 'INV-MIDTRANS-MONITOR',
            'midtrans_order_id' => 'INV-MIDTRANS-MONITOR-1',
            'midtrans_attempt' => 1,
            'midtrans_status' => 'pending',
            'midtrans_payment_preference' => Donation::PAYMENT_PREFERENCE_BANK_TRANSFER,
        ]));
        Donation::create($this->donationData($program, [
            'invoice' => 'INV-MIDTRANS-ERROR',
            'midtrans_order_id' => 'INV-MIDTRANS-ERROR-1',
            'midtrans_attempt' => 1,
            'midtrans_status' => 'error',
            'midtrans_payment_preference' => Donation::PAYMENT_PREFERENCE_GOPAY,
        ]));

        $this->actingAs($admin)
            ->get(route('admin.donasi', ['status' => Donation::STATUS_PENDING]))
            ->assertOk()
            ->assertSee('Menunggu pembayaran Midtrans')
            ->assertSee('Status Midtrans: pending')
            ->assertSee('Transfer Bank (Virtual Account)')
            ->assertSee('GoPay')
            ->assertSee('Menunggu sejak')
            ->assertSee('Gagal menyiapkan pembayaran')
            ->assertSee('Status Midtrans: error')
            ->assertDontSee('Konfirmasi pembayaran')
            ->assertDontSee('Tandai gagal');

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Lihat transaksi tertunda');
    }

    private function configureMidtrans(): void
    {
        config([
            'services.midtrans.server_key' => 'test-server-key',
            'services.midtrans.client_key' => 'test-client-key',
            'services.midtrans.snap_base_url' => 'https://app.sandbox.midtrans.com',
        ]);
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
            'invoice' => 'INV-MIDTRANS',
            'donor_name' => 'Donatur Uji',
            'donor_email' => 'donatur@example.com',
            'amount' => 100000,
            'is_anonymous' => false,
            'payment_method' => Donation::PAYMENT_METHOD_MIDTRANS,
            'status' => Donation::STATUS_PENDING,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function notificationFor(Donation $donation, array $overrides = []): array
    {
        $signatureOverride = $overrides['signature_key'] ?? null;
        $notification = array_merge([
            'order_id' => $donation->invoice.'-1',
            'status_code' => '200',
            'gross_amount' => '100000.00',
            'transaction_status' => 'pending',
            'transaction_id' => 'transaction-pending',
            'payment_type' => 'gopay',
            'fraud_status' => 'accept',
        ], $overrides);
        $notification['signature_key'] = is_string($signatureOverride)
            ? $signatureOverride
            : hash(
                'sha512',
                $notification['order_id'].$notification['status_code'].$notification['gross_amount'].'test-server-key',
            );

        return $notification;
    }
}
