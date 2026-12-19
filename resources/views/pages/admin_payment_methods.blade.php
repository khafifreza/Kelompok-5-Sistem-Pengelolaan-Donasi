@extends('layouts.admin')
@section('title', 'Metode Pembayaran')

@section('content')
<div class="page-header-custom">
    <div>
        <div class="breadcrumb-custom">Pengaturan Donasi</div>
        <h1 class="page-title">Metode Pembayaran</h1>
        <p class="page-subtitle">Atur rekening bank dan QRIS yang ditampilkan kepada donatur.</p>
    </div>
</div>

@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="content-card p-4 mb-4">
    <div class="card-header-custom">
        <div>
            <h2 class="card-title">Tambah rekening bank</h2>
            <p class="text-muted mb-0">Rekening aktif akan tersedia sebagai pilihan pembayaran donasi.</p>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.payment-methods.banks.store') }}" class="row g-3">
        @csrf
        <div class="col-md-4">
            <label for="new-bank-name" class="form-label">Nama bank</label>
            <input id="new-bank-name" name="name" class="form-control" value="{{ old('_form') === 'bank-create' ? old('name') : '' }}" required maxlength="100">
            @if(old('_form') === 'bank-create') @error('name') <small class="text-danger" role="alert">{{ $message }}</small> @enderror @endif
        </div>
        <div class="col-md-4">
            <label for="new-bank-number" class="form-label">Nomor rekening</label>
            <input id="new-bank-number" name="account_number" class="form-control" value="{{ old('_form') === 'bank-create' ? old('account_number') : '' }}" required maxlength="80">
            @if(old('_form') === 'bank-create') @error('account_number') <small class="text-danger" role="alert">{{ $message }}</small> @enderror @endif
        </div>
        <div class="col-md-4">
            <label for="new-bank-owner" class="form-label">Nama pemilik rekening</label>
            <input id="new-bank-owner" name="account_name" class="form-control" value="{{ old('_form') === 'bank-create' ? old('account_name') : '' }}" required maxlength="255">
            @if(old('_form') === 'bank-create') @error('account_name') <small class="text-danger" role="alert">{{ $message }}</small> @enderror @endif
        </div>
        <div class="col-12">
            <label for="new-bank-instructions" class="form-label">Instruksi transfer (opsional)</label>
            <textarea id="new-bank-instructions" name="instructions" class="form-control" rows="2" maxlength="1000">{{ old('_form') === 'bank-create' ? old('instructions') : '' }}</textarea>
            @if(old('_form') === 'bank-create') @error('instructions') <small class="text-danger" role="alert">{{ $message }}</small> @enderror @endif
        </div>
        <div class="col-12 d-flex align-items-center justify-content-between">
            <label class="form-check">
                <input type="hidden" name="is_active" value="0">
                <input class="form-check-input" type="checkbox" name="is_active" value="1" checked>
                <span class="form-check-label">Aktif</span>
            </label>
            <input type="hidden" name="_form" value="bank-create">
            <button type="submit" class="btn btn-primary"><i class="bi bi-plus"></i> Tambah rekening</button>
        </div>
        @if(old('_form') === 'bank-create') @error('is_active') <div class="col-12"><small class="text-danger" role="alert">{{ $message }}</small></div> @enderror @endif
    </form>
</div>

