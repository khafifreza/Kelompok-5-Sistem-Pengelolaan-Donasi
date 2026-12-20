<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\PaymentMethod;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AdminPaymentMethodTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_multiple_bank_accounts_and_only_active_accounts_are_public(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $program = Program::create($this->programData());

        $this->actingAs($admin)
            ->post(route('admin.payment-methods.banks.store'), [
                'name' => 'BCA',
                'account_number' => '1234567890',
                'account_name' => 'Yayasan Contoh',
                'is_active' => 1,
                'type' => PaymentMethod::TYPE_QRIS,
                'qris_slot' => 'primary',
            ])
            ->assertRedirect();

        $bca = PaymentMethod::firstOrFail();
        $this->assertSame(PaymentMethod::TYPE_BANK_TRANSFER, $bca->type);
        $this->assertNull($bca->qris_slot);
        $this->assertDatabaseHas('payment_methods', [
            'id' => $bca->id,
            'name' => 'BCA',
            'account_number' => '1234567890',
            'is_active' => true,
        ]);

        $this->post(route('admin.payment-methods.banks.store'), [
            'name' => 'BNI',
            'account_number' => '9876543210',
            'account_name' => 'Yayasan Contoh',
            'is_active' => 1,
        ])->assertRedirect();

        $this->assertDatabaseCount('payment_methods', 2);

        $this->put(route('admin.payment-methods.banks.update', $bca), [
            'name' => 'BCA',
            'account_number' => '1234567890',
            'account_name' => 'Yayasan Contoh',
            'is_active' => 0,
        ])->assertRedirect();

        $this->get(route('program.show', $program))
            ->assertOk()
            ->assertSee('BNI')
            ->assertDontSee('1234567890');

        $this->delete(route('admin.payment-methods.banks.destroy', $bca))
            ->assertRedirect();

        $this->assertModelMissing($bca);
    }

    public function test_only_admins_can_open_payment_settings(): void
    {
        config(['app.debug' => false]);

        $this->get(route('admin.payment-methods.index'))
            ->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get(route('admin.payment-methods.index'))
            ->assertForbidden();
    }

    public function test_qris_is_a_single_configurable_method_and_inactive_qris_is_hidden_from_donors(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $program = Program::create($this->programData());

        $this->actingAs($admin)
            ->put(route('admin.payment-methods.qris.update'), [
                'is_active' => 1,
                'instructions' => 'Pindai kode QR untuk membayar.',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['qr_image' => 'Unggah gambar QRIS sebelum mengaktifkan metode ini.']);

        $this->put(route('admin.payment-methods.qris.update'), [
            'is_active' => 1,
            'instructions' => 'Pindai kode QR untuk membayar.',
            'qr_image' => UploadedFile::fake()->image('qris.png'),
        ])->assertRedirect();

        $qris = PaymentMethod::query()->where('qris_slot', 'primary')->firstOrFail();
        Storage::disk('public')->assertExists($qris->qr_image_path);
        $this->assertSame(PaymentMethod::TYPE_QRIS, $qris->type);

        $this->get(route('program.show', $program))
            ->assertOk()
            ->assertSee('QRIS')
            ->assertSee('Pindai kode QR untuk membayar.')
            ->assertSee('name="payment_method_id"', false);

        $this->put(route('admin.payment-methods.qris.update'), [
            'is_active' => 1,
            'instructions' => 'Instruksi QRIS baru.',
            'qr_image' => UploadedFile::fake()->image('qris-baru.png'),
        ])->assertRedirect();

        $this->assertDatabaseCount('payment_methods', 1);
        $this->assertSame(1, PaymentMethod::query()->where('type', PaymentMethod::TYPE_QRIS)->count());

        $this->put(route('admin.payment-methods.qris.update'), [
            'is_active' => 0,
            'instructions' => 'Instruksi QRIS baru.',
        ])->assertRedirect();

        $this->get(route('program.show', $program))
            ->assertOk()
            ->assertDontSee('Pindai kode QR untuk membayar.');
    }

    public function test_donation_keeps_the_selected_payment_details_after_admin_changes_the_bank(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $bank = PaymentMethod::create([
            'type' => PaymentMethod::TYPE_BANK_TRANSFER,
            'name' => 'BCA',
            'account_number' => '1111222233',
            'account_name' => 'Yayasan Contoh',
            'is_active' => true,
        ]);
        $program = Program::create($this->programData());

        $response = $this->post(route('donasi.store', $program), [
            'amount' => '100.000',
            'payment_method_id' => $bank->id,
            'donor_name' => 'Donatur Uji',
            'donor_email' => 'donatur@example.com',
        ]);
        $donation = Donation::firstOrFail();

        $response->assertRedirect();
        $this->assertSame('1111222233', $donation->payment_details['account_number']);

        $this->actingAs($admin)
            ->put(route('admin.payment-methods.banks.update', $bank), [
                'name' => 'BCA',
                'account_number' => '9999000011',
                'account_name' => 'Yayasan Contoh',
                'is_active' => 1,
            ])
            ->assertRedirect();

        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('1111222233')
            ->assertDontSee('9999000011');

        $proofUrl = URL::temporarySignedRoute(
            'donasi.proof.store',
            now()->addHour(),
            ['donation' => $donation],
        );
        $this->post($proofUrl, [
            'payment_proof' => UploadedFile::fake()->image('bukti.png'),
        ])->assertRedirect();

        $this->assertSame(PaymentMethod::TYPE_BANK_TRANSFER, $donation->fresh()->payment_method);
        $this->assertSame('1111222233', $donation->fresh()->payment_details['account_number']);

        $this->actingAs($admin)
            ->delete(route('admin.payment-methods.banks.destroy', $bank))
            ->assertRedirect();

        $donation->refresh();
        $this->assertNull($donation->payment_method_id);
        $this->assertSame('1111222233', $donation->payment_details['account_number']);

        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('1111222233');
    }

    public function test_qris_donation_keeps_its_payment_snapshot_after_qris_is_replaced_and_proof_is_uploaded(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $program = Program::create($this->programData());
        $oldQrisImage = UploadedFile::fake()->image('qris-lama.png');

        $this->actingAs($admin)
            ->put(route('admin.payment-methods.qris.update'), [
                'is_active' => 1,
                'instructions' => 'Gunakan QR lama.',
                'qr_image' => $oldQrisImage,
            ])
            ->assertRedirect();

        $qris = PaymentMethod::query()->where('qris_slot', 'primary')->firstOrFail();
        $oldQrisPath = $qris->qr_image_path;
        $response = $this->post(route('donasi.store', $program), [
            'amount' => '100.000',
            'payment_method_id' => $qris->id,
            'donor_name' => 'Donatur Uji',
            'donor_email' => 'donatur@example.com',
        ]);
        $donation = Donation::firstOrFail();

        $response->assertRedirect();
        $this->assertSame(PaymentMethod::TYPE_QRIS, $donation->payment_method);
        $this->assertSame('Gunakan QR lama.', $donation->payment_details['instructions']);

        $this->actingAs($admin)
            ->put(route('admin.payment-methods.qris.update'), [
                'is_active' => 1,
                'instructions' => 'Gunakan QR baru.',
                'qr_image' => UploadedFile::fake()->image('qris-baru.png'),
            ])
            ->assertRedirect();

        Storage::disk('public')->assertExists($oldQrisPath);
        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('Gunakan QR lama.')
            ->assertSee(Storage::disk('public')->url($oldQrisPath), false);

        $proofUrl = URL::temporarySignedRoute(
            'donasi.proof.store',
            now()->addHour(),
            ['donation' => $donation],
        );
        $this->post($proofUrl, [
            'payment_proof' => UploadedFile::fake()->image('bukti-qris.png'),
        ])->assertRedirect();

        $this->assertSame(PaymentMethod::TYPE_QRIS, $donation->fresh()->payment_method);
        $this->assertSame($oldQrisPath, $donation->fresh()->payment_details['qr_image_path']);
    }

    public function test_donation_cannot_use_an_inactive_payment_method(): void
    {
        $bank = PaymentMethod::create([
            'type' => PaymentMethod::TYPE_BANK_TRANSFER,
            'name' => 'BCA',
            'account_number' => '1234567890',
            'account_name' => 'Yayasan Contoh',
            'is_active' => false,
        ]);
        $program = Program::create($this->programData());

        $this->post(route('donasi.store', $program), [
            'amount' => '100.000',
            'payment_method_id' => $bank->id,
            'donor_name' => 'Donatur Uji',
            'donor_email' => 'donatur@example.com',
        ])
            ->assertRedirect()
            ->assertSessionHasErrors(['payment_method_id' => 'Metode pembayaran tidak tersedia.']);

        $this->assertDatabaseCount('donations', 0);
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
}
