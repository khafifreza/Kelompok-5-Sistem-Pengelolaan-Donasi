<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEFAULTS = ['Pendidikan', 'Kemanusiaan', 'Kesehatan', 'Lingkungan', 'Bencana', 'Ekonomi', 'Sosial'];

    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::table('programs', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('title')
                ->constrained()->restrictOnDelete();
        });

        // Isi kategori bawaan + kategori lama yang sudah dipakai program.
        $names = collect(self::DEFAULTS)
            ->merge(DB::table('programs')->distinct()->pluck('category'))
            ->unique(fn (string $name) => mb_strtolower($name));

        foreach ($names as $name) {
            DB::table('categories')->insert(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }

        // Pindahkan data lama ke relasi sebelum kolom teks dihapus.
        foreach (DB::table('categories')->get() as $category) {
            DB::table('programs')->where('category', $category->name)->update(['category_id' => $category->id]);
        }

        Schema::table('programs', function (Blueprint $table) {
            $table->dropColumn('category');
        });

        Schema::table('programs', function (Blueprint $table) {
            $table->unsignedBigInteger('category_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->string('category', 100)->default('')->after('title');
        });

        foreach (DB::table('categories')->get() as $category) {
            DB::table('programs')->where('category_id', $category->id)->update(['category' => $category->name]);
        }

        Schema::table('programs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });

        Schema::dropIfExists('categories');
    }
};