<div class="content-card p-4 mb-4">
    <div class="card-header-custom">
        <div>
            <h2 class="card-title">Rekening bank terdaftar</h2>
            <p class="text-muted mb-0">Nonaktifkan rekening untuk menyembunyikannya tanpa menghapus riwayat donasi.</p>
        </div>
    </div>
    @forelse($paymentMethods as $bank)
        <form method="POST" action="{{ route('admin.payment-methods.banks.update', $bank) }}" class="border rounded p-3 mb-3">
            @csrf
            @method('PUT')
            <div class="row g-3">
                <div class="col-md-4">
                    <label for="bank-name-{{ $bank->id }}" class="form-label">Nama bank</label>
                    <input id="bank-name-{{ $bank->id }}" name="name" class="form-control" value="{{ $bank->name }}" required maxlength="100">
                </div>
                <div class="col-md-4">
                    <label for="bank-number-{{ $bank->id }}" class="form-label">Nomor rekening</label>
                    <input id="bank-number-{{ $bank->id }}" name="account_number" class="form-control" value="{{ $bank->account_number }}" required maxlength="80">
                </div>
                <div class="col-md-4">
                    <label for="bank-owner-{{ $bank->id }}" class="form-label">Nama pemilik rekening</label>
                    <input id="bank-owner-{{ $bank->id }}" name="account_name" class="form-control" value="{{ $bank->account_name }}" required maxlength="255">
                </div>
                <div class="col-12">
                    <label for="bank-instructions-{{ $bank->id }}" class="form-label">Instruksi transfer (opsional)</label>
                    <textarea id="bank-instructions-{{ $bank->id }}" name="instructions" class="form-control" rows="2" maxlength="1000">{{ $bank->instructions }}</textarea>
                </div>
                <div class="col-12 d-flex align-items-center justify-content-between">
                    <label class="form-check">
                        <input type="hidden" name="is_active" value="0">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" @checked($bank->is_active)>
                        <span class="form-check-label">Aktif</span>
                    </label>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-outline-primary btn-sm">Simpan perubahan</button>
                        <button type="submit" class="btn btn-outline-danger btn-sm" form="delete-bank-{{ $bank->id }}">Hapus</button>
                    </div>
                </div>
            </div>
        </form>
        <form id="delete-bank-{{ $bank->id }}" method="POST" action="{{ route('admin.payment-methods.banks.destroy', $bank) }}" onsubmit="return confirm('Hapus rekening {{ $bank->name }}?')">
            @csrf
            @method('DELETE')
        </form>
    @empty
        <p class="text-muted mb-0">Belum ada rekening bank. Tambahkan rekening untuk menerima donasi.</p>
    @endforelse
</div>

<div class="content-card p-4">
    <div class="card-header-custom">
        <div>
            <h2 class="card-title">QRIS</h2>
            <p class="text-muted mb-0">Hanya satu QRIS yang dapat ditampilkan. Gambar lama tetap tersimpan jika masih dipakai donasi tertunda.</p>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.payment-methods.qris.update') }}" enctype="multipart/form-data" class="row g-3">
        @csrf
        @method('PUT')
        <div class="col-md-6">
            <label for="qris-image" class="form-label">Gambar QRIS (JPG, PNG, WEBP; maks. 2 MB)</label>
            <input id="qris-image" type="file" name="qr_image" class="form-control" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
            @error('qr_image') <small class="text-danger" role="alert">{{ $message }}</small> @enderror
        </div>
        @if($qris?->qrImageUrl())
            <div class="col-md-6">
                <span class="form-label d-block">QRIS saat ini</span>
                <img src="{{ $qris->qrImageUrl() }}" alt="Kode QRIS" style="max-width: 180px; max-height: 180px; object-fit: contain;">
            </div>
        @endif
        <div class="col-12">
            <label for="qris-instructions" class="form-label">Instruksi pembayaran (opsional)</label>
            <textarea id="qris-instructions" name="instructions" class="form-control" rows="2" maxlength="1000">{{ old('instructions', $qris?->instructions) }}</textarea>
            @error('instructions') <small class="text-danger" role="alert">{{ $message }}</small> @enderror
        </div>
        <div class="col-12 d-flex align-items-center justify-content-between">
            <label class="form-check">
                <input type="hidden" name="is_active" value="0">
                <input class="form-check-input" type="checkbox" name="is_active" value="1" @checked(old('is_active', $qris?->is_active ?? false))>
                <span class="form-check-label">QRIS aktif</span>
            </label>
            <button type="submit" class="btn btn-primary">Simpan pengaturan QRIS</button>
        </div>
        @error('is_active') <div class="col-12"><small class="text-danger" role="alert">{{ $message }}</small></div> @enderror
    </form>
</div>
@endsection
