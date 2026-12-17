<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // The column is already created by add_payment_fields_to_donations_table.
        // Keep this migration as a no-op to support databases with both migrations recorded.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // This migration does not own a schema change, so it has no rollback action.
    }
};
