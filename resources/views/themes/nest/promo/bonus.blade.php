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
        <div class="container mb-30 mt-50">
            <div class="row">
                <div class="col-xl-10 col-lg-12 m-auto">
                    @if($rule->image_url)
                        <figure class="w-100 m-auto mb-40">
                            <img src="{{ $rule->image_url }}" alt="{{ $rule->name }}" style="max-height: 500px; width: 100%; object-fit: contain; border-radius: 15px;">
                        </figure>
                    @endif

                    <div class="entry-meta meta-1 font-xxs color-grey mb-20">
                        <span class="post-on"><i class="fi-rs-calendar mr-5"></i> Berlaku: {{ $rule->periodLabel() }}</span>
                        <span class="hit-count has-dot">Untuk: {{ $audience }}</span>
                    </div>

                    @unless($eligible)
                        <div class="alert alert-warning mb-30">Promo ini tidak berlaku untuk jenis akun Anda. Berlaku untuk: {{ $audience }}.</div>
                    @endunless

                    @if($rule->notes)
                        <p class="mb-30">{!! nl2br(e($rule->notes)) !!}</p>
                    @endif

                    @include('cart._bonus_howto', ['rule' => $rule])

                </div>
            </div>
            <div class="row">
                <div class="col-lg-12">
                    <h4 class="mt-40 mb-20">Produk yang Harus Dibeli</h4>
                    <div class="row product-grid">
                        @foreach($rule->buyProducts as $product)
                            @include('themes.nest.partials.product-card', ['product' => $product])
                        @endforeach
                    </div>

                    <h4 class="mt-40 mb-20">{{ $rule->isFixed() ? 'Bonus yang Didapat' : 'Pilihan Bonus' }}</h4>
                    <div class="row product-grid">
                        @foreach($rule->giftProducts as $product)
                            @include('themes.nest.partials.product-card', ['product' => $product])
                        @endforeach
                    </div>

                </div>
            </div>
            <div class="row">
                <div class="col-xl-10 col-lg-12 m-auto">
                    <div class="mt-40 mb-30">
                        <a href="{{ route('cart.index') }}" class="btn">Lihat Keranjang <i class="fi-rs-arrow-small-right"></i></a>
                    </div>
                </div>
            </div>
        </div>
    </main>
@endsection
