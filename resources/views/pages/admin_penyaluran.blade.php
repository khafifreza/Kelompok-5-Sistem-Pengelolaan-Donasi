@extends('layouts.admin')
@section('title', 'Penyaluran Bantuan')

@section('content')
<div class="page-header-custom">
    <div>
        <div class="breadcrumb-custom">Manajemen Keuangan</div>
        <h1 class="page-title">Penyaluran Bantuan</h1>
        <p class="page-subtitle">Catat bantuan yang telah disalurkan beserta bukti dan penerimanya.</p>
    </div>
</div>

<div class="tabs-custom">
    <a href="{{ route('admin.donasi') }}" class="tab-item">Donasi Masuk</a>
    <a href="{{ route('admin.penyaluran') }}" class="tab-item active">Penyaluran Bantuan</a>
</div>

<div class="stats-row" style="grid-template-columns: repeat(3, 1fr);">
    <div class="stat-card">
        <div class="stat-icon"><i class="bi bi-cash-stack"></i></div>
        <div>
            <small>Donasi Berhasil</small>
            <strong>{{ \App\Models\Program::rupiah($stats['successful_amount']) }}</strong>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><i class="bi bi-send-check"></i></div>
        <div>
            <small>Sudah Disalurkan</small>
            <strong>{{ \App\Models\Program::rupiah($stats['distributed_amount']) }}</strong>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon"><i class="bi bi-wallet2"></i></div>
        <div>
            <small>Dana Tersedia</small>
            <strong>{{ \App\Models\Program::rupiah($stats['available_amount']) }}</strong>
        </div>
    </div>
</div>

<div class="content-card">
    <div class="card-header-custom">
        <h2 class="card-title">Catat Penyaluran Baru</h2>
    </div>

    <form method="POST" action="{{ route('admin.distributions.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="distribution_program">Program Bantuan</label>
                <select class="form-control form-control-custom" id="distribution_program" name="program_id" required>
                    <option value="">Pilih program</option>
                    @foreach($programs as $program)
                        @php
                            $distributedForProgram = (int) ($program->distributions_sum_amount ?? 0);
                            $availableForProgram = max(0, $program->raisedAmount() - $distributedForProgram);
                        @endphp
                        <option value="{{ $program->id }}" @selected(old('program_id') == $program->id)>
                            {{ $program->title }} (tersedia {{ \App\Models\Program::rupiah($availableForProgram) }})
                        </option>
                    @endforeach
                </select>
                @error('program_id')
                    <div class="text-danger small mt-1">{{ $message }}</div>
                @enderror
            </div>
            <div class="col-md-6">
                <label class="form-label" for="recipient_name">Nama Penerima / Lembaga</label>
                <input class="form-control form-control-custom" id="recipient_name" name="recipient_name"
                       value="{{ old('recipient_name') }}" maxlength="255" required>
                @error('recipient_name')
                    <div class="text-danger small mt-1">{{ $message }}</div>
                @enderror
            </div>
            <div class="col-md-4">
                <label class="form-label" for="distribution_amount">Nominal</label>
                <input class="form-control form-control-custom" id="distribution_amount" name="amount"
                       type="number" min="1" value="{{ old('amount') }}" required>
                @error('amount')
                    <div class="text-danger small mt-1">{{ $message }}</div>
                @enderror
            </div>
            <div class="col-md-4">
                <label class="form-label" for="distributed_at">Tanggal Penyaluran</label>
                <input class="form-control form-control-custom" id="distributed_at" name="distributed_at"
                       type="date" value="{{ old('distributed_at', now()->toDateString()) }}" required>
                @error('distributed_at')
                    <div class="text-danger small mt-1">{{ $message }}</div>
                @enderror
            </div>
            <div class="col-md-4">
                <label class="form-label" for="proof">Bukti Penyaluran</label>
                <input class="form-control form-control-custom" id="proof" name="proof" type="file"
                       accept="image/jpeg,image/png,image/webp">
                @error('proof')
                    <div class="text-danger small mt-1">{{ $message }}</div>
                @enderror
            </div>
            <div class="col-12">
                <label class="form-label" for="distribution_notes">Catatan</label>
                <textarea class="form-control form-control-custom" id="distribution_notes" name="notes"
                          rows="3" maxlength="2000" placeholder="Contoh: bantuan sembako untuk 50 kepala keluarga">{{ old('notes') }}</textarea>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check2-circle"></i> Simpan Penyaluran
                </button>
            </div>
        </div>
    </form>
</div>

<div class="content-card">
    <form method="GET" action="{{ route('admin.penyaluran') }}" class="card-header-custom">
        <div class="search-box">
            <i class="bi bi-search"></i>
            <input type="search" name="q" value="{{ $search }}" placeholder="Cari penerima, program, atau catatan..." aria-label="Cari penyaluran">
        </div>
        <div class="filter-group">
            <select class="form-control-custom" name="program" aria-label="Filter program">
                <option value="">Semua Program</option>
                @foreach($programs as $program)
                    <option value="{{ $program->id }}" @selected($programId === $program->id)>{{ $program->title }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-outline-custom">Filter</button>
            @if($search !== '' || $programId !== null)
                <a class="btn btn-ghost" href="{{ route('admin.penyaluran') }}">Reset</a>
            @endif
        </div>
    </form>

    <div class="table-responsive">
        <table class="table admin-table">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Program</th>
                    <th>Penerima</th>
                    <th>Nominal</th>
                    <th>Catatan</th>
                    <th>Bukti</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($distributions as $distribution)
                    <tr>
                        <td>{{ $distribution->distributed_at->locale('id')->isoFormat('D MMM YYYY') }}</td>
                        <td><strong>{{ $distribution->program->title }}</strong></td>
                        <td>{{ $distribution->recipient_name }}</td>
                        <td><strong>{{ \App\Models\Program::rupiah($distribution->amount) }}</strong></td>
                        <td>{{ $distribution->notes ?: '-' }}</td>
                        <td>
                            @if($distribution->proofUrl())
                                <a href="{{ $distribution->proofUrl() }}" target="_blank" rel="noopener" class="btn btn-outline-custom btn-sm">
                                    <i class="bi bi-image"></i> Lihat
                                </a>
                            @else
                                <span class="text-muted">Tidak ada</span>
                            @endif
                        </td>
                        <td>
                            <form method="POST" action="{{ route('admin.distributions.destroy', $distribution) }}"
                                  onsubmit="return confirm('Hapus catatan penyaluran ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger btn-sm">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted">Belum ada catatan penyaluran.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $distributions->links() }}</div>
</div>
@endsection
