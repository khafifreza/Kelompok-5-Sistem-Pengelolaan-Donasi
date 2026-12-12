@extends('layouts.app')

@section('title', 'Beranda')

@section('content')
<section class="hero wrap">
    <div class="hero-copy">
        <div class="eyebrow">Platform kebaikan terpercaya</div>
        <h1>Bantu Sesama <br>dengan <em>Transparan.</em></h1>
        <p>Setiap kebaikan berarti. Salurkan bantuan dengan aman, pantau dampaknya, dan hadirkan harapan bagi mereka yang membutuhkan.</p>
        
        <div class="hero-buttons">
            <a href="{{ route('program.index') }}" class="btn btn-primary">Mulai Berbagi <i class="bi bi-arrow-right"></i></a>
        </div>

        <div class="trust-row">
            <div class="review-trust-icon">
                <i class="bi bi-star-fill"></i>
            </div>
            <div>
                @if($reviewCount > 0)
                    <strong>{{ number_format($averageRating, 1) }}/5</strong>
                    <small>{{ $reviewCount }} ulasan dari donatur</small>
                @else
                    <strong>Ulasan donatur</strong>
                    <small>Belum ada ulasan yang dikirim</small>
                @endif
            </div>
        </div>
    </div>

    <div class="hero-visual">
        <div class="hero-shape"></div>
        <img src="https://cdn.setneg.go.id/_multimedia/photo/20260816/1959WhatsApp_Image_2026-08-16_at_5.49.26_PM.jpeg">
    
        <div class="floating-card safe-card">
            <i class="bi bi-shield-check"></i>
            <span style="font-weight: 600; font-size: 14px; color: var(--primary);">Donasi aman & tercatat</span>
        </div>
    
        <div class="floating-card impact-card">
            <div class="float-icon">
                <i class="bi bi-shield-check"></i>
            </div>
            <div>
                <small style="display: block; color: var(--text-muted); font-size: 12px; margin-bottom: 2px;">Pembayaran</small>
                <strong style="font-size: 15px; color: var(--text-dark);">Dikonfirmasi otomatis</strong>
            </div>
        </div>
    </div>
</section>

<section class="stats-band" id="transparansi">
    <div class="wrap stats-grid">
        <div>
            <div class="stats-top">
                <span>Total Terkumpul</span>
                <small>Dari donasi berhasil</small>
            </div>
            <strong>{{ \App\Models\Program::rupiah($homeStats['raised_amount']) }}</strong>
        </div>
        <div>
            <div class="stats-top">
                <span>Telah Tersalurkan</span>
                <small>Penyaluran tercatat</small>
            </div>
            <strong>{{ \App\Models\Program::rupiah($homeStats['distributed_amount']) }}</strong>
        </div>
        <div>
            <div class="stats-top">
                <span>Donasi Berhasil</span>
                <small>Sudah terkonfirmasi</small>
            </div>
            <strong>{{ number_format($homeStats['successful_donations'], 0, ',', '.') }}</strong>
        </div>
    </div>
</section>

<section class="program-section" id="program">
    <div class="wrap">
        <div class="section-heading">
            <div>
                <div class="eyebrow">Program pilihan</div>
                <h2>Berbagi untuk perubahan nyata</h2>
                <p style="color: var(--text-muted); margin:0;">Pilih program yang paling dekat dengan kepedulianmu.</p>
            </div>
            <a href="{{ route('program.index') }}" class="see-all">Lihat semua program <i class="bi bi-arrow-right"></i></a>
        </div>

        <div class="program-grid">
            @foreach($programs as $program)
            <article class="program-card">
                <div class="program-image">
                    <img src="{{ $program['image'] }}" alt="{{ $program['title'] }}">
                    <span>{{ $program['category'] }}</span>
                </div>
                <div class="program-content">
                    <h3>{{ $program['title'] }}</h3>
                    <div class="progress-label"><span>Terkumpul</span><strong>{{ $program['progress'] }}%</strong></div>
                    <div class="progress"><i style="width: {{ $program['progress'] }}%;"></i></div>
                    <div class="amount"><strong>{{ $program['raised'] }}</strong><span>dari {{ $program['target'] }}</span></div>
                    <a href="{{ route('program.show', $program['id']) }}" class="btn btn-outline-custom">Donasi Sekarang <i class="bi bi-arrow-right"></i></a>
                </div>
            </article>
            @endforeach
        </div>
    </div>
</section>

<section class="reviews-section" aria-labelledby="reviews-title">
    <div class="wrap">
        <div class="section-heading">
            <div>
                <div class="eyebrow">Cerita kebaikan</div>
                <h2 id="reviews-title">Ulasan dari para donatur</h2>
                <p style="color: var(--text-muted); margin:0;">Ulasan dikirim setelah pembayaran berhasil.</p>
            </div>
        </div>

        @if($reviews->isNotEmpty())
            <div id="donorReviewsCarousel" class="carousel slide reviews-carousel" data-bs-ride="carousel" data-bs-interval="6000">
                <div class="carousel-inner">
                    @foreach($reviews as $review)
                        <article class="carousel-item {{ $loop->first ? 'active' : '' }}">
                            <div class="review-card">
                                <div class="review-stars" aria-label="{{ $review->review_rating }} dari 5 bintang">
                                    @for($star = 1; $star <= 5; $star++)
                                        <i class="bi {{ $star <= $review->review_rating ? 'bi-star-fill' : 'bi-star' }}" aria-hidden="true"></i>
                                    @endfor
                                </div>
                                <blockquote>“{{ $review->review_comment }}”</blockquote>
                                <div class="review-author">
                                    <strong>{{ $review->display_name }}</strong>
                                    <span>{{ $review->program->title }}</span>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
                @if($reviews->count() > 1)
                    <button class="carousel-control-prev" type="button" data-bs-target="#donorReviewsCarousel" data-bs-slide="prev" aria-label="Ulasan sebelumnya">
                        <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                    </button>
                    <button class="carousel-control-next" type="button" data-bs-target="#donorReviewsCarousel" data-bs-slide="next" aria-label="Ulasan berikutnya">
                        <span class="carousel-control-next-icon" aria-hidden="true"></span>
                    </button>
                @endif
            </div>
        @else
            <div class="reviews-empty">
                <i class="bi bi-chat-heart"></i>
                <p>Belum ada ulasan. Setelah donasi berhasil, donatur bisa berbagi pengalamannya di sini.</p>
            </div>
        @endif
    </div>
</section>
@endsection