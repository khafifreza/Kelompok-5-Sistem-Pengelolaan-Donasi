<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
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
            ->assertSee('Transfer Bank')
            ->assertSee('GoPay')
            ->assertSee('ShopeePay')
            ->assertSee('Kartu Kredit/Debit')
            ->assertDontSee('Pilih di Midtrans');

        $this->post($retryUrl, ['payment_preference' => 'shopeepay'])
            ->assertRedirect('https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-retry-token');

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

        $this->post($retryUrl)
            ->assertRedirect('https://app.sandbox.midtrans.com/snap/v2/vtweb/existing-snap-token');

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'midtrans_attempt' => 1,
            'midtrans_order_id' => 'INV-MIDTRANS-RESUME-1',
        ]);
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
            ->assertDontSee('Coba pembayaran lagi');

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

    private function configureMidtrans(): void
    {
        config([
            'services.midtrans.server_key' => 'test-server-key',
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
            'category' => 'Pendidikan',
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
