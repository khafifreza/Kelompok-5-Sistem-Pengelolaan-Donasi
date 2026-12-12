<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->string('midtrans_order_id', 50)->nullable()->unique()->after('payment_submitted_at');
            $table->string('midtrans_snap_token')->nullable()->after('midtrans_order_id');
            $table->text('midtrans_redirect_url')->nullable()->after('midtrans_snap_token');
            $table->string('midtrans_status', 30)->nullable()->after('midtrans_redirect_url');
            $table->string('midtrans_payment_type', 50)->nullable()->after('midtrans_status');
            $table->string('midtrans_transaction_id', 100)->nullable()->after('midtrans_payment_type');
            $table->unsignedSmallInteger('midtrans_attempt')->default(0)->after('midtrans_transaction_id');
            $table->unsignedTinyInteger('review_rating')->nullable()->after('midtrans_attempt');
            $table->text('review_comment')->nullable()->after('review_rating');
            $table->timestamp('reviewed_at')->nullable()->after('review_comment');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('donations', function (Blueprint $table) {
            $table->dropUnique(['midtrans_order_id']);
            $table->dropColumn([
                'midtrans_order_id',
                'midtrans_snap_token',
                'midtrans_redirect_url',
                'midtrans_status',
                'midtrans_payment_type',
                'midtrans_transaction_id',
                'midtrans_attempt',
                'review_rating',
                'review_comment',
                'reviewed_at',
            ]);
        });
    }
};
