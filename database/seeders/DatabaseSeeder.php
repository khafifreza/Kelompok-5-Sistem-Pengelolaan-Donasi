<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Program;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::firstOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name' => 'Administrator',
                'phone' => '081234567891',
                'password' => 'DemoPass123!',
                'role' => User::ROLE_ADMIN,
            ],
        );

        User::firstOrCreate(
            ['email' => 'user@example.com'],
            [
                'name' => 'Demo User',
                'phone' => '081234567890',
                'password' => 'DemoPass123!',
                'role' => User::ROLE_DONOR,
            ],
        );

        foreach ([
            [
                'title' => 'Pendidikan untuk Anak Pelosok',
                'category' => 'Pendidikan',
                'image' => 'https://images.unsplash.com/photo-1497633762265-9d179a990aa6?auto=format&fit=crop&w=800&q=80',
                'target_amount' => 120000000,
                'description' => 'Membantu anak-anak di daerah pelosok mendapatkan akses pendidikan yang layak.',
            ],
            [
                'title' => 'Paket Pangan Keluarga Prasejahtera',
                'category' => 'Kemanusiaan',
                'image' => 'https://images.unsplash.com/photo-1488521787991-ed7bbaae773c?auto=format&fit=crop&w=800&q=80',
                'target_amount' => 80000000,
                'description' => 'Menyediakan paket pangan untuk keluarga prasejahtera.',
            ],
            [
                'title' => 'Layanan Kesehatan Desa',
                'category' => 'Kesehatan',
                'image' => 'https://images.unsplash.com/photo-1532629345422-7515f3d16bb6?auto=format&fit=crop&w=800&q=80',
                'target_amount' => 75000000,
                'description' => 'Menyediakan layanan kesehatan gratis untuk warga desa.',
            ],
            [
                'title' => 'Air Bersih untuk Pulau Terdepan',
                'category' => 'Lingkungan',
                'image' => 'https://images.unsplash.com/photo-1542810634-71277d95dcbb?auto=format&fit=crop&w=800&q=80',
                'target_amount' => 95000000,
                'description' => 'Membangun sumur dan sistem penyaluran air bersih untuk warga pulau terdepan.',
            ],
            [
                'title' => 'Rumah Aman Korban Bencana',
                'category' => 'Bencana',
                'image' => 'https://images.unsplash.com/photo-1469571486292-0ba58a3f068b?auto=format&fit=crop&w=800&q=80',
                'target_amount' => 150000000,
                'description' => 'Memberikan tempat tinggal sementara dan kebutuhan dasar bagi korban bencana.',
            ],
            [
                'title' => 'Beasiswa Anak Berprestasi',
                'category' => 'Pendidikan',
                'image' => 'https://images.unsplash.com/photo-1509062522246-3755977927d7?auto=format&fit=crop&w=800&q=80',
                'target_amount' => 65000000,
                'description' => 'Memberikan dukungan biaya sekolah dan buku bagi siswa berprestasi dari keluarga kurang mampu.',
            ],
            [
                'title' => 'Dapur Umum untuk Lansia',
                'category' => 'Kemanusiaan',
                'image' => 'https://images.unsplash.com/photo-1593113598332-cd288d649433?auto=format&fit=crop&w=800&q=80',
                'target_amount' => 55000000,
                'description' => 'Menyalurkan makanan bergizi dan rutin kepada lansia yang hidup sendiri.',
            ],
            [
                'title' => 'Gerobak Usaha Pelaku UMKM',
                'category' => 'Ekonomi',
                'image' => 'https://images.unsplash.com/photo-1529156069898-49953e39b3ac?auto=format&fit=crop&w=800&q=80',
                'target_amount' => 45000000,
                'description' => 'Memberikan bantuan peralatan usaha dan gerobak bagi pelaku UMKM kecil.',
            ],
            [
                'title' => 'Rehabilitasi Difabel Mandiri',
                'category' => 'Sosial',
                'image' => 'https://images.unsplash.com/photo-1559234938-b60fff04894d?auto=format&fit=crop&w=800&q=80',
                'target_amount' => 70000000,
                'description' => 'Menyediakan terapi, alat bantu, dan pelatihan keterampilan untuk penyandang disabilitas.',
            ],
            [
                'title' => 'Penghijauan Wilayah Rawan Banjir',
                'category' => 'Lingkungan',
                'image' => 'https://images.unsplash.com/photo-1542601906990-b4d3fb778b09?auto=format&fit=crop&w=800&q=80',
                'target_amount' => 60000000,
                'description' => 'Menanam pohon dan membangun ruang hijau untuk mengurangi risiko banjir.',
            ],
        ] as $program) {
            $category = Category::firstOrCreate(['name' => $program['category']]);
            unset($program['category']);

            Program::updateOrCreate(
                ['title' => $program['title']],
                $program + ['category_id' => $category->id, 'status' => Program::STATUS_ACTIVE],
            );
        }

        User::updateOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name' => 'Demo Admin',
                'phone' => '081234567891',
                'role' => 'admin',
                'password' => 'DemoPass123!',
            ],
        );
    }
}
