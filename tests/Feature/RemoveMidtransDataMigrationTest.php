<?php

namespace Tests\Feature;

use App\Models\Donation;
use App\Models\Program;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RemoveMidtransDataMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_deletes_midtrans_donations_and_removes_gateway_columns(): void
    {
        Schema::table('donations', function (Blueprint $table): void {
            $table->string('midtrans_order_id', 50)->nullable()->unique();
            $table->string('midtrans_snap_token')->nullable();
            $table->text('midtrans_redirect_url')->nullable();
            $table->string('midtrans_status', 30)->nullable();
            $table->string('midtrans_payment_type', 50)->nullable();
            $table->string('midtrans_transaction_id', 100)->nullable();
            $table->unsignedSmallInteger('midtrans_attempt')->default(0);
            $table->string('midtrans_payment_preference', 30)->nullable();
        });

        $program = Program::create([
            'title' => 'Program Uji',
            'category_id' => \App\Models\Category::where('name', 'Pendidikan')->value('id'),
            'description' => 'Bantuan pendidikan.',
            'image' => 'https://example.com/program.jpg',
            'target_amount' => 1000000,
            'status' => Program::STATUS_ACTIVE,
        ]);
        $midtransDonation = Donation::create([
            'program_id' => $program->id,
            'invoice' => 'INV-MIDTRANS-OLD',
            'donor_name' => 'Donatur Lama',
            'donor_email' => 'lama@example.com',
            'amount' => 100000,
            'payment_method' => 'midtrans_snap',
            'status' => Donation::STATUS_SUCCESS,
        ]);
        $manualDonation = Donation::create([
            'program_id' => $program->id,
            'invoice' => 'INV-MANUAL-KEEP',
            'donor_name' => 'Donatur Manual',
            'donor_email' => 'manual@example.com',
            'amount' => 100000,
            'payment_method' => Donation::PAYMENT_METHOD_BANK_TRANSFER,
            'status' => Donation::STATUS_SUCCESS,
        ]);

        $migration = require database_path('migrations/2026_12_19_142625_remove_midtrans_data_from_donations_table.php');
        $migration->up();

        $this->assertDatabaseMissing('donations', ['id' => $midtransDonation->id]);
        $this->assertDatabaseHas('donations', ['id' => $manualDonation->id]);
        $this->assertFalse(Schema::hasColumn('donations', 'midtrans_order_id'));
        $this->assertFalse(Schema::hasColumn('donations', 'midtrans_payment_preference'));
    }
}
