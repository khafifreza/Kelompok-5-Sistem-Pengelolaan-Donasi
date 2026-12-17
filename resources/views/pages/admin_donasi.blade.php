@extends('layouts.admin')
@section('title', 'Donasi Masuk')

@section('content')
<div class="page-header-custom">
    <div>
        <div class="breadcrumb-custom">Manajemen Keuangan</div>
        <h1 class="page-title">Donasi Masuk</h1>
        <p class="page-subtitle">Pantau pembayaran Midtrans dan verifikasi bukti transfer manual.</p>
    </div>
</div>

<div class="tabs-custom">
    <a href="{{ route('admin.donasi') }}" class="tab-item active">Donasi Masuk</a>
    <a href="{{ route('admin.penyaluran') }}" class="tab-item">Penyaluran Bantuan</a>
</div>

<div class="content-card">
    @error('status')
        <div class="alert alert-danger" role="alert">{{ $message }}</div>
    @enderror
    <form method="GET" action="{{ route('admin.donasi') }}" class="card-header-custom">
        <div class="search-box">
            <i class="bi bi-search"></i>
            <input type="search" name="q" value="{{ $search }}" placeholder="Cari nama, email, invoice, atau program..." aria-label="Cari donasi">
        </div>
        <div class="filter-group">
            <select class="form-control-custom" name="status" aria-label="Filter status">
                <option value="">Semua Status</option>
                <option value="pending" @selected($status === 'pending')>Menunggu</option>
                <option value="success" @selected($status === 'success')>Berhasil</option>
                <option value="failed" @selected($status === 'failed')>Gagal</option>
            </select>
            <button type="submit" class="btn btn-outline-custom">Filter</button>
            @if($search !== '' || in_array($status, ['pending', 'success', 'failed'], true))
                <a class="btn btn-ghost" href="{{ route('admin.donasi') }}">Reset</a>
            @endif
        </div>
    </form>

    <div class="table-responsive">
        <table class="table admin-table">
            <thead>
                <tr>
                    <th>Invoice</th>
                    <th>Nama Donatur</th>
                    <th>Program</th>
                    <th>Nominal</th>
                    <th>Metode Pembayaran</th>
                    <th>Bukti Transfer</th>
                    <th>Status Gateway</th>
                    <th>Tanggal</th>
                    <th>Status &amp; Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($donations as $donation)
                    <tr>
                        <td>{{ $donation->invoice }}</td>
                        <td>
                            <strong>{{ $donation->donor_name }}</strong>
                            @if($donation->donor_email)
                                <small class="d-block text-muted">{{ $donation->donor_email }}</small>
                            @endif
                        </td>
                        <td>{{ $donation->program->title }}</td>
                        <td><strong>{{ \App\Models\Program::rupiah($donation->amount) }}</strong></td>
                        <td>
                            @if($donation->payment_method === \App\Models\Donation::PAYMENT_METHOD_MIDTRANS)
                                @if($donation->status === \App\Models\Donation::STATUS_SUCCESS && filled($donation->midtrans_payment_type))
                                    {{ $donation->paymentMethodLabel() }}
                                @elseif($donation->midtrans_payment_preference === \App\Models\Donation::PAYMENT_PREFERENCE_BANK_TRANSFER)
                                    Transfer Bank (Virtual Account)
                                @elseif(filled($donation->midtrans_payment_preference))
                                    {{ $donation->paymentPreferenceLabel($donation->midtrans_payment_preference) }}
                                @else
                                    Belum dipilih
                                @endif
                                <small class="d-block text-muted">via Midtrans</small>
                            @elseif($donation->payment_method === \App\Models\Donation::PAYMENT_METHOD_BANK_TRANSFER)
                                Transfer manual
                            @else
                                {{ $donation->paymentMethodLabel() }}
                            @endif
                        </td>
                        <td>
                            @if($donation->payment_proof_path)
                                <a class="btn btn-outline-custom btn-sm" href="{{ route('admin.donations.proof', $donation) }}">
                                    <i class="bi bi-download"></i> Unduh bukti
                                </a>
                            @else
                                <span class="text-muted">Belum diunggah</span>
                            @endif
                        </td>
                        <td>
                            @if($donation->payment_method === \App\Models\Donation::PAYMENT_METHOD_MIDTRANS)
                                <strong>Midtrans</strong>
                                <small class="d-block text-muted">Status Midtrans: {{ $donation->midtrans_status ?? 'belum dimulai' }}</small>
                            @elseif($donation->payment_proof_path)
                                <span class="text-muted">Bukti transfer diterima</span>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td>{{ $donation->created_at->locale('id')->isoFormat('D MMM YYYY') }}</td>
                        <td>
                            @if($donation->status === \App\Models\Donation::STATUS_PENDING)
                                @if($donation->payment_method === \App\Models\Donation::PAYMENT_METHOD_MIDTRANS)
                                    @switch($donation->midtrans_status)
                                        @case('pending')
                                            <span class="badge text-bg-warning">Menunggu pembayaran Midtrans</span>
                                            <small class="d-block text-muted">Menunggu sejak {{ $donation->created_at->locale('id')->diffForHumans() }}</small>
                                            @break
                                        @case('creating')
                                            <span class="badge text-bg-info">Menyiapkan pembayaran Midtrans</span>
                                            @break
                                        @case('error')
                                            <span class="badge text-bg-danger">Gagal menyiapkan pembayaran</span>
                                            <small class="d-block text-muted">Donatur perlu mencoba pembayaran kembali.</small>
                                            @break
                                        @case('unknown')
                                            <span class="badge text-bg-warning">Status transaksi perlu diperiksa</span>
                                            <small class="d-block text-muted">Jangan ulangi pembayaran sebelum status dipastikan.</small>
                                            @break
                                        @case('cancel')
                                        @case('deny')
                                        @case('expire')
                                        @case('failure')
                                            <span class="badge text-bg-danger">Pembayaran Midtrans tidak berhasil</span>
                                            <small class="d-block text-muted">Donatur dapat mencoba kembali pembayaran.</small>
                                            @break
                                        @default
                                            <span class="badge text-bg-secondary">Status Midtrans: {{ $donation->midtrans_status ?? 'belum dimulai' }}</span>
                                    @endswitch
                                @else
                                    <div class="d-flex flex-wrap gap-2">
                                        @if($donation->payment_proof_path)
                                            <form method="POST" action="{{ route('admin.donations.update', $donation) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="success">
                                                <button class="btn btn-primary btn-sm" type="submit">Konfirmasi pembayaran</button>
                                            </form>
                                        @else
                                            <span class="badge text-bg-warning">Menunggu bukti transfer</span>
                                        @endif
                                        <form method="POST" action="{{ route('admin.donations.update', $donation) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="status" value="failed">
                                            <button class="btn btn-outline-danger btn-sm" type="submit">Tandai gagal</button>
                                        </form>
                                    </div>
                                @endif
                            @elseif($donation->status === \App\Models\Donation::STATUS_SUCCESS)
                                <span class="status-badge berhasil">Berhasil</span>
                            @else
                                <span class="badge text-bg-danger">Gagal</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center">Belum ada transaksi yang cocok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $donations->links() }}</div>
</div>
@endsection
