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
                <div class="col-lg-12">
                    @if($rule->image_url)
                        <figure class="mb-30" style="margin: 0;">
                            <img src="{{ $rule->image_url }}" alt="{{ $rule->name }}" style="width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 16px; border: 1px solid #E3D6C8;">
                        </figure>
                    @endif

                    @unless($eligible)
                        <div class="alert alert-warning mb-30">Promo ini tidak berlaku untuk jenis akun Anda. Berlaku untuk: {{ $audience }}.</div>
                    @endunless
                </div>
            </div>

            <div class="row mb-40">
                <div class="col-lg-8 mb-30">
                    <h2 class="mb-15" style="color: #6A1B1B; font-weight: 800;">{{ ucfirst($rule->name) }}</h2>
                    @if($rule->notes)
                        <p class="mb-20" style="color: #555;">{!! nl2br(e($rule->notes)) !!}</p>
                    @endif
                    @include('cart._bonus_howto', ['rule' => $rule, 'showValidity' => false])
                </div>
                <div class="col-lg-4 mb-30">
                    <div style="border: 1px solid #E3D6C8; border-radius: 14px; background: #fffaf3; padding: 20px 22px;">
                        <div class="text-muted mb-5" style="font-size: 13px; text-transform: uppercase; letter-spacing: .5px;">Ringkasan Promo</div>
                        <div class="mb-20" style="font-size: 24px; font-weight: 800; line-height: 1.3; color: #6A1B1B;">
                            Beli {{ $rule->buy_qty }} {{ $rule->unitLabel() }}<br>
                            Gratis {{ $rule->gift_qty }} {{ $rule->unitLabel() }}
                        </div>
                        <table class="mb-20" style="width: 100%; font-size: 14px;">
                            <tr><td class="text-muted pb-10" style="width: 38%; vertical-align: top;">Periode</td><td class="pb-10"><strong>{{ $rule->periodLabel() }}</strong>@if($rule->ends_at)<br><span class="text-muted">hingga {{ $rule->ends_at->format('H:i') }}</span>@endif</td></tr>
                            <tr><td class="text-muted pb-10" style="vertical-align: top;">Untuk</td><td class="pb-10"><strong>{{ $audience }}</strong></td></tr>
                            <tr><td class="text-muted" style="vertical-align: top;">Bonus</td><td><strong>{{ $rule->isFixed() ? 'Produk tertentu' : 'Pilih sendiri' }}</strong></td></tr>
                        </table>
                        <a href="{{ route('cart.index') }}" class="btn w-100">Lihat Keranjang <i class="fi-rs-arrow-small-right"></i></a>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-lg-12">
                    <h4 class="mb-20 pb-10" style="color: #6A1B1B; border-bottom: 1px solid #E3D6C8;">Produk yang Harus Dibeli <span class="text-muted" style="font-size: 14px; font-weight: 400;">({{ $rule->buyProducts->count() }} produk)</span></h4>
                    <div class="row product-grid mb-30">
                        @foreach($rule->buyProducts as $product)
                            @include('themes.nest.partials.product-card', ['product' => $product])
                        @endforeach
                    </div>

                    <h4 class="mt-20 mb-20 pb-10" style="color: #6A1B1B; border-bottom: 1px solid #E3D6C8;">{{ $rule->isFixed() ? 'Bonus yang Didapat' : 'Pilihan Bonus' }} <span class="text-muted" style="font-size: 14px; font-weight: 400;">({{ $rule->giftProducts->count() }} produk)</span></h4>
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
