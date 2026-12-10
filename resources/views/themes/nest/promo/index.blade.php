@extends('themes.nest.layouts.app')

@section('content')
    <main class="main">
        <div class="page-header mt-30 mb-75 rg-archive-header-maroon">
            <div class="container">
                <div class="archive-header">
                    <div class="row align-items-center">
                        <div class="col-xl-12">
                            <h1 class="mb-15">Promo</h1>
                            <div class="breadcrumb">
                                <a href="{{ route('home') }}" rel="nofollow"><i class="fi-rs-home mr-5"></i>Halaman Utama</a>
                                <span></span> Promo
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="page-content pt-50 pb-50">
            <div class="container">
                <div class="row">
                    <div class="col-lg-12">
                        @if($bonusRules->isNotEmpty())
                            <div class="section-title style-2 mb-30">
                                <h3>Promo Bonus Pembelian</h3>
                                <p>Beli produk tertentu, dapatkan bonus.</p>
                            </div>
                            <div class="row mb-50">
                                @foreach($bonusRules as $rule)
                                    <div class="col-lg-4 col-md-6 mb-30">
                                        <div style="border: 1px solid #E3D6C8; border-radius: 14px; background: #fffaf3; overflow: hidden; height: 100%;">
                                            @if($rule->image_url)
                                                <img src="{{ $rule->image_url }}" alt="{{ $rule->name }}" style="width: 100%; aspect-ratio: 16 / 9; object-fit: cover;">
                                            @endif
                                            <div style="padding: 16px 18px;">
                                                <h5 style="color: #6A1B1B; font-weight: 800;"><i class="fi-rs-gift mr-5"></i>{{ $rule->name }}</h5>
                                                @include('cart._bonus_howto', ['rule' => $rule])
                                                <a href="{{ route('cart.index') }}" class="btn btn-xs mt-15">Belanja Sekarang <i class="fi-rs-arrow-small-right"></i></a>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        @if($products->isEmpty() && $bonusRules->isEmpty())
                            <div class="col-12 text-center py-5">
                                <div class="mb-20">
                                    <i class="fi-rs-label" style="font-size: 64px; color: #ddd;"></i>
                                </div>
                                <h4>Belum ada produk promo aktif saat ini.</h4>
                                <p>Silakan kembali lagi nanti untuk melihat penawaran terbaru kami.</p>
                                <a href="{{ route('home') }}" class="btn btn-xs mt-20">Kembali ke Beranda <i class="fi-rs-arrow-small-right"></i></a>
                            </div>
                        @elseif($products->isNotEmpty())
                        <div class="section-title style-2 wow animate__animated animate__fadeIn">
                            <h3>Produk Promo</h3>
                            <p>Semua produk yang sedang dalam promo aktif.</p>
                        </div>
                            <div class="row product-grid-4">
                                @foreach($products as $product)
                                    @include('themes.nest.partials.product-card', [
                                        'product' => $product,
                                        'showPromoPeriod' => true,
                                    ])
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </main>
@endsection
