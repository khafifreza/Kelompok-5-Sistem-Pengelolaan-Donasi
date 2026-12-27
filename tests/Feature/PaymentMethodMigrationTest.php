<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\Program;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentMethodMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_payment_snapshots_preserves_existing_manual_donations(): void
    {
        $migration = require database_path('migrations/2026_12_19_153314_add_payment_method_details_to_donations_table.php');
        $migration->down();

        $program = Program::create([
            'title' => 'Program Uji',
            'category_id' => \App\Models\Category::where('name', 'Pendidikan')->value('id'),
            'description' => 'Bantuan pendidikan.',
            'image' => 'https://example.com/program.jpg',
            'target_amount' => 1000000,
            'status' => Program::STATUS_ACTIVE,
        ]);
        $donation = Donation::create([
            'program_id' => $program->id,
            'invoice' => 'INV-MANUAL-BEFORE-MIGRATION',
            'donor_name' => 'Donatur Lama',
            'amount' => 50000,
            'payment_method' => Donation::PAYMENT_METHOD_BANK_TRANSFER,
            'status' => Donation::STATUS_PENDING,
        ]);

        $migration->up();

        $this->assertDatabaseHas('donations', [
            'id' => $donation->id,
            'invoice' => 'INV-MANUAL-BEFORE-MIGRATION',
            'payment_method' => Donation::PAYMENT_METHOD_BANK_TRANSFER,
            'payment_method_id' => null,
            'payment_details' => null,
        ]);
    }
}
