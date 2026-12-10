@extends('themes.nest.layouts.app')

@section('content')
    <main class="main">
        <div class="page-header mt-30 mb-75 rg-archive-header-maroon">
            <div class="container">
                <div class="archive-header">
                    <div class="row align-items-center">
                        <div class="col-xl-12">
                            <h1 class="mb-15">{{ $rule->name }}</h1>
                            <div class="breadcrumb">
                                <a href="{{ route('home') }}" rel="nofollow"><i class="fi-rs-home mr-5"></i>Halaman Utama</a>
                                <span></span> <a href="{{ route('promo.index') }}">Promo</a>
                                <span></span> Detail
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="container mb-50 mt-30">
            <div class="row">
                <div class="col-xl-10 col-lg-12 m-auto">
                    @if($rule->image_url)
                        <figure class="mb-30" style="margin: 0;">
                            <img src="{{ $rule->image_url }}" alt="{{ $rule->name }}" style="width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 16px; border: 1px solid #E3D6C8;">
                        </figure>
                    @endif

                    @unless($eligible)
                        <div class="alert alert-warning mb-30">Promo ini tidak berlaku untuk jenis akun Anda. Berlaku untuk: {{ $audience }}.</div>
                    @endunless

                    <div class="row mb-10">
                        <div class="col-md-7 mb-30">
                            <h3 class="mb-15" style="color: #6A1B1B; font-weight: 800;">{{ $rule->name }}</h3>
                            @if($rule->notes)
                                <p class="mb-20" style="color: #555;">{!! nl2br(e($rule->notes)) !!}</p>
                            @endif
                            @include('cart._bonus_howto', ['rule' => $rule])
                        </div>
                        <div class="col-md-5 mb-30">
                            <div style="border: 1px solid #E3D6C8; border-radius: 14px; background: #fffaf3; padding: 18px 20px;">
                                <div class="fw-bold mb-15" style="color: #6A1B1B;">Ringkasan Promo</div>
                                <div class="mb-15" style="font-size: 22px; font-weight: 800; line-height: 1.3;">
                                    Beli {{ $rule->buy_qty }} {{ $rule->unitLabel() }}<br>
                                    <span class="text-brand">Gratis {{ $rule->gift_qty }} {{ $rule->unitLabel() }}</span>
                                </div>
                                <ul class="list-unstyled mb-20" style="font-size: 14px;">
                                    <li class="mb-5"><i class="fi-rs-calendar mr-5"></i> {{ $rule->periodLabel() }}</li>
                                    <li class="mb-5"><i class="fi-rs-users mr-5"></i> Untuk: {{ $audience }}</li>
                                    <li class="mb-5"><i class="fi-rs-gift mr-5"></i> {{ $rule->isFixed() ? 'Bonus produk tertentu' : 'Bonus pilih sendiri' }}</li>
                                </ul>
                                <a href="{{ route('cart.index') }}" class="btn w-100">Lihat Keranjang <i class="fi-rs-arrow-small-right"></i></a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-lg-12">
                    <h4 class="mb-20 pb-10" style="border-bottom: 1px solid #eee;">Produk yang Harus Dibeli <span class="text-muted" style="font-size: 14px;">({{ $rule->buyProducts->count() }} produk)</span></h4>
                    <div class="row product-grid mb-30">
                        @foreach($rule->buyProducts as $product)
                            @include('themes.nest.partials.product-card', ['product' => $product])
                        @endforeach
                    </div>

                    <h4 class="mt-30 mb-20 pb-10" style="border-bottom: 1px solid #eee;">{{ $rule->isFixed() ? 'Bonus yang Didapat' : 'Pilihan Bonus' }} <span class="text-muted" style="font-size: 14px;">({{ $rule->giftProducts->count() }} produk)</span></h4>
                    <div class="row product-grid">
                        @foreach($rule->giftProducts as $product)
                            @include('themes.nest.partials.product-card', ['product' => $product])
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </main>
@endsection
