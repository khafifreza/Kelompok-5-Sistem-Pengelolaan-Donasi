<?php

namespace Tests\Feature;

use App\Models\Distribution;
use App\Models\Donation;
use App\Models\Program;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_pages_show_database_data_instead_of_mock_records(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $donor = User::factory()->create();
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, $donor, 'INV-LIVE'));

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee($program->title)
            ->assertSee('Donasi Berhasil')
            ->assertSee('Panel Administrasi')
            ->assertSee('Logout')
            ->assertDontSee('Selamat datang,');

        $this->get(route('admin.program'))
            ->assertOk()
            ->assertSee($program->title)
            ->assertSee('name="title"', false);

        $this->get(route('admin.donasi', ['status' => Donation::STATUS_PENDING]))
            ->assertOk()
            ->assertSee($donation->invoice)
            ->assertSee('Menunggu bukti');

        $this->get(route('admin.donatur'))
            ->assertOk()
            ->assertSee($donor->name)
            ->assertDontSee('Sarah Wijaya');
    }

    public function test_only_admins_can_download_donation_payment_proofs(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $donor = User::factory()->create();
        $program = Program::create($this->programData());
        $proof = UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf');
        $proofPath = $proof->store('donation-proofs', 'local');
        $donation = Donation::create($this->donationData($program, $donor, 'INV-PROOF') + [
            'payment_proof' => $proofPath,
        ]);

        $this->get(route('admin.donations.proof', $donation))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get(route('admin.donations.proof', $donation))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.donations.proof', $donation))
            ->assertDownload();
    }

    public function test_admin_can_update_and_delete_a_program_without_donations(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $program = Program::create($this->programData());
        $updatedProgramData = $this->programData([
            'title' => 'Program Diperbarui',
            'target_amount' => 150000000,
            'status' => Program::STATUS_CLOSED,
        ]);
        unset($updatedProgramData['image']);

        $this->actingAs($admin)
            ->put(route('admin.programs.update', $program), $updatedProgramData)
            ->assertRedirect();

        $this->assertDatabaseHas('programs', [
            'id' => $program->id,
            'title' => 'Program Diperbarui',
            'target_amount' => 150000000,
            'status' => Program::STATUS_CLOSED,
        ]);

        $this->delete(route('admin.programs.destroy', $program))
            ->assertRedirect();

        $this->assertModelMissing($program);
    }

    public function test_admin_cannot_delete_a_program_with_donation_history(): void
    {
        config(['app.debug' => false]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $donor = User::factory()->create();
        $program = Program::create($this->programData());
        Donation::create($this->donationData($program, $donor, 'INV-PROTECTED'));

        $this->actingAs($admin)
            ->delete(route('admin.programs.destroy', $program))
            ->assertConflict()
            ->assertSee('Aksi tidak dapat diproses');

        $this->assertModelExists($program);
    }

    public function test_admin_program_validation_returns_indonesian_errors_without_creating_data(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->post(route('admin.programs.store'), [
                '_form' => 'program-create',
                'title' => '',
                'category_id' => '',
                'description' => '',
                'target_amount' => 1000,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors(['title', 'category_id', 'description', 'target_amount'])
            ->assertSessionHasErrors(['title' => 'Nama program wajib diisi.']);

        $this->assertDatabaseCount('programs', 0);
    }

    public function test_admin_cannot_create_a_program_with_an_unavailable_category(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->post(route('admin.programs.store'), $this->programData([
                'category_id' => 999999,
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors(['category_id' => 'Kategori program yang dipilih tidak valid.']);

        $this->assertDatabaseCount('programs', 0);
    }

    public function test_admin_can_create_a_program_with_an_uploaded_image(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->post(route('admin.programs.store'), $this->programData([
                'image' => UploadedFile::fake()->image('program.jpg'),
            ]))
            ->assertRedirect();

        $program = Program::firstOrFail();
        $this->assertDatabaseHas('programs', [
            'id' => $program->id,
            'image' => $program->getRawOriginal('image'),
        ]);
        Storage::disk('public')->assertExists($program->getRawOriginal('image'));

        $this->getJson('/api/programs')
            ->assertOk()
            ->assertJsonPath('data.0.image', Storage::disk('public')->url($program->getRawOriginal('image')));
    }

    public function test_admin_cannot_upload_a_non_image_as_a_program_photo(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->post(route('admin.programs.store'), $this->programData([
                'image' => UploadedFile::fake()->create('program.txt', 10, 'text/plain'),
            ]))
            ->assertRedirect()
            ->assertSessionHasErrors(['image']);

        $this->assertDatabaseCount('programs', 0);
        Storage::disk('public')->assertDirectoryEmpty('programs');
    }

    public function test_admin_can_replace_a_program_image_and_keep_it_when_no_new_file_is_uploaded(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $program = Program::create($this->programData());
        $legacyImage = $program->getRawOriginal('image');

        $this->actingAs($admin)
            ->put(route('admin.programs.update', $program), $this->programData(['image' => null]))
            ->assertRedirect();

        $this->assertDatabaseHas('programs', ['id' => $program->id, 'image' => $legacyImage]);

        $this->put(route('admin.programs.update', $program), $this->programData([
            'image' => UploadedFile::fake()->image('replacement.jpg'),
        ]))
            ->assertRedirect();

        $program->refresh();
        $uploadedImage = $program->getRawOriginal('image');
        $this->assertNotSame($legacyImage, $uploadedImage);
        Storage::disk('public')->assertExists($uploadedImage);

        $this->put(route('admin.programs.update', $program), $this->programData(['image' => null]))
            ->assertRedirect();

        $this->assertDatabaseHas('programs', ['id' => $program->id, 'image' => $uploadedImage]);
        Storage::disk('public')->assertExists($uploadedImage);
    }

    public function test_admin_program_list_filters_by_title_category_and_status(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Program::create($this->programData());
        Program::create($this->programData([
            'title' => 'Program Kesehatan',
            'category_id' => \App\Models\Category::where('name', 'Kesehatan')->value('id'),
            'status' => Program::STATUS_CLOSED,
        ]));

        $this->actingAs($admin)
            ->get(route('admin.program', [
                'q' => 'Pendidikan',
                'category_id' => \App\Models\Category::where('name', 'Pendidikan')->value('id'),
                'status' => Program::STATUS_ACTIVE,
            ]))
            ->assertOk()
            ->assertSee('Program Pendidikan')
            ->assertDontSee('Program Kesehatan');
    }

    public function test_admin_can_record_filter_and_delete_distribution(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $program = Program::create($this->programData());
        $donor = User::factory()->create();
        Donation::create($this->donationData($program, $donor, 'INV-DISTRIBUTION'));
        $donation = Donation::where('invoice', 'INV-DISTRIBUTION')->firstOrFail();
        $donation->markAsPaid();

        $this->actingAs($admin)
            ->post(route('admin.distributions.store'), [
                'program_id' => $program->id,
                'recipient_name' => 'Keluarga Penerima',
                'amount' => 25000,
                'distributed_at' => '2026-12-12',
                'notes' => 'Bantuan pangan',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $distribution = Distribution::firstOrFail();
        $this->assertDatabaseHas('distributions', [
            'program_id' => $program->id,
            'recipient_name' => 'Keluarga Penerima',
            'amount' => 25000,
        ]);

        $this->get(route('admin.penyaluran', ['q' => 'Keluarga Penerima']))
            ->assertOk()
            ->assertSee('Keluarga Penerima')
            ->assertSee('Rp 25.000');

        $this->delete(route('admin.distributions.destroy', $distribution))
            ->assertRedirect();

        $this->assertModelMissing($distribution);
    }

    public function test_distribution_cannot_exceed_available_donation_amount(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $program = Program::create($this->programData());
        $donation = Donation::create($this->donationData($program, User::factory()->create(), 'INV-AVAILABLE'));
        $donation->markAsPaid();

        $this->actingAs($admin)
            ->post(route('admin.distributions.store'), [
                'program_id' => $program->id,
                'recipient_name' => 'Penerima Terlalu Besar',
                'amount' => 50001,
                'distributed_at' => '2026-12-12',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('distributions', 0);
    }

    public function test_donor_is_forbidden_from_admin_pages_with_a_friendly_403_page(): void
    {
        config(['app.debug' => false]);

        $this->actingAs(User::factory()->create())
            ->get(route('admin.dashboard'))
            ->assertForbidden()
            ->assertSee('Akses ditolak');
    }

    /**
     * @return array<string, mixed>
     */
    private function programData(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Program Pendidikan',
            'category_id' => \App\Models\Category::where('name', 'Pendidikan')->value('id'),
            'description' => 'Bantuan pendidikan untuk anak.',
            'image' => 'https://example.com/program.jpg',
            'target_amount' => 120000000,
            'status' => Program::STATUS_ACTIVE,
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private function donationData(Program $program, User $donor, string $invoice): array
    {
        return [
            'program_id' => $program->id,
            'user_id' => $donor->id,
            'invoice' => $invoice,
            'donor_name' => $donor->name,
            'donor_email' => $donor->email,
            'amount' => 50000,
            'status' => Donation::STATUS_PENDING,
        ];
    }
}
