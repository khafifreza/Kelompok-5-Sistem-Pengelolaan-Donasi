<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') - PeduliLindungi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
</head>
<body>

<nav class="navbar-custom dashboard-nav">
    <div class="navbar-inner">
        <a href="{{ route('home') }}" class="logo">
            <span class="logo-mark"><i class="bi bi-heart-fill"></i></span>
            PeduliLindungi<span class="logo-dot">.</span>
        </a>
        <button class="menu-toggle" type="button" aria-label="Buka menu" aria-expanded="false" onclick="toggleMenu(this)">
            <i class="bi bi-list"></i>
        </button>
        <div class="nav-links">
            <a href="{{ route('dashboard') }}" class="active">Dashboard</a>
            <a href="{{ route('program.index') }}">Program</a>
            <a href="#">Bantuan</a>
        </div>
        <div class="nav-actions">
            <div class="user-profile">
                <span class="avatar">{{ strtoupper(substr(auth()->user()->name, 0, 2)) }}</span>
                <div><strong>{{ auth()->user()->name }}</strong><small>Donatur</small></div>
                <i class="bi bi-chevron-right"></i>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn-logout" title="Logout" aria-label="Logout"><i class="bi bi-box-arrow-right"></i></button>
            </form>
        </div>
    </div>
</nav>

<main>
    @if(session('success'))
        <div class="wrap alert alert-success mt-3" role="status">{{ session('success') }}</div>
    @endif
    @yield('content')
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function toggleMenu(button) {
        const navbar = document.querySelector('.navbar-custom');
        const open = navbar.classList.toggle('menu-open');
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
</script>
</body>
</html>