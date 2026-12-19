<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Admin') - PeduliLindungi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    

</head>
<body>

<div class="admin-layout">
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-brand">
            <a href="/" class="logo">
                <span class="logo-mark"><i class="bi bi-heart-fill"></i></span>
                PeduliLindungi<span class="logo-dot">.</span>
            </a>
        </div>
        <ul class="sidebar-menu">
            <li>
                <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                    <i class="bi bi-house"></i> Dashboard
                </a>
            </li>
            <li>
                <a href="{{ route('admin.donasi') }}" class="{{ request()->routeIs('admin.donasi') ? 'active' : '' }}">
                    <i class="bi bi-wallet2"></i> Donasi Masuk
                </a>
            </li>
            <li>
                <a href="{{ route('admin.payment-methods.index') }}" class="{{ request()->routeIs('admin.payment-methods.*') ? 'active' : '' }}">
                    <i class="bi bi-credit-card"></i> Metode Pembayaran
                </a>
            </li>
            <li>
                <a href="{{ route('admin.program') }}" class="{{ request()->routeIs('admin.program') ? 'active' : '' }}">
                    <i class="bi bi-grid"></i> Kelola Program
                </a>
            </li>
            <li>
                <a href="{{ route('admin.penyaluran') }}" class="{{ request()->routeIs('admin.penyaluran') ? 'active' : '' }}">
                    <i class="bi bi-send"></i> Penyaluran Bantuan
                </a>
            </li>
            <li>
                <a href="{{ route('admin.donatur') }}" class="{{ request()->routeIs('admin.donatur') ? 'active' : '' }}">
                    <i class="bi bi-people"></i> Data Donatur
                </a>
            </li>
            <li>
                <a href="{{ route('admin.laporan') }}" class="{{ request()->routeIs('admin.laporan') ? 'active' : '' }}">
                    <i class="bi bi-file-earmark-text"></i> Laporan
                </a>
            </li>
        </ul>
        <div class="sidebar-footer">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="sidebar-logout">
                    <i class="bi bi-box-arrow-right"></i>
                    <span>Logout</span>
                </button>
            </form>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="top-bar">
            <button class="admin-menu-toggle" type="button" aria-label="Buka navigasi" onclick="toggleAdminMenu()">
                <i class="bi bi-list"></i>
            </button>
            <div class="breadcrumb-custom mb-0">Panel Administrasi</div>
        </div>

        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif
        @yield('content')
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function toggleAdminMenu() {
        document.querySelector('.sidebar').classList.toggle('open');
    }
</script>
@yield('scripts')
</body>
</html>