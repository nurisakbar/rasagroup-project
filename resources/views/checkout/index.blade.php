@extends('layouts.shop')
@section('hide_layout_alerts', true)

@section('title', 'Checkout')

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<style>
    .select2-container--default .select2-selection--single {
        background: #ffffff;
        border: 1px solid #ececec;
        border-radius: 12px;
        height: 55px;
        padding: 12px 25px;
        box-shadow: 0 4px 6px rgba(0,0,0,0.02);
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 55px;
        right: 15px;
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 31px;
        padding-left: 0;
        color: #495057;
    }
    .select2-container {
        width: 100% !important;
        max-width: 100% !important;
        display: block !important;
    }
    .select2-selection {
        width: 100% !important;
    }
</style>
@endpush

@section('content')
<div class="page-header breadcrumb-wrap">
    <div class="container">
        <div class="breadcrumb">
            <a href="{{ route('home') }}" rel="nofollow"><i class="fi-rs-home mr-5"></i>Beranda</a>
            <span></span> <a href="{{ route('cart.index') }}">Keranjang</a>
            <span></span> Checkout
        </div>
    </div>
</div>

<div class="container mb-80 mt-50 checkout-page">


    <div id="sessionAlerts">
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show mb-30" role="alert">
                <i class="fi-rs-cross-circle mr-10"></i>{!! nl2br(e(session('error'))) !!}
                @if(str_contains(session('error'), 'Stock tidak mencukupi') || str_contains(session('error'), 'stok'))
                    <div class="mt-15">
                        <form action="{{ route('cart.remove-out-of-stock') }}" method="POST">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-xs btn-outline-danger">Hapus Item Habis Stok</button>
                        </form>
                    </div>
                @endif
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if(session('warning'))
            <div class="alert alert-warning alert-dismissible fade show mb-30" role="alert">
                <i class="fi-rs-exclamation mr-10"></i>{!! nl2br(e(session('warning'))) !!}
                @if(str_contains(session('warning'), 'stok') || str_contains(session('warning'), 'Stok'))
                    <div class="mt-15">
                        <form action="{{ route('cart.remove-out-of-stock') }}" method="POST">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-xs btn-outline-danger">Hapus Item Habis Stok</button>
                        </form>
                    </div>
                @endif
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
    </div>

    <div id="checkoutAlertContainer"></div>

    <form action="{{ route('checkout.store') }}" method="POST" id="checkoutForm">
        @csrf
        @foreach(request('cart_ids', []) as $cartId)
            <input type="hidden" name="cart_ids[]" value="{{ $cartId }}">
        @endforeach
        <div class="row">
            <!-- Left Column - Shipping & Payment -->
            <div class="col-lg-7">
                
                <!-- Address Selection -->
                <div class="mb-25">
                    <div class="d-flex justify-content-between align-items-center mb-15">
                        <h4 class="mb-0"><i class="fi-rs-marker mr-10 text-muted"></i>Alamat Pengiriman</h4>
                        <a href="{{ route('buyer.addresses.create', ['origin' => 'checkout']) }}" class="btn btn-sm btn-standar-outline">
                            <i class="fi-rs-plus mr-5"></i>Tambah Alamat
                        </a>
                    </div>
                    
                    @if($addresses->isEmpty())
                        <div class="alert alert-warning mb-0">
                            <i class="fi-rs-info mr-10"></i> 
                            Anda belum memiliki alamat pengiriman. 
                            <a href="{{ route('buyer.addresses.create', ['origin' => 'checkout']) }}" class="alert-link">Tambah alamat</a> terlebih dahulu.
                        </div>
                    @else
                        <div class="payment_method">
                            <div class="payment_accordion" id="addressList">
                                @foreach($addresses as $address)
                                    <div class="payment-option mb-15 address-card {{ $address->id === ($defaultAddress->id ?? '') ? 'active' : '' }}" 
                                         data-address-id="{{ $address->id }}"
                                         data-recipient="{{ $address->recipient_name }}"
                                         data-full-address="{{ $address->full_address }}"
                                         data-is-jabodetabek="{{ $address->isJabodetabek() ? 1 : 0 }}"
                                         onclick="selectAddress('{{ $address->id }}')">
                                        <div class="custom-radio">
                                            <input class="form-check-input" type="radio" name="address_id" 
                                                   id="address{{ $address->id }}" value="{{ $address->id }}" 
                                                   {{ $address->id === ($defaultAddress->id ?? '') ? 'checked' : '' }}>
                                            <label class="form-check-label" for="address{{ $address->id }}">
                                                <span class="font-weight-bold">{{ $address->label }}</span> 
                                                @if($address->is_default)
                                                    <span class="badge bg-success ml-10">Utama</span>
                                                @endif
                                            </label>
                                        </div>
                                        <div class="payment-content pl-20 mt-10" style="display: block;">
                                            <p class="font-weight-bold">{{ $address->recipient_name }} | {{ $address->phone }}</p>
                                            <p class="checkout-address-detail">{{ $address->address_detail }}</p>
                                            <p class="checkout-address-location text-small mb-10">
                                                {{ $address->village_name }}, Kec. {{ $address->district_name }}<br>
                                                {{ $address->regency_name }}, {{ $address->province_name }} 
                                                @if($address->postal_code) {{ $address->postal_code }} @endif
                                            </p>
                                            <a href="{{ route('buyer.addresses.edit', ['address' => $address->id, 'origin' => 'checkout']) }}" class="btn btn-sm btn-standar-outline py-1 px-3" style="font-size: 12px; z-index: 2; position: relative;"><i class="fi-rs-edit mr-5"></i>Edit Alamat</a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        @error('address_id')
                            <div class="text-danger small mt-10">{{ $message }}</div>
                        @enderror
                    @endif
                </div>

                <div class="divider-2 mb-30"></div>

                <!-- Expedition Selection -->
                <div class="mb-25">
                    <h4 class="mb-15"><i class="fi-rs-box-alt mr-10 text-muted"></i>Pilih Ekspedisi</h4>
                    
                    <!-- Expedition Options -->
                    <div class="row mb-20" id="expeditionList">
                        @foreach($expeditions as $expedition)
                            @php
                                $isDefaultExpedition = $defaultExpedition && $expedition->id === $defaultExpedition->id;
                            @endphp
                            <div class="col-md-4 col-6 mb-10">
                                <div class="card-radio-btn expedition-card {{ $isDefaultExpedition ? 'active' : '' }}" 
                                     data-expedition-id="{{ $expedition->id }}"
                                     data-expedition-code="{{ $expedition->code }}"
                                     onclick="selectExpedition('{{ $expedition->id }}')">
                                    <input type="radio" name="expedition_id" value="{{ $expedition->id }}" 
                                           id="exp{{ $expedition->id }}" class="d-none"
                                           {{ $isDefaultExpedition ? 'checked' : '' }}>
                                    <div class="card-body text-center p-2">
                                        @if($expedition->logo)
                                            <img src="{{ str_starts_with($expedition->logo, 'http') ? $expedition->logo : asset($expedition->logo) }}" alt="{{ $expedition->name }}" style="height: 45px; max-width: 100%; object-fit:contain;">
                                        @else
                                            <strong class="text-uppercase">{{ $expedition->code }}</strong>
                                        @endif
                                        <div class="small fw-bold mt-1 text-dark">{{ $expedition->name }}</div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <!-- Service Options -->
                    <div class="mt-3" id="serviceSelectionSection" style="{{ in_array($defaultExpedition?->code, ['self_pickup', 'kurir_toko']) ? 'display: none;' : '' }}">
                        <label class="font-weight-bold mb-10">Layanan Tersedia:</label>
                        <div id="serviceList" class="row">
                            @if(!empty($allShippingServices))
                                @foreach($allShippingServices as $index => $service)
                                    @php
                                        $isDefaultService = ($defaultService['code'] ?? null) === $service['code'];
                                    @endphp
                                    <div class="col-md-6 mb-10">
                                        <div class="card-radio-btn service-card {{ $isDefaultService ? 'active' : '' }}"
                                             data-service-code="{{ $service['code'] }}"
                                             onclick="selectService('{{ $service['code'] }}')">
                                            <input type="radio" name="expedition_service" value="{{ $service['code'] }}" 
                                                   id="service-{{ $loop->index }}" class="d-none"
                                                   {{ $isDefaultService ? 'checked' : '' }}>
                                            <div class="d-flex justify-content-between align-items-center p-3">
                                                <div>
                                                    <h6 class="mb-0 text-dark">{{ $service['name'] }}</h6>
                                                    <small class="text-muted">{{ $service['estimated_days'] }}</small>
                                                </div>
                                                <div class="fw-bold text-brand">
                                                    @if(isset($service['is_discounted']) && $service['is_discounted'])
                                                        <span class="text-muted text-decoration-line-through me-1" style="font-size: 0.85em;">{{ $service['original_cost_formatted'] }}</span>
                                                    @endif
                                                    {{ $service['cost_formatted'] }}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            @else
                                 <div class="col-12">
                                     <div class="alert alert-warning py-2 small">
                                         <i class="fi-rs-info"></i> Tidak ada layanan pengiriman tersedia untuk wilayah ini.
                                     </div>
                                 </div>
                            @endif
                        </div>
                        @error('expedition_service')
                            <div class="text-danger small mt-2">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="divider-2 mb-30"></div>

                <!-- Payment Method -->
                <div class="mb-25">
                    <h4 class="mb-15"><i class="fi-rs-wallet mr-10 text-muted"></i>Metode Pembayaran</h4>
                    <div class="payment_method">
                        <div class="payment_accordion">
                            @if($distributorAccounts->isNotEmpty())
                            <!-- Transfer ke rekening distributor (subdist & outlet milik distributor) -->
                            <div class="payment-option mb-10 payment-method-card {{ $distributorTransferOnly ? 'active' : '' }}" onclick="selectPayment('distributor_transfer')" id="card-distributor-transfer">
                                <div class="dtp-head">
                                    <input class="form-check-input dtp-radio" type="radio" name="payment_method" value="distributor_transfer" id="payDistributorTransfer" {{ $distributorTransferOnly ? 'checked' : '' }}>
                                    <div class="dtp-icon"><i class="fi-rs-bank"></i></div>
                                    <label class="dtp-title" for="payDistributorTransfer">
                                        <strong>Transfer ke Rekening Distributor</strong>
                                        <span>Dibayar ke <b>{{ $paymentDistributor->name }}</b></span>
                                    </label>
                                </div>
                                <div class="payment-content mt-15" style="display: block;">
                                    <ol class="dtp-steps">
                                        <li><span>1</span>Transfer sesuai total pesanan</li>
                                        <li><span>2</span>Unggah bukti transfer</li>
                                        <li><span>3</span>Distributor mengonfirmasi</li>
                                    </ol>
                                    <p class="font-sm text-muted mb-10">Pilih rekening tujuan transfer. Nomor rekening lengkap ditampilkan di halaman berikutnya setelah pesanan dibuat.</p>
                                    @include('partials.distributor-bank-account-select', ['accounts' => $distributorAccounts])
                                </div>
                            </div>
                            @endif

                            @if(! empty($distributorTopTerms))
                            @php
                                // Subdist milik distributor: TOP terpilih otomatis bila distributor belum punya rekening.
                                $topDefault = $distributorTransferOnly && $distributorAccounts->isEmpty();
                            @endphp
                            <!-- Bayar tempo (TOP) ke distributor: 7/14/30 hari -->
                            <div class="payment-option mb-10 payment-method-card {{ $topDefault ? 'active' : '' }}" onclick="selectPayment('distributor_top')" id="card-distributor-top">
                                <div class="dtp-head">
                                    <input class="form-check-input dtp-radio" type="radio" name="payment_method" value="distributor_top" id="payDistributorTop" {{ $topDefault ? 'checked' : '' }}>
                                    <div class="dtp-icon"><i class="fi-rs-calendar"></i></div>
                                    <label class="dtp-title" for="payDistributorTop">
                                        <strong>Bayar Tempo (TOP) ke Distributor</strong>
                                        <span>Bayar ke <b>{{ $paymentDistributor->name }}</b> paling lambat sesuai tempo</span>
                                    </label>
                                </div>
                                <div class="payment-content mt-15" style="display: block;">
                                    <div class="top-terms" role="radiogroup" aria-label="Lama tempo">
                                        @foreach($distributorTopTerms as $days)
                                            <label class="top-term">
                                                <input type="radio" name="top_days" value="{{ $days }}" {{ $loop->first ? 'checked' : '' }} data-due="{{ now()->addDays($days)->locale('id')->translatedFormat('d M Y') }}">
                                                <span><strong>{{ $days }}</strong> hari</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    <p class="top-due mb-0">Jatuh tempo: <strong id="topDueDate">{{ now()->addDays($distributorTopTerms[0])->locale('id')->translatedFormat('d M Y') }}</strong>. Pesanan langsung diproses; bayar ke rekening distributor sebelum jatuh tempo.</p>
                                </div>
                            </div>
                            @endif

                            <style>
                                    #card-distributor-top .dtp-head, #card-distributor-transfer .dtp-head { display: flex; align-items: center; gap: 12px; }
                                    #card-distributor-top .dtp-radio, #card-distributor-transfer .dtp-radio { margin: 0; flex: 0 0 auto; }
                                    #card-distributor-top .dtp-icon, #card-distributor-transfer .dtp-icon { flex: 0 0 44px; height: 44px; border-radius: 50%; background: #6A1B1B; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 20px; }
                                    #card-distributor-top .dtp-icon i, #card-distributor-transfer .dtp-icon i { line-height: 1; margin-top: 3px; }
                                    #card-distributor-top .dtp-title, #card-distributor-transfer .dtp-title { margin: 0; cursor: pointer; line-height: 1.3; }
                                    #card-distributor-top .dtp-title strong, #card-distributor-transfer .dtp-title strong { display: block; font-family: 'Fira Sans', sans-serif; font-size: 17px; color: #253D4E; }
                                    #card-distributor-top .dtp-title span, #card-distributor-transfer .dtp-title span { font-size: 13px; color: #6B7280; }
                                    #card-distributor-top .dtp-title b, #card-distributor-transfer .dtp-title b { color: #6A1B1B; }
                                    #card-distributor-transfer .dtp-steps { list-style: none; padding: 0; margin: 0 0 14px; display: flex; flex-wrap: wrap; gap: 8px; }
                                    #card-distributor-transfer .dtp-steps li { display: inline-flex; align-items: center; gap: 8px; padding: 6px 12px 6px 6px; background: #fff; border: 1px dashed #D9C3B0; border-radius: 999px; font-size: 12.5px; font-weight: 600; color: #4B5563; }
                                    .top-terms { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; }
                                    .top-term { flex: 1 1 90px; margin: 0; cursor: pointer; }
                                    .top-term input { position: absolute; opacity: 0; pointer-events: none; }
                                    .top-term span { display: block; text-align: center; padding: 12px 10px; border-radius: 12px; border: 1.5px solid #EADFD4; background: #fff; color: #4B5563; font-size: 13px; transition: all .2s; }
                                    .top-term span strong { display: block; font-family: 'Fira Sans', sans-serif; font-size: 22px; color: #253D4E; line-height: 1.1; }
                                    .top-term input:checked + span { border-color: #6A1B1B; background: #6A1B1B; color: #fff; box-shadow: 0 6px 16px rgba(106,27,27,.2); }
                                    .top-term input:checked + span strong { color: #fff; }
                                    .top-due { font-size: 13px; color: #6B7280; }
                                    .top-due strong { color: #6A1B1B; }
                                    #card-distributor-transfer .dtp-steps li span { width: 22px; height: 22px; border-radius: 50%; background: #FAF6F1; color: #6A1B1B; font-weight: 800; font-size: 12px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid #EADFD4; }
                            </style>
                            @unless($distributorTransferOnly)
                            <!-- Online Payment -->
                            @if(config('services.active_payment_gateway') === 'faspay')
                                @if($faspayActive['faspay_qris'] ?? true)
                                <div class="payment-option mb-10 payment-method-card active" onclick="selectPayment('faspay_qris')" id="card-faspay-qris" style="position: relative;">
                                    <div class="custom-radio">
                                        <input class="form-check-input" type="radio" name="payment_method" value="faspay_qris" id="payQRIS" checked>
                                        <label class="form-check-label" for="payQRIS">
                                            <strong>QRIS</strong>
                                        </label>
                                    </div>
                                    <img src="{{ asset('images/banks/qris.png') }}" alt="QRIS" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;">
                                    <div class="payment-content pl-20 mt-10" style="display: block;">
                                        <p class="font-sm text-muted">Bayar menggunakan e-Wallet (OVO, Dana, ShopeePay, LinkAja) atau m-Banking yang mendukung QRIS.</p>
                                    </div>
                                </div>
                                @endif
                                <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_direct_debit')" id="card-faspay-direct-debit">
                                    <div class="custom-radio">
                                        <input class="form-check-input" type="radio" name="payment_method" value="faspay_direct_debit" id="payDirectDebit">
                                        <label class="form-check-label" for="payDirectDebit">
                                            <strong class="mr-5">Direct Debit</strong>
                                        </label>
                                    </div>
                                    <div class="payment-content pl-20 mt-10" style="display: none;">
                                        <p class="font-sm text-muted">Bayar langsung menggunakan akun Bank Anda melalui sistem Host-to-Host (BCA, Mandiri, dll).</p>
                                    </div>
                                </div>
                                <div class="payment-option mb-10 payment-method-card" id="card-faspay-va-group">
                                    <div class="custom-radio" onclick="selectPayment('faspay_va_group')" style="cursor: pointer;">
                                        <input class="form-check-input" type="radio" name="payment_group" value="virtual_account" id="payVAGroup">
                                        <label class="form-check-label" for="payVAGroup" style="cursor: pointer;">
                                            <strong class="mr-5">Virtual Account (VA)</strong>
                                        </label>
                                    </div>
                                    <div class="payment-content pl-20 mt-10" id="va-options-container" style="display: none;">
                                        <p class="font-sm text-muted mb-10">Pilih bank untuk transfer Virtual Account:</p>
                                        <div class="row">
                                            @if(config('services.faspay.env') === 'production' || env('FASPAY_ENV') === 'production')
                                                @if($faspayActive['faspay_mandiri_va'] ?? true)
<div class="col-md-6">
                                                    <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_mandiri_va')" id="card-faspay-mandiri" style="position: relative;">
                                                        <div class="custom-radio">
                                                            <input class="form-check-input" type="radio" name="payment_method" value="faspay_mandiri_va" id="payMandiriVA">
                                                            <label class="form-check-label" for="payMandiriVA">
                                                                <strong>Mandiri VA</strong>
                                                            </label>
                                                        </div>
                                                        <img src="{{ asset('images/banks/mandiri.png') }}" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;" alt="Mandiri">
                                                    </div>
                                                </div>
@endif
                                                @if($faspayActive['faspay_sinarmas_va'] ?? true)
                                                <div class="col-md-6">
                                                    <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_sinarmas_va')" id="card-faspay-sinarmas" style="position: relative;">
                                                        <div class="custom-radio">
                                                            <input class="form-check-input" type="radio" name="payment_method" value="faspay_sinarmas_va" id="paySinarmasVA">
                                                            <label class="form-check-label" for="paySinarmasVA"><strong>Sinarmas VA</strong></label>
                                                        </div>
                                                        <img src="{{ asset('images/banks/sinarmas.png') }}" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;" alt="Sinarmas">
                                                    </div>
                                                </div>
@endif
                                                @if($faspayActive['faspay_permata_va'] ?? true)
<div class="col-md-6">
                                                    <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_permata_va')" id="card-faspay-permata" style="position: relative;">
                                                        <div class="custom-radio">
                                                            <input class="form-check-input" type="radio" name="payment_method" value="faspay_permata_va" id="payPermataVA">
                                                            <label class="form-check-label" for="payPermataVA"><strong>Permata VA</strong></label>
                                                        </div>
                                                        <img src="{{ asset('images/banks/permata.png') }}" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;" alt="Permata">
                                                    </div>
                                                </div>
@endif
                                                @if($faspayActive['faspay_maybank_va'] ?? true)
                                                <div class="col-md-6">
                                                    <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_maybank_va')" id="card-faspay-maybank" style="position: relative;">
                                                        <div class="custom-radio">
                                                            <input class="form-check-input" type="radio" name="payment_method" value="faspay_maybank_va" id="payMaybankVA">
                                                            <label class="form-check-label" for="payMaybankVA"><strong>Maybank VA</strong></label>
                                                        </div>
                                                        <img src="{{ asset('images/banks/maybank.png') }}" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;" alt="Maybank">
                                                    </div>
                                                </div>
@endif
                                                @if($faspayActive['faspay_danamon_va'] ?? true)
                                                <div class="col-md-6">
                                                    <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_danamon_va')" id="card-faspay-danamon" style="position: relative;">
                                                        <div class="custom-radio">
                                                            <input class="form-check-input" type="radio" name="payment_method" value="faspay_danamon_va" id="payDanamonVA">
                                                            <label class="form-check-label" for="payDanamonVA"><strong>Danamon VA</strong></label>
                                                        </div>
                                                        <img src="{{ asset('images/banks/danamon.svg') }}" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;" alt="Danamon">
                                                    </div>
                                                </div>
@endif
                                                @if($faspayActive['faspay_bsi_va'] ?? true)
                                                <div class="col-md-6">
                                                    <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_bsi_va')" id="card-faspay-bsi" style="position: relative;">
                                                        <div class="custom-radio">
                                                            <input class="form-check-input" type="radio" name="payment_method" value="faspay_bsi_va" id="payBsiVA">
                                                            <label class="form-check-label" for="payBsiVA"><strong>BSI VA</strong></label>
                                                        </div>
                                                        <img src="{{ asset('images/banks/bsi.png') }}" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;" alt="BSI">
                                                    </div>
                                                </div>
@endif
                                                @if($faspayActive['faspay_cimb_va'] ?? true)
<div class="col-md-6">
                                                    <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_cimb_va')" id="card-faspay-cimb" style="position: relative;">
                                                        <div class="custom-radio">
                                                            <input class="form-check-input" type="radio" name="payment_method" value="faspay_cimb_va" id="payCIMBVA">
                                                            <label class="form-check-label" for="payCIMBVA"><strong>CIMB VA</strong></label>
                                                        </div>
                                                        <img src="{{ asset('images/banks/cimb.png') }}" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;" alt="CIMB">
                                                    </div>
                                                </div>
@endif

                                                @if($faspayActive['faspay_bni_va'] ?? true)
<div class="col-md-6">
                                                    <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_bni_va')" id="card-faspay-bni" style="position: relative;">
                                                        <div class="custom-radio">
                                                            <input class="form-check-input" type="radio" name="payment_method" value="faspay_bni_va" id="payBNIVA">
                                                            <label class="form-check-label" for="payBNIVA">
                                                                <strong>BNI VA</strong>
                                                            </label>
                                                        </div>
                                                        <img src="{{ asset('images/banks/bni.png') }}" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;" alt="BNI">
                                                    </div>
                                                </div>
@endif
                                                @if($faspayActive['faspay_bca_va'] ?? true)
                                                <div class="col-md-6">
                                                    <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_bca_va')" id="card-faspay-bca" style="position: relative;">
                                                        <div class="custom-radio">
                                                            <input class="form-check-input" type="radio" name="payment_method" value="faspay_bca_va" id="payBCAVA">
                                                            <label class="form-check-label" for="payBCAVA">
                                                                <strong>BCA VA</strong>
                                                            </label>
                                                        </div>
                                                        <img src="{{ asset('images/banks/bca.png') }}" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;" alt="BCA">
                                                    </div>
                                                </div>
                                                @endif
                                            @else
                                                @if($faspayActive['faspay_permata_va'] ?? true)
                                                <div class="col-md-6">
                                                    <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_permata_va')" id="card-faspay-permata" style="position: relative;">
                                                        <div class="custom-radio">
                                                            <input class="form-check-input" type="radio" name="payment_method" value="faspay_permata_va" id="payPermataVA">
                                                            <label class="form-check-label" for="payPermataVA"><strong>Permata VA</strong></label>
                                                        </div>
                                                        <img src="{{ asset('images/banks/permata.png') }}" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;" alt="Permata">
                                                    </div>
                                                </div>
                                                @endif
                                                @if($faspayActive['faspay_mandiri_va'] ?? true)
                                                <div class="col-md-6">
                                                    <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_mandiri_va')" id="card-faspay-mandiri" style="position: relative;">
                                                        <div class="custom-radio">
                                                            <input class="form-check-input" type="radio" name="payment_method" value="faspay_mandiri_va" id="payMandiriVA">
                                                            <label class="form-check-label" for="payMandiriVA">
                                                                <strong>Mandiri VA</strong>
                                                            </label>
                                                        </div>
                                                        <img src="{{ asset('images/banks/mandiri.png') }}" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;" alt="Mandiri">
                                                    </div>
                                                </div>
                                                @endif

                                                @if($faspayActive['faspay_cimb_va'] ?? true)
                                                <div class="col-md-6">
                                                    <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_cimb_va')" id="card-faspay-cimb" style="position: relative;">
                                                        <div class="custom-radio">
                                                            <input class="form-check-input" type="radio" name="payment_method" value="faspay_cimb_va" id="payCIMBVA">
                                                            <label class="form-check-label" for="payCIMBVA"><strong>CIMB VA</strong></label>
                                                        </div>
                                                        <img src="{{ asset('images/banks/cimb.png') }}" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;" alt="CIMB">
                                                    </div>
                                                </div>
                                                @endif
                                                @if($faspayActive['faspay_bni_va'] ?? true)
                                                <div class="col-md-6">
                                                    <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_bni_va')" id="card-faspay-bni" style="position: relative;">
                                                        <div class="custom-radio">
                                                            <input class="form-check-input" type="radio" name="payment_method" value="faspay_bni_va" id="payBNIVA">
                                                            <label class="form-check-label" for="payBNIVA">
                                                                <strong>BNI VA</strong>
                                                            </label>
                                                        </div>
                                                        <img src="{{ asset('images/banks/bni.png') }}" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;" alt="BNI">
                                                    </div>
                                                </div>
                                                @endif
                                                @if($faspayActive['faspay_bca_va'] ?? true)
                                                <div class="col-md-6">
                                                    <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('faspay_bca_va')" id="card-faspay-bca" style="position: relative;">
                                                        <div class="custom-radio">
                                                            <input class="form-check-input" type="radio" name="payment_method" value="faspay_bca_va" id="payBCAVA">
                                                            <label class="form-check-label" for="payBCAVA">
                                                                <strong>BCA VA</strong>
                                                            </label>
                                                        </div>
                                                        <img src="{{ asset('images/banks/bca.png') }}" style="height: 15px; position: absolute; right: 20px; top: 50%; transform: translateY(-50%); pointer-events: none;" alt="BCA">
                                                    </div>
                                                </div>
                                                @endif
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @else
                                <div class="payment-option mb-10 payment-method-card active" onclick="selectPayment('{{ config('services.active_payment_gateway') }}')" id="card-faspay">
                                    <div class="form-check d-flex align-items-center">
                                        <input class="form-check-input" type="radio" name="payment_method" value="{{ config('services.active_payment_gateway') }}" id="payFaspay" checked>
                                        <label class="form-check-label" for="payFaspay">
                                            <strong class="mr-5">Pembayaran Online (Otomatis)</strong>
                                            <img src="{{ asset('themes/nest-frontend/assets/imgs/theme/payment-method.png') }}" alt="" style="height: 20px;">
                                        </label>
                                    </div>
                                    <div class="payment-content pl-20 mt-10" style="display: block;">
                                        <p class="font-sm text-muted">QRIS, E-Wallet (Ovo, Dana, ShopeePay), Transfer Bank Virtual Account, Kartu Kredit. Konfirmasi Otomatis.</p>
                                    </div>
                                </div>
                            @endif
                            


                            @endunless

                            @if(Auth::user()->isDistributor() && (int) (Auth::user()->term_of_payment ?? 0) > 0)
                            <div class="payment-option mb-10 payment-method-card" onclick="selectPayment('term_of_payment')" id="card-tot">
                                <div class="custom-radio">
                                    <input class="form-check-input" type="radio" name="payment_method" value="term_of_payment" id="payTot">
                                    <label class="form-check-label" for="payTot">
                                        <strong>TOP (Term of Payment)</strong>
                                    </label>
                                </div>
                                <div class="payment-content pl-20 mt-10" style="display: block;">
                                    <p class="font-sm text-muted mb-0">Pembayaran dengan tempo <strong>{{ (int) Auth::user()->term_of_payment }}</strong> hari sesuai kesepakatan distributor. Tidak melalui pembayaran online otomatis.</p>
                                </div>
                            </div>
                            @endif


                        </div>
                    </div>
                </div>

            </div>

            <!-- Right Column - Order Summary -->
            <div class="col-lg-5">
                <div class="cart-totals checkout-order-summary rg-checkout-summary mb-50">
                    <div class="d-flex align-items-end justify-content-between mb-30 rg-checkout-summary-header">
                        <h4 class="mb-0">Ringkasan Pesanan</h4>
                    </div>

                    @if($affiliate)
                        <div class="alert alert-info py-3 px-3 mb-30 d-flex align-items-center" style="border-radius: 10px; background-color: #f4f9ff; border: 1px solid #d1e7ff;">
                            <i class="fi-rs-info mr-10 text-primary"></i>
                            <div class="small text-dark">
                                Pesanan ini menggunakan kode referal: <strong class="text-brand">{{ $affiliate->referral_code }}</strong><br>
                                <span class="text-muted">Direkomendasikan oleh: {{ $affiliate->name }}</span>
                            </div>
                        </div>
                    @endif

                    <div class="divider-2 mb-30"></div>
                    
                    <div class="order-items-scroll mb-30 rg-checkout-items-scroll" style="max-height: 300px; overflow-y: auto; padding-right: 5px;">
                        <div class="table-responsive order_table checkout rg-checkout-items-wrap">
                            <table class="table no-border rg-checkout-items-table">
                                <tbody>
                                    @foreach($carts as $cart)
                                        @php
                                            $checkoutUser = Auth::user();
                                            $taxExtract = \App\Models\Setting::taxPercent();
                                            $baseUnitPrice = (float) $cart->product->price;
                                            $baseRetailUnit = \App\Support\TaxAwarePrice::excludingTax((float) $cart->product->price, $taxExtract);
                                            $discountPercentage = $checkoutUser->productDiscountPercentageFor($cart->product);
                                            
                                            $multiplier = $cart->showsLargeUnitInCart() ? $cart->product->unitsPerLargeEffective() : 1;
                                            $unitPrice = $baseUnitPrice * $multiplier;
                                            $retailUnit = $baseRetailUnit * $multiplier;
                                            $displayQty = $cart->showsLargeUnitInCart() ? $cart->cartQuantityInputValue() : $cart->quantity;
                                            $displayUnit = $cart->showsLargeUnitInCart() ? $cart->cartQuantityUnitLabel() : $cart->product->unit;
                                            
                                            $showRetailStrike = $checkoutUser->isDistributor() && $discountPercentage > 0 && $baseUnitPrice + 0.5 < $baseRetailUnit;
                                        @endphp
                                        <tr class="rg-checkout-item">
                                            <td class="image product-thumbnail rg-checkout-item-thumb">
                                                <img src="{{ $cart->product->image_url ? $cart->product->image_url : asset('themes/nest-frontend/assets/imgs/shop/product-1-1.jpg') }}" alt="{{ $cart->product->name }}">
                                            </td>
                                            <td class="rg-checkout-item-info">
                                                <a href="{{ route('products.show', $cart->product) }}" class="rg-checkout-item-name text-heading">{{ $cart->product->display_name }}</a>
                                                @if($cart->product->commercial_name && strcasecmp(trim($cart->product->commercial_name), trim($cart->product->name)) !== 0)
                                                    <p class="rg-checkout-item-variant">{{ $cart->product->name }}</p>
                                                @endif
                                                <div class="rg-checkout-item-meta">
                                                    <span class="rg-checkout-item-qty">
                                                        {{ $displayQty }} {{ $displayUnit }}
                                                        @if($cart->showsLargeUnitInCart())
                                                            <span class="text-muted font-xs">({{ number_format($cart->quantity) }} {{ $cart->product->unit }})</span>
                                                        @endif
                                                        ×
                                                    </span>
                                                    <span class="rg-checkout-item-unit">
                                                        @if($showRetailStrike)
                                                            <span class="text-muted text-decoration-line-through me-1" style="font-size: 0.85em;">Rp {{ number_format($retailUnit, 0, ',', '.') }}</span>
                                                            <span class="rg-checkout-item-unit-price">Rp {{ number_format($unitPrice, 0, ',', '.') }}</span>
                                                            <span class="badge bg-danger" style="font-size: 0.7em;">-{{ $discountPercentage }}%</span>
                                                        @else
                                                            <span class="rg-checkout-item-unit-price">Rp {{ number_format($unitPrice, 0, ',', '.') }}</span>
                                                        @endif
                                                    </span>
                                                </div>
                                                @php
                                                    $warning = collect($stockWarnings ?? [])->firstWhere('cart_id', $cart->id);
                                                    $showStockWarning = is_array($warning)
                                                        && isset($warning['available_qty'])
                                                        && $warning['available_qty'] !== ''
                                                        && (int) ($warning['requested_qty'] ?? 0) > (int) $warning['available_qty'];
                                                    $stockUnit = $warning['unit'] ?? '';
                                                @endphp
                                                <div class="stock-warning-message text-danger small mt-1 fw-bold align-items-center {{ $showStockWarning ? 'd-flex' : 'd-none' }}" id="stock-warning-{{ $cart->id }}">
                                                    <span>Stok tidak cukup! (Tersedia: <span class="available-qty">{{ $showStockWarning ? trim($warning['available_qty'].' '.$stockUnit) : '' }}</span>)</span>
                                                    <button type="submit" form="delete-form-{{ $cart->id }}" onclick="return confirm('Hapus item ini dari pesanan?');" class="text-danger border-0 align-baseline ms-2" style="background-color: #fff5f5; color: #c0392b !important; padding: 4px 6px; border-radius: 4px; font-size: 12px; cursor: pointer; outline: none; line-height: 1; display: inline-flex; align-items: center; justify-content: center;" title="Hapus Item"><i class="fi-rs-trash"></i></button>
                                                </div>
                                            </td>
                                            <td class="rg-checkout-item-price text-end">
                                                <span class="rg-checkout-item-price-label d-block text-muted" style="font-size: 0.85em;">Subtotal</span>
                                                @if($showRetailStrike)
                                                    <div class="d-flex flex-column align-items-end">
                                                        <span class="rg-checkout-item-unit-retail text-muted text-decoration-line-through" style="font-size: 0.85em;">
                                                            Rp {{ number_format($baseRetailUnit * $cart->quantity, 0, ',', '.') }}
                                                        </span>
                                                        <strong class="rg-checkout-item-price-value text-brand">
                                                            Rp {{ number_format($baseUnitPrice * $cart->quantity, 0, ',', '.') }}
                                                        </strong>
                                                        <span class="badge bg-danger mt-1">-{{ $discountPercentage }}%</span>
                                                    </div>
                                                @else
                                                    <strong class="rg-checkout-item-price-value text-brand">Rp {{ number_format($baseUnitPrice * $cart->quantity, 0, ',', '.') }}</strong>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                    @foreach(app(\App\Services\BonusService::class)->giftLines($carts, Auth::user()) as $bonusLine)
                                        <tr>
                                            <td class="image product-thumbnail" style="width: 60px;"><span class="badge bg-success">BONUS</span></td>
                                            <td>
                                                <h6 class="w-160 mb-5">{{ $bonusLine->product->display_name }}</h6>
                                                <span class="font-xs text-muted">{{ $bonusLine->getAttribute('bonus_rule_name') }}</span>
                                            </td>
                                            <td><h6 class="text-muted pl-20 pr-20">x {{ $bonusLine->quantity }}</h6></td>
                                            <td><h4 class="text-success">Gratis</h4></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <div class="divider-2 mb-30"></div>
                    
                    <div class="table-responsive order_table checkout rg-checkout-totals-wrap">
                        <table class="table table-borderless no-border rg-checkout-totals-table" style="border: none !important;">
                            <style>
                                .rg-checkout-totals-table, .rg-checkout-totals-table th, .rg-checkout-totals-table td, .rg-checkout-totals-table tr {
                                    border: none !important;
                                    border-color: transparent !important;
                                }
                            </style>
                            <tbody>
                                @if(!empty($showDistributorPricing) && ($distributorPriceDiscount ?? 0) > 0)
                                <tr class="rg-checkout-total-row" id="distributorRetailRow">
                                    <th class="cart_total_label align-middle pb-3">
                                        <h6 class="text-muted mb-0">Harga normal</h6>
                                    </th>
                                    <td class="cart_total_amount text-end align-middle pb-3">
                                        <h5 class="text-muted mb-0 text-decoration-line-through" id="catalogSubtotalDisplay">Rp {{ number_format($catalogSubtotal ?? $retailSubtotal, 0, ',', '.') }}</h5>
                                    </td>
                                </tr>
                                <tr class="rg-checkout-total-row" id="distributorDiscountRow">
                                    <th class="cart_total_label align-middle pb-3">
                                        <h6 class="text-muted mb-0">Diskon <span id="distributorLevelLabel">{{ $priceLevelName ? '(' . $priceLevelName . ')' : '' }}</span></h6>
                                    </th>
                                    <td class="cart_total_amount text-end align-middle pb-3">
                                        <h5 class="text-danger mb-0" id="distributorDiscountDisplay">-Rp {{ number_format($distributorPriceDiscount, 0, ',', '.') }}</h5>
                                    </td>
                                </tr>
                                @endif
                                <tr class="rg-checkout-total-row">
                                    <th class="cart_total_label align-middle pb-3">
                                        <h6 class="text-muted mb-0">Subtotal</h6>
                                    </th>
                                    <td class="cart_total_amount text-end align-middle pb-3">
                                        <h5 class="text-brand mb-0" id="subtotalDisplay">Rp {{ number_format($subtotal, 0, ',', '.') }}</h5>
                                    </td>
                                </tr>
                                @if(!empty($tieredDiscountDetails))
                                    @foreach($tieredDiscountDetails as $discount)
                                    <tr class="rg-checkout-total-row tiered-discount-row">
                                        <th class="cart_total_label align-middle py-3">
                                            <h6 class="text-muted mb-0">Diskon {{ $discount['group_name'] }} ({{ $discount['percentage'] }}%)</h6>
                                        </th>
                                        <td class="cart_total_amount text-end align-middle py-3">
                                            <h5 class="text-danger mb-0">-Rp {{ number_format($discount['discount_amount'], 0, ',', '.') }}</h5>
                                        </td>
                                    </tr>
                                    @endforeach
                                @endif
                                @foreach($subdistHints ?? [] as $hint)
                                    <tr class="rg-checkout-total-row subdist-hint-row">
                                        <td colspan="2" class="py-2">
                                            <small class="text-muted">
                                                <i class="fi-rs-info"></i>
                                                Diskon subdist {{ $hint['group_name'] }} {{ rtrim(rtrim(number_format($hint['percentage'], 1, ',', '.'), '0'), ',') }}% berlaku di atas 50 karton.
                                                Saat ini {{ $hint['cartons'] }} karton, tambah {{ $hint['cartons_needed'] }} karton lagi.
                                            </small>
                                        </td>
                                    </tr>
                                @endforeach
                                <tr class="rg-checkout-total-row" id="ppnRow" @if(empty($showPpn) || ($ppn ?? 0) <= 0) style="display: none;" @endif>
                                    <th class="cart_total_label align-middle pb-3">
                                        <h6 class="text-muted mb-0" id="ppnLabelDisplay">{{ $ppnLabel ?? 'PPN' }}</h6>
                                    </th>
                                    <td class="cart_total_amount text-end align-middle pb-3">
                                        <h5 class="text-brand mb-0" id="ppnDisplay">Rp {{ number_format($ppn ?? 0, 0, ',', '.') }}</h5>
                                    </td>
                                </tr>
                                <tr class="rg-checkout-total-row rg-checkout-shipping-row">
                                    <th class="cart_total_label align-middle py-3">
                                        <h6 class="text-muted mb-2">Ongkos Kirim</h6>
                                        @php
                                            $expName = $defaultExpedition?->name ?? '-';
                                            $srvName = $defaultService['name'] ?? 'Reguler';
                                            $expeditionText = (strpos($srvName, $expName) === 0) ? $srvName : $expName . ' - ' . $srvName;
                                        @endphp
                                        <small class="text-muted d-block rg-checkout-expedition-info" id="expeditionInfo">{{ $expeditionText }}</small>
                                    </th>
                                    <td class="cart_total_amount text-end align-middle py-3">
                                        <h5 class="text-brand mb-2" id="shippingCostDisplay">
                                            @if($shippingCost > 0)
                                                @if(isset($isShippingDiscounted) && $isShippingDiscounted)
                                                    <span class="text-muted text-decoration-line-through me-1" style="font-size: 0.7em;">Rp {{ number_format($originalShippingCost, 0, ',', '.') }}</span>
                                                @endif
                                                Rp {{ number_format($shippingCost, 0, ',', '.') }}
                                            @else
                                                -
                                            @endif
                                        </h5>
                                        <small class="text-muted d-block mt-1" id="totalWeightDisplay">Berat Total: {{ number_format($totalWeight / 1000, 1) }} kg</small>
                                        <small class="text-muted d-block mt-1" id="estimatedDelivery">
                                             @if($defaultService)
                                                Estimasi: {{ $defaultService['estimated_days'] }}
                                            @endif
                                        </small>
                                    </td>
                                </tr>
                                <tr id="paymentFeeRow" class="rg-checkout-total-row" style="display: none;">
                                    <th class="cart_total_label align-middle py-3">
                                        <h6 class="text-muted mb-0">Biaya Layanan</h6>
                                    </th>
                                    <td class="cart_total_amount text-end align-middle py-3">
                                        <h5 class="text-brand mb-0" id="paymentFeeDisplay">Rp 0</h5>
                                    </td>
                                </tr>
                                <tr class="rg-checkout-total-row rg-checkout-total-final">
                                    <th class="cart_total_label align-middle pt-4 pb-2">
                                        <h4 class="text-brand mb-0">Total</h4>
                                    </th>
                                    <td class="cart_total_amount text-end align-middle pt-4 pb-2">
                                        <h4 class="text-brand mb-0" id="totalDisplay">Rp {{ number_format($total, 0, ',', '.') }}</h4>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="rg-checkout-meta-wrap">
                        <div class="payment_method mb-15 rg-checkout-meta-card">
                             <div class="payment_accordion">
                                 <div class="payment-content" style="display: block;">
                                     <p class="font-sm mb-0"><i class="fi-rs-building mr-5"></i> Dikirim dari: <strong id="sourceWarehouseName">{{ $sourceWarehouse->name ?? 'Gudang Pusat' }}</strong></p>
                                     <p class="font-xs text-muted mb-0" id="sourceWarehouseLocation">{{ $sourceWarehouse->full_location ?? '' }}</p>
                                     @include('partials.subdist-warehouse-picker')
                                     @if(Auth::user()->isSubdist() && !empty($sourceWarehouse))
                                         <div class="mt-10 p-10" style="background: #FAF6F1; border: 1px solid #E3D6C8; border-radius: 10px;">
                                             <p class="font-xs mb-5" style="color: #6A1B1B; font-weight: 700;"><i class="fi-rs-marker mr-5"></i>Lokasi gudang distributor (titik ambil)</p>
                                             @if(filled($sourceWarehouse->address))
                                                 <p class="font-xs mb-5">{{ $sourceWarehouse->address }}</p>
                                             @endif
                                             @if(filled($sourceWarehouse->phone))
                                                 <p class="font-xs mb-5"><i class="fi-rs-phone-call mr-5"></i>{{ $sourceWarehouse->phone }}</p>
                                             @endif
                                         </div>
                                     @endif
                                 </div>
                             </div>
                        </div>
                        
                        <div class="payment_method mb-0 rg-checkout-meta-card">
                            <div class="payment_accordion">
                                <div class="payment-content" style="display: block;">
                                    <p class="font-sm mb-0"><i class="fi-rs-marker mr-5"></i> Dikirim ke:</p>
                                    @if($defaultAddress)
                                        <p class="font-sm font-weight-bold mb-0 text-dark" id="shippingRecipient">{{ $defaultAddress->recipient_name }}</p>
                                        <p class="font-xs text-muted mb-0" id="shippingAddress">{{ Str::limit($defaultAddress->full_address, 60) }}</p>
                                    @else
                                        <p class="font-sm text-danger mb-0" id="shippingRecipient">Pilih alamat pengiriman</p>
                                        <p class="font-xs text-muted mb-0" id="shippingAddress"></p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <input type="hidden" name="sales_code" value="{{ request('sales_code') }}">


                    
                    <!-- Notes -->
                    <div class="mb-20">
                        <h6 class="mb-10"><i class="fi-rs-comment mr-5 text-muted"></i>Catatan Tambahan</h6>
                        <div class="form-group mb-0">
                            <textarea name="notes" rows="2" class="form-control" placeholder="Catatan pesanan (Opsional)">{{ old('notes') }}</textarea>
                        </div>
                    </div>
                    
                    <div class="divider-2 mb-20"></div>
                    
                    <style>
                        #agreeTerms.form-check-input {
                            width: 22px;
                            height: 22px;
                            min-height: 0;
                            padding: 0;
                            margin-top: 0;
                            border: 2px solid #6A1B1B;
                            border-radius: 5px;
                            background-color: #fff;
                            box-shadow: 0 0 0 3px rgba(106, 27, 27, 0.15);
                            cursor: pointer;
                        }
                        #agreeTerms.form-check-input:checked {
                            background-color: #6A1B1B;
                        }
                        #agreeTerms + .form-check-label {
                            padding-left: 8px;
                            cursor: pointer;
                        }
                    </style>
                    <div class="form-check mt-30 mb-15">
                        <input class="form-check-input" type="checkbox" id="agreeTerms">
                        <label class="form-check-label text-muted font-xs" style="line-height: 1.5;" for="agreeTerms">
                            Saya telah memeriksa seluruh detail pesanan dan memahami bahwa pesanan yang telah dibayar tidak dapat dibatalkan, diubah, atau direfund karena perubahan keputusan maupun kesalahan pemesanan dari pihak saya. Pengecualian berlaku apabila terdapat kesalahan penjual, produk tidak tersedia, produk tidak sesuai pesanan, atau produk rusak/cacat berdasarkan kebijakan pengembalian yang berlaku.
                        </label>
                    </div>
                    
                    <button type="submit" class="btn btn-fill-out w-100 rg-checkout-submit-btn" id="submitBtn" disabled>
                        Proses Pesanan <i class="fi-rs-sign-out ml-15"></i>
                    </button>
                    
                    <p class="text-muted text-center font-xs mt-10">
                        <i class="fi-rs-shield-check mr-5"></i> Data Anda aman dan terenkripsi.
                    </p>
                </div>
            </div>
        </div>
    </form>
</div>

@foreach($carts as $cart)
    <form action="{{ route('cart.destroy', $cart) }}" method="POST" id="delete-form-{{ $cart->id }}" class="d-none">
        @csrf
        @method('DELETE')
    </form>
@endforeach

<style>
    /* Custom styles for checkout components */
    .card-radio-btn {
        border: 1.5px solid #ECECEC;
        border-radius: 12px;
        cursor: pointer;
        transition: all 0.3s ease;
        background: #fff;
    }
    .card-radio-btn:hover {
        border-color: #6A1B1B;
    }
    .card-radio-btn.active {
        border-color: #6A1B1B;
        background-color: rgba(106, 27, 27, 0.05);
        position: relative;
    }
    .card-radio-btn.active::after {
        content: '\f143';
        font-family: 'uicons-regular-straight';
        position: absolute;
        top: 8px;
        right: 8px;
        color: #6A1B1B;
        font-size: 14px;
    }
    
    .address-card, .payment-method-card {
        border: 1.5px solid #ECECEC;
        padding: 20px;
        border-radius: 15px;
        transition: all 0.3s;
        cursor: pointer;
        background: #fff;
    }
    .address-card:hover, .payment-method-card:hover {
        border-color: #6A1B1B;
        box-shadow: 0 5px 15px rgba(106, 27, 27, 0.1);
    }
    .address-card.active, .payment-method-card.active {
        border-color: #6A1B1B;
        background-color: rgba(106, 27, 27, 0.05);
    }

    /* Improve muted text contrast on checkout page only */
    .checkout-page .text-muted,
    .checkout-page small.text-muted,
    .checkout-page .font-xs.text-muted,
    .checkout-page .font-sm.text-muted,
    .checkout-page .font-small.text-muted {
        color: #5f6b7a !important;
        font-weight: 500;
    }

    .checkout-page .text-body {
        color: #253D4E;
    }

    /* Address text contrast on cream background */
    .checkout-address-detail {
        color: #253D4E;
        font-weight: 500;
        margin-bottom: 6px;
    }

    .checkout-address-location {
        color: #5f6b7a;
        font-weight: 500;
        margin-bottom: 0;
    }

    /* Summary panel shipping address */
    #shippingAddress {
        color: #5f6b7a !important;
        font-weight: 500;
    }
    
    .service-card {
        padding: 10px;
    }

    /* Input Overrides */
    textarea {
        background: #f8f9fa !important;
        border: 1px solid #ececec !important;
        border-radius: 12px !important;
        padding: 15px !important;
        height: 60px !important;
        min-height: 60px !important;
    }
    textarea:focus {
        border-color: #6A1B1B !important;
        background: #fff !important;
    }

    button#submitBtn {
        background-color: #6A1B1B !important;
        border: none !important;
        border-radius: 12px !important;
        padding: 18px !important;
        font-family: 'Fira Sans', sans-serif !important;
        font-weight: 700 !important;
        text-transform: uppercase !important;
    }

    button#submitBtn:hover {
        background-color: #4D1313 !important;
        transform: translateY(-2px);
    }
    
    .btn-standar-outline {
        background-color: transparent !important;
        border: 1.5px solid #6A1B1B !important;
        color: #6A1B1B !important;
        border-radius: 12px !important;
        font-weight: 700 !important;
        padding: 8px 18px !important;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: all 0.3s;
    }
    .btn-standar-outline:hover {
        background-color: #6A1B1B !important;
        color: #ffffff !important;
        transform: translateY(-2px);
    }

    /* Desktop: offset ringkasan ke kanan */
    .checkout-page .checkout-order-summary {
        margin-left: 30px;
        padding: 30px 40px;
    }

    .checkout-page .rg-checkout-item-thumb img {
        width: 50px;
        height: 50px;
        object-fit: cover;
        border-radius: 10px;
        display: block;
        border: none !important;
        padding: 0 !important;
        margin-right: 15px !important;
    }

    .checkout-page .rg-checkout-item-name {
        display: block;
        font-size: 15px;
        font-weight: 600;
        color: #253D4E;
        text-decoration: none;
        line-height: 1.35;
        margin-bottom: 4px;
    }

    .checkout-page .rg-checkout-item-name:hover {
        color: #6A1B1B;
    }

    .checkout-page .rg-checkout-item-variant {
        font-size: 12px;
        color: #7E7E7E;
        line-height: 1.3;
        margin: 0 0 8px;
    }

    .checkout-page .rg-checkout-item-meta {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: 4px 6px;
        font-size: 13px;
    }

    .checkout-page .rg-checkout-item-qty {
        font-weight: 700;
        color: #253D4E;
    }

    .checkout-page .rg-checkout-item-unit {
        display: inline-flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: 4px;
        color: #5f6b7a;
    }

    .checkout-page .rg-checkout-item-unit-retail {
        text-decoration: line-through;
        color: #9ca3af;
        font-size: 12px;
    }

    .checkout-page .rg-checkout-item-unit-price {
        font-weight: 600;
        color: #5f6b7a;
    }

    .checkout-page .rg-checkout-item-price {
        text-align: right;
        vertical-align: middle;
        white-space: nowrap;
    }

    .checkout-page .rg-checkout-item-price-label {
        display: none;
    }

    .checkout-page .rg-checkout-item-price-value {
        display: block;
        font-size: 16px;
        font-weight: 700;
        line-height: 1.2;
    }

    /* Menghapus border Ringkasan Pesanan */
    .checkout-page .rg-checkout-items-wrap {
        border: none !important;
    }
    .checkout-page .rg-checkout-items-table,
    .checkout-page .rg-checkout-items-table th,
    .checkout-page .rg-checkout-items-table td,
    .checkout-page .rg-checkout-items-table tr {
        border: none !important;
    }

    .checkout-page .rg-checkout-items-table td {
        vertical-align: top !important;
        padding-top: 15px !important;
        padding-bottom: 15px !important;
    }

    .checkout-page .rg-checkout-items-table .rg-checkout-item-info {
        padding-right: 12px !important;
    }

    /* Mobile: ringkasan pesanan */
    @media (max-width: 991.98px) {
        .checkout-page .checkout-order-summary.rg-checkout-summary {
            margin-left: 0 !important;
            margin-right: 0 !important;
            margin-top: 8px;
            padding: 20px 16px 24px !important;
            text-align: left !important;
            background: #fff;
            border: 1px solid #edf2f7 !important;
            border-radius: 16px !important;
            box-shadow: 0 4px 18px rgba(37, 61, 78, 0.06);
        }

        .checkout-page .rg-checkout-summary-header h4 {
            font-size: 1.15rem;
        }

        .checkout-page .rg-checkout-items-scroll {
            max-height: none !important;
            overflow: visible !important;
            padding-right: 0 !important;
            margin-bottom: 20px !important;
        }

        .checkout-page .rg-checkout-items-wrap,
        .checkout-page .rg-checkout-items-table,
        .checkout-page .rg-checkout-items-table tbody {
            display: block;
            width: 100%;
        }

        .checkout-page .rg-checkout-item {
            display: grid !important;
            grid-template-columns: 60px 1fr minmax(92px, auto);
            grid-template-areas: "thumb info price";
            gap: 12px;
            align-items: center;
            padding: 14px 0;
            border-bottom: 1px solid #f1f5f9;
        }

        .checkout-page .rg-checkout-item:last-child {
            border-bottom: none;
        }

        .checkout-page .rg-checkout-item > td {
            display: block;
            border: none !important;
            padding: 0 !important;
        }

        .checkout-page .rg-checkout-item-thumb {
            grid-area: thumb;
            align-self: start;
        }

        .checkout-page .rg-checkout-item-thumb img {
            width: 60px !important;
            height: 60px;
            border-radius: 12px !important;
        }

        .checkout-page .rg-checkout-item-info {
            grid-area: info;
            min-width: 0;
            padding-right: 0 !important;
        }

        .checkout-page .rg-checkout-item-name {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            font-size: 14px !important;
            line-height: 1.4;
            margin-bottom: 2px !important;
        }

        .checkout-page .rg-checkout-item-variant {
            display: -webkit-box;
            -webkit-line-clamp: 1;
            -webkit-box-orient: vertical;
            overflow: hidden;
            font-size: 11px !important;
            margin-bottom: 6px !important;
        }

        .checkout-page .rg-checkout-item-meta {
            margin-top: 2px;
        }

        .checkout-page .rg-checkout-item-qty {
            font-size: 13px;
        }

        .checkout-page .rg-checkout-item-unit-price {
            font-size: 13px;
        }

        .checkout-page .rg-checkout-item-price {
            grid-area: price;
            align-self: center;
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            justify-content: center;
            gap: 2px;
        }

        .checkout-page .rg-checkout-item-price-label {
            display: block;
            font-size: 10px;
            font-weight: 600;
            color: #9ca3af;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .checkout-page .rg-checkout-item-price-value {
            font-size: 15px !important;
        }

        .checkout-page .rg-checkout-totals-wrap,
        .checkout-page .rg-checkout-totals-table,
        .checkout-page .rg-checkout-totals-table tbody {
            display: block;
            width: 100%;
        }

        .checkout-page .rg-checkout-totals-table tr {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            width: 100%;
            padding: 10px 0;
        }

        .checkout-page .rg-checkout-totals-table tr.rg-checkout-divider-row {
            display: block;
            padding: 0;
        }

        .checkout-page .rg-checkout-totals-table tr > td {
            display: block;
            border: none !important;
            padding: 0 !important;
        }

        .checkout-page .rg-checkout-totals-table .cart_total_label {
            flex: 1 1 auto;
            min-width: 0;
            text-align: left !important;
        }

        .checkout-page .rg-checkout-totals-table .cart_total_label h6,
        .checkout-page .rg-checkout-totals-table .cart_total_label h4 {
            font-size: 14px;
            line-height: 1.4;
        }

        .checkout-page .rg-checkout-totals-table .cart_total_amount {
            flex: 0 0 auto;
            text-align: right !important;
            max-width: 48%;
        }

        .checkout-page .rg-checkout-totals-table .cart_total_amount h5,
        .checkout-page .rg-checkout-totals-table .cart_total_amount h4 {
            font-size: 14px !important;
            text-align: right !important;
            margin-bottom: 0;
        }

        .checkout-page .rg-checkout-shipping-row {
            align-items: flex-start;
        }

        .checkout-page .rg-checkout-expedition-info {
            margin-top: 4px;
            line-height: 1.35;
            font-size: 11px !important;
        }

        .checkout-page .rg-checkout-shipping-amounts {
            flex-direction: column;
            align-items: flex-end !important;
            gap: 4px !important;
        }

        .checkout-page .rg-checkout-total-final {
            background: #f8fafc;
            border-radius: 12px;
            padding: 14px 12px !important;
            margin-top: 4px;
        }

        .checkout-page .rg-checkout-total-final .cart_total_label h4,
        .checkout-page .rg-checkout-total-final .cart_total_amount h4 {
            font-size: 18px !important;
            font-weight: 700;
        }

        .checkout-page .rg-checkout-meta-wrap {
            margin-top: 20px;
            padding-top: 18px;
            border-top: 1px solid #edf2f7;
        }

        .checkout-page .rg-checkout-meta-card {
            background: #f8fafc;
            border: 1px solid #edf2f7;
            border-radius: 12px;
            padding: 14px;
            margin-bottom: 12px !important;
        }

        .checkout-page .rg-checkout-meta-card .payment-content {
            padding: 0 !important;
        }

        .checkout-page .rg-checkout-submit-btn {
            width: 100%;
            margin-top: 20px !important;
        }
    }

    /* Force checkmark SVG for checkout checkbox */
    .checkout-page .form-check-input:checked[type=checkbox] {
        background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20'%3e%3cpath fill='none' stroke='%23fff' stroke-linecap='round' stroke-linejoin='round' stroke-width='3' d='M6 10l3 3l6-6'/%3e%3c/svg%3e") !important;
        background-size: 70% 70% !important;
        background-position: center !important;
        background-repeat: no-repeat !important;
    }
</style>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
    $(document).ready(function() {

    });


    window.checkoutTotalWithoutShipping = {{ (float) (($subtotal - $discountAmount) + ($ppn ?? 0)) }};
    var paymentFees = @json($paymentFees ?? []);
    var currentBaseTotal = {{ (float) $total }};
    var currentPaymentFee = 0;
    
    var currentAddressId = '{{ $defaultAddress?->id ?? '' }}';
    var currentSalesCode = new URLSearchParams(window.location.search).get('sales_code');
    var currentExpeditionId = '{{ $defaultExpedition?->id ?? '' }}';
    var currentServiceCode = @json($defaultService['code'] ?? null);
    var servicesLoading = false;

    function syncCheckoutShippingStateFromForm() {
        var checkedExpedition = $('input[name="expedition_id"]:checked').val();
        var checkedService = $('#serviceList input[name="expedition_service"]:checked').val();

        if (checkedExpedition) {
            currentExpeditionId = String(checkedExpedition);
        }
        if (checkedService) {
            currentServiceCode = String(checkedService);
        }
    }

    function setServiceRadioChecked(serviceCode) {
        $('#serviceList input[name="expedition_service"]').prop('checked', false);
        $('#serviceList input[name="expedition_service"]').each(function() {
            if (String($(this).val()) === String(serviceCode)) {
                $(this).prop('checked', true);
            }
        });
    }

    function setSubmitEnabled(enabled) {
        var btn = $('#submitBtn');
        if (!btn.length) {
            return;
        }
        
        var termsAgreed = $('#agreeTerms').is(':checked');
        
        if (enabled && currentAddressId && currentExpeditionId && currentServiceCode && !servicesLoading && termsAgreed) {
            btn.prop('disabled', false);
        } else {
            btn.prop('disabled', true);
        }
    }
    
    // Listen for terms agreement change
    $(document).on('change', '#agreeTerms', function() {
        setSubmitEnabled(true);
    });
    
    // Bayar tempo ke distributor: pilih lama tempo → perbarui tanggal jatuh tempo dan pilih metode TOP.
    $(document).on('change', 'input[name="top_days"]', function () {
        $('#topDueDate').text($(this).data('due'));
        selectPayment('distributor_top');
    });

    function checkExpeditionVisibility() {
        if (!currentAddressId) return;
        var selectedCard = $('[data-address-id="' + currentAddressId + '"]');
        var isJabodetabek = selectedCard.data('is-jabodetabek') == '1';
        var isDistributor = {{ Auth::user()->isDistributor() ? 'true' : 'false' }};
        var isOutletOrBuyer = {{ in_array(Auth::user()->role, ['outlet', 'subdist', 'ecom']) ? 'true' : 'false' }};
        var salesCode = new URLSearchParams(window.location.search).get('sales_code');
        var hasSalesCode = salesCode !== null && salesCode.trim() !== '';
        
        var kurirTokoCard = $('.expedition-card[data-expedition-code="kurir_toko"]');
        var selfPickupCard = $('.expedition-card[data-expedition-code="self_pickup"]');

        // Subdist: diantar distributor (tanpa batas wilayah) dan ambil di tempat selalu tersedia.
        if ({{ Auth::user()->isSubdist() ? 'true' : 'false' }}) {
            if (kurirTokoCard.length) kurirTokoCard.parent().show();
            if (selfPickupCard.length) selfPickupCard.parent().show();
            return;
        }

        if (hasSalesCode) {
            if (isJabodetabek) {
                if (kurirTokoCard.length) kurirTokoCard.parent().show();
                if (selfPickupCard.length) selfPickupCard.parent().show();
            } else {
                if (kurirTokoCard.length) kurirTokoCard.parent().hide();
                if (selfPickupCard.length) selfPickupCard.parent().show();
            }
            
            var activeCard = $('.expedition-card.active');
            if (activeCard.length && !activeCard.parent().is(':visible')) {
                var firstAvailable = $('.expedition-card:visible').first();
                if (firstAvailable.length) {
                    var newExpId = firstAvailable.data('expedition-id');
                    $('.expedition-card').removeClass('active');
                    firstAvailable.addClass('active');
                    $('#exp' + newExpId).prop('checked', true);
                    currentExpeditionId = newExpId;
                } else {
                    currentExpeditionId = null;
                }
            }
            return;
        }

        if (kurirTokoCard.length) {
            if (isJabodetabek && (isDistributor || (isOutletOrBuyer && hasSalesCode))) {
                kurirTokoCard.parent().show();
            } else {
                kurirTokoCard.parent().hide();
                
                if (kurirTokoCard.hasClass('active') || currentExpeditionId == kurirTokoCard.data('expedition-id')) {
                    var firstAvailable = $('.expedition-card:visible').first();
                    if (firstAvailable.length) {
                        var newExpId = firstAvailable.data('expedition-id');
                        $('.expedition-card').removeClass('active');
                        firstAvailable.addClass('active');
                        $('#exp' + newExpId).prop('checked', true);
                        currentExpeditionId = newExpId;
                    } else {
                        currentExpeditionId = null;
                    }
                }
            }
        }
    }

    function selectAddress(addressId) {
        currentAddressId = addressId;
        
        // Update radio button
        $('#address' + addressId).prop('checked', true);
        
        // Update styling
        $('.address-card').removeClass('active');
        var selectedCard = $('[data-address-id="' + addressId + '"]');
        selectedCard.addClass('active');
        
        // Update summary immediately for better UX
        var recipient = selectedCard.data('recipient');
        var fullAddress = selectedCard.data('full-address');
        
        if (recipient) {
            $('#shippingRecipient').text(recipient).removeClass('text-danger');
        }
        if (fullAddress) {
            $('#shippingAddress').text(fullAddress);
        }
        
        checkExpeditionVisibility();
        
        // Reload services or just check stock
        if (currentExpeditionId) {
            loadExpeditionServices(currentExpeditionId);
        } else {
            // Check stock directly if no expedition selected
            $.ajax({
                url: '{{ route("checkout.check-stock") }}',
                type: 'GET',
                data: { 
                    address_id: currentAddressId,
                    sales_code: currentSalesCode
                },
                success: function(data) {
                    handleStockWarnings(data.stock_warnings);
                    if (data.hub_changed) {
                        var currentUrl = new URL(window.location.href);
                        currentUrl.searchParams.set('address_id', currentAddressId);
                        window.location.href = currentUrl.toString();
                    }
                }
            });
        }
    }
    
    function selectExpedition(expeditionId) {
        if (!currentAddressId) {
            alert('Silakan pilih alamat pengiriman terlebih dahulu');
            return;
        }

        if (expeditionId === currentExpeditionId && $('#serviceList input[name="expedition_service"]:checked').length > 0) {
            return;
        }

        currentExpeditionId = expeditionId;
        currentServiceCode = '';
        
        // Update radio button
        $('input[name="expedition_id"]').prop('checked', false);
        $('#exp' + expeditionId).prop('checked', true);
        
        // Update styling
        $('.expedition-card').removeClass('active');
        $('[data-expedition-id="' + expeditionId + '"]').addClass('active');
        
        // Load services
        loadExpeditionServices(expeditionId);
    }
    
    function loadExpeditionServices(expeditionId) {
        if (!currentAddressId) {
            alert('Silakan pilih alamat pengiriman terlebih dahulu');
            return;
        }
    
        var serviceList = $('#serviceList');
        servicesLoading = true;
        setSubmitEnabled(false);
        currentServiceCode = '';
        
        var expCard = $('.expedition-card[data-expedition-id="'+expeditionId+'"]');
        var expName = expCard.length ? expCard.find('.fw-bold').text() : '';
        var expCode = expCard.length ? expCard.data('expedition-code') : '';
        $('#expeditionInfo').text(expName + ' - (Pilih Layanan)');
        
        serviceList.html('<div class="col-12"><div class="text-center py-3"><div class="spinner-border text-brand" role="status"><span class="visually-hidden">Loading...</span></div> Memuat layanan...</div></div>');
    
        $.ajax({
            url: '{{ route("checkout.expedition-services") }}',
            type: 'GET',
            data: {
                expedition_id: expeditionId,
                address_id: currentAddressId,
                sales_code: currentSalesCode
            },
            success: function(data) {
                if (data.warehouse) {
                    $('#sourceWarehouseName').text(data.warehouse.name);
                    $('#sourceWarehouseLocation').text(data.warehouse.location);
                }

                if (data.error) {
                    serviceList.html('<div class="col-12"><div class="alert alert-danger">' + data.error + '</div></div>');
                    servicesLoading = false;
                    setSubmitEnabled(false);
                    return;
                }
                
                serviceList.empty();
                
                if (data.warehouse) {
                    $('#sourceWarehouseName').text(data.warehouse.name);
                    $('#sourceWarehouseLocation').text(data.warehouse.location);
                }
                
                if (data.hub_changed) {
                    var currentUrl = new URL(window.location.href);
                    currentUrl.searchParams.set('address_id', currentAddressId);
                    window.location.href = currentUrl.toString();
                    return;
                }
                
                handleStockWarnings(data.stock_warnings);

                var isPickupOrDelivery = ['self_pickup', 'kurir_toko'].includes(expCode);
                
                if (isPickupOrDelivery) {
                    $('#serviceSelectionSection').hide();
                } else {
                    $('#serviceSelectionSection').show();
                }

                if (data.services.length === 0) {
                    serviceList.html('<div class="col-12"><div class="alert alert-warning py-2 small"><i class="fi-rs-info"></i> Tidak ada layanan pengiriman tersedia untuk wilayah ini.</div></div>');
                    $('#expeditionInfo').text(expName + ' - (Tidak ada layanan)');
                    servicesLoading = false;
                    setSubmitEnabled(false);
                    return;
                }

                var isLalamove = (expCode === 'lalamove');

                data.services.forEach(function(service, index) {
                    var isSelected = isPickupOrDelivery && index === 0; // Auto-select for pickup/delivery
                    
                    var costHtml = '';
                    if (!isLalamove && service.cost_formatted && service.cost !== null && service.cost !== 0) {
                        costHtml = `
                            <div class="fw-bold text-brand">
                                ${service.is_discounted ? `<span class="text-muted text-decoration-line-through me-1" style="font-size: 0.85em;">${service.original_cost_formatted}</span>` : ''}
                                ${service.cost_formatted}
                            </div>`;
                    } else if (!isLalamove && service.cost === 0 && (service.code === 'self_pickup' || service.code === 'kurir_toko')) {
                        costHtml = `<div class="fw-bold text-success">Gratis</div>`;
                    }
                    
                    var serviceHtml = `
                        <div class="col-md-6 mb-10">
                            <div class="card-radio-btn service-card ${isSelected ? 'active' : ''}"
                                 data-service-code="${service.code}"
                                 onclick='selectService(${JSON.stringify(service.code)})'>
                                <input type="radio" name="expedition_service" value="${service.code}" 
                                       class="d-none"
                                       ${isSelected ? 'checked' : ''}>
                                <div class="d-flex justify-content-between align-items-center p-3">
                                    <div>
                                        <h6 class="mb-0 text-dark">${service.name}</h6>
                                        <small class="text-muted">${service.estimated_days}</small>
                                    </div>
                                    ${costHtml}
                                </div>
                            </div>
                        </div>`;
                    
                    serviceList.append(serviceHtml);
                });
                
                // Update displays if services found
                if (data.services.length > 0) {
                    if (isPickupOrDelivery) {
                        // Auto-calculate shipping immediately
                        selectService(data.services[0].code);
                    } else {
                        // Reset shipping displays until user selects a service
                        $('#shippingCostDisplay').text('-');
                        $('#totalDisplay').text('Rp ' + Number(window.checkoutTotalWithoutShipping || 0).toLocaleString('id-ID'));
                        $('#estimatedDelivery').text('-');
                    }
                } else {
                     // Reset shipping displays if no services
                    $('#shippingCostDisplay').text('-');
                    $('#totalDisplay').text('Rp ' + Number(window.checkoutTotalWithoutShipping || 0).toLocaleString('id-ID')); // Subtotal − potongan tier (tanpa ongkir)
                    $('#estimatedDelivery').text('-');
                }

                servicesLoading = false;
                
                // Submit is enabled only if no stock warnings
                var hasWarning = $('.stock-warning-msg:visible').length > 0;
                setSubmitEnabled(!hasWarning);
            },
            error: function(xhr) {
                console.error('Error:', xhr);
                serviceList.html('<div class="col-12"><div class="alert alert-danger">Gagal memuat layanan pengiriman</div></div>');
                servicesLoading = false;
                setSubmitEnabled(false);
            }
        });
    }
    
    function selectService(serviceCode) {
        currentServiceCode = String(serviceCode);
        
        setServiceRadioChecked(serviceCode);
        
        // Update styling
        $('.service-card').removeClass('active');
        $('#serviceList .service-card').filter(function() {
            return String($(this).data('service-code')) === String(serviceCode);
        }).addClass('active');
        
        // Update shipping cost
        updateShipping();
    }
    
    function updateShipping() {
        if (!currentAddressId || !currentExpeditionId || !currentServiceCode) {
            return;
        }
        
        // Add loading indicator to totals
        $('#shippingCostDisplay').html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>');
        
        $.ajax({
            url: '{{ route("checkout.calculate-shipping") }}',
            type: 'GET',
            data: {
                address_id: currentAddressId,
                expedition_id: currentExpeditionId,
                service_code: currentServiceCode,
                sales_code: currentSalesCode
            },
            success: function(data) {
        if (data.error) {
                    alert(data.error);
                    return;
                }
                
                // Update displays
                if (data.is_shipping_discounted) {
                    $('#shippingCostDisplay').html(`<span class="text-muted text-decoration-line-through me-1" style="font-size: 0.7em;">${data.original_shipping_cost_formatted}</span> ${data.shipping_cost_formatted}`);
                } else {
                    $('#shippingCostDisplay').html(`${data.shipping_cost_formatted}`);
                }
                if (data.payment_fees) {
                    paymentFees = data.payment_fees;
                }
                currentBaseTotal = parseFloat(data.total);
                
                var checkedPayment = $('input[name="payment_method"]:checked').val();
                if (checkedPayment) {
                    selectPayment(checkedPayment);
                } else {
                    $('#totalDisplay').text(data.total_formatted);
                }

                $('#subtotalDisplay').text(data.subtotal_formatted);
                if (typeof data.ppn !== 'undefined') {
                    $('#ppnDisplay').text(data.ppn_formatted);
                    if (data.ppn_label) {
                        $('#ppnLabelDisplay').text(data.ppn_label);
                    }
                    if (parseFloat(data.ppn) > 0) {
                        $('#ppnRow').show();
                    } else {
                        $('#ppnRow').hide();
                    }
                }
                if (data.total_weight_formatted) {
                    $('#totalWeightDisplay').text('Berat Total: ' + data.total_weight_formatted);
                }
                window.checkoutTotalWithoutShipping = parseFloat(data.goods_total != null ? data.goods_total : data.subtotal) || 0;

                if (data.show_distributor_pricing) {
                    $('#distributorRetailRow').show();
                    $('#distributorDiscountRow').show();
                    $('#catalogSubtotalDisplay').text(data.catalog_subtotal_formatted || data.retail_subtotal_formatted);
                    $('#distributorDiscountDisplay').text('-' + data.distributor_price_discount_formatted);
                    if (data.price_level_name) {
                        $('#distributorLevelLabel').text('(' + data.price_level_name + ')');
                    } else {
                        $('#distributorLevelLabel').text('');
                    }
                } else {
                    $('#distributorRetailRow').hide();
                    $('#distributorDiscountRow').hide();
                }
                
                // Update Address & Hub info
                if (data.address && data.address.id == currentAddressId) {
                    $('#shippingRecipient').text(data.address.recipient_name).removeClass('text-danger');
                    $('#shippingAddress').text(data.address.full_address);
                }

                if (data.warehouse) {
                    $('#sourceWarehouseName').text(data.warehouse.name);
                    $('#sourceWarehouseLocation').text(data.warehouse.location);
                }

                // Use shared stock warning handler
                var hasStockWarning = handleStockWarnings(data.stock_warnings);
                
                if (hasStockWarning) {
                    setSubmitEnabled(false);
                } else {
                    setSubmitEnabled(true);
                }

                // Update discount if present in response
                if (data.discount_amount > 0) {
                    $('#discountPercentDisplay').text(data.discount_percent);
                    $('#discountAmountDisplay').text('-' + data.discount_amount_formatted);
                    $('#discountRow').show();
                } else {
                    $('#discountRow').hide();
                }

                if(data.estimated_delivery) {
                    $('#estimatedDelivery').text('Estimasi: ' + data.estimated_delivery);
                } else {
                     $('#estimatedDelivery').text('');
                }
                
                // Update expedition info
                var expCard = $('.expedition-card.active');
                var expName = expCard.length ? $.trim(expCard.find('.fw-bold').text()) : '';
                var srvName = data.service_name || '';
                var expText = (srvName.indexOf(expName) === 0) ? srvName : (expName + ' - ' + srvName);
                $('#expeditionInfo').text(expText);
            },
            error: function(xhr) {
                console.error('Error:', xhr);
                alert("Gagal menghitung biaya pengiriman");
            }
        });
    }
    
    function selectPayment(method) {
        if (method === 'faspay_va_group') {
             $('.payment-method-card').removeClass('active');
             $('#card-faspay-va-group').addClass('active');
             $('#va-options-container').slideDown();
             $('#payVAGroup').prop('checked', true);
             
             // Check if a VA is already selected, if not, select the first one
             var currentVAMethod = $('input[name="payment_method"]:checked').val();
             if (!currentVAMethod || !currentVAMethod.endsWith('_va')) {
                 var firstVA = $('input[name="payment_method"][value$="_va"]').first().val();
                 if (firstVA) {
                     $('input[name="payment_method"][value="' + firstVA + '"]').prop('checked', true);
                     var firstVAId = firstVA.replace('faspay_', 'card-faspay-').replace('_va', '');
                     $('#' + firstVAId).addClass('active');
                     
                     // Update fee
                     if (paymentFees[firstVA]) {
                         currentPaymentFee = parseFloat(paymentFees[firstVA]);
                     } else {
                         currentPaymentFee = 0;
                     }
                     if (currentPaymentFee > 0) {
                         $('#paymentFeeRow').show();
                         $('#paymentFeeDisplay').text('Rp ' + currentPaymentFee.toLocaleString('id-ID').replace(/,/g, '.'));
                     } else {
                         $('#paymentFeeRow').hide();
                     }
                     var newTotal = currentBaseTotal + currentPaymentFee;
                     $('#totalDisplay').text('Rp ' + newTotal.toLocaleString('id-ID').replace(/,/g, '.'));
                 }
             } else {
                 $('#' + currentVAMethod.replace('faspay_', 'card-faspay-').replace('_va', '')).addClass('active');
             }
             return;
        }

        // Update radio button
        $('input[name="payment_method"][value="' + method + '"]').prop('checked', true);
        
        // Update styling
        $('.payment-method-card').removeClass('active');
        
        // Map method to card ID
        var cardId = '';
        if(method === 'faspay') cardId = 'card-faspay';
        else if(method === 'manual_transfer') cardId = 'card-transfer';
        else if(method === 'term_of_payment') cardId = 'card-tot';
        else if(method === 'distributor_transfer') cardId = 'card-distributor-transfer';
        else if(method === 'distributor_top') cardId = 'card-distributor-top';
        else if(method === 'cod') cardId = 'card-cod';
        
        if(cardId) {
             $('#' + cardId).addClass('active');
             $('#va-options-container').slideUp();
             $('#payVAGroup').prop('checked', false);
        }
        else if (method.startsWith('faspay_')) {
             if (method !== 'faspay_qris' && method !== 'faspay_direct_debit') {
                 $('#card-faspay-va-group').addClass('active');
                 $('#payVAGroup').prop('checked', true);
                 $('#va-options-container').slideDown();
             } else {
                 $('#va-options-container').slideUp();
                 $('#payVAGroup').prop('checked', false);
             }
             var eleId = method.replace('faspay_', 'card-faspay-').replace('_va', '');
             if ($('#' + eleId).length) $('#' + eleId).addClass('active');
        }
        
        if (method.startsWith('faspay_') && paymentFees[method]) {
            currentPaymentFee = parseFloat(paymentFees[method]);
        } else {
            currentPaymentFee = 0;
        }
        
        if (currentPaymentFee > 0) {
            $('#paymentFeeRow').show();
            $('#paymentFeeDisplay').text('Rp ' + currentPaymentFee.toLocaleString('id-ID').replace(/,/g, '.'));
        } else {
            $('#paymentFeeRow').hide();
        }
        
        var newTotal = currentBaseTotal + currentPaymentFee;
        $('#totalDisplay').text('Rp ' + newTotal.toLocaleString('id-ID').replace(/,/g, '.'));
    }

    $(document).ready(function() {
        var checkedPayment = $('input[name="payment_method"]:checked').val();
        if (checkedPayment) {
            selectPayment(checkedPayment);
        }
    });

    $('#checkoutForm').on('submit', function(e) {
        var btn = $('#submitBtn');
        if (btn.prop('disabled') && btn.data('submitting')) {
            e.preventDefault();
            return false;
        }

        if (servicesLoading) {
            e.preventDefault();
            alert('Mohon tunggu, layanan pengiriman sedang dimuat.');
            return false;
        }

        syncCheckoutShippingStateFromForm();

        var checkedExpedition = $('input[name="expedition_id"]:checked').val();
        var checkedService = $('#serviceList input[name="expedition_service"]:checked').val();

        if (!checkedExpedition || !checkedService) {
            e.preventDefault();
            alert('Silakan pilih ekspedisi dan layanan pengiriman.');
            return false;
        }

        btn.prop('disabled', true).data('submitting', true).html('<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Memproses pesanan...');
    });

    $(function() {
        var checkedExpedition = $('input[name="expedition_id"]:checked').val();
        var serverExpedition = @json($defaultExpedition?->id ?? null);
        
        checkExpeditionVisibility();
        
        if (checkedExpedition && checkedExpedition !== serverExpedition) {
            currentExpeditionId = ''; // Reset so selectExpedition fetches correct services
            selectExpedition(checkedExpedition);
        } else {
            syncCheckoutShippingStateFromForm();
        }
        
        @if(!empty($stockWarnings))
            setSubmitEnabled(false);
        @else
            setSubmitEnabled(true);
        @endif
    });
    
    function handleStockWarnings(warnings) {
        $('.stock-warning-message').each(function() {
            var $el = $(this);
            if (!$el.find('.available-qty').length) {
                $el.html('<span>Stok tidak cukup! (Tersedia: <span class="available-qty"></span>)</span>');
            }
            $el.removeClass('d-flex').addClass('d-none');
        });
        var hasWarning = false;
        
        // Remove old AJAX stock alerts, but keep hub change alerts
        $('#checkoutAlertContainer .alert-warning').remove();
        
        if (warnings && warnings.length > 0) {
            $('#sessionAlerts').empty();
            let warningListHtml = [];
            
            warnings.forEach(function(warning) {
                var requested = Number(warning.requested_qty);
                var available = Number(warning.available_qty);
                if (!Number.isFinite(requested) || !Number.isFinite(available) || requested <= available) {
                    return;
                }

                var warningDiv = $('#stock-warning-' + warning.cart_id);
                if (warningDiv.length) {
                    if (!warningDiv.find('.available-qty').length) {
                        warningDiv.html('<span>Stok tidak cukup! (Tersedia: <span class="available-qty"></span>)</span>');
                    }
                    warningDiv.find('.available-qty').text($.trim(available + ' ' + (warning.unit || '')));
                    warningDiv.removeClass('d-none').addClass('d-flex');
                    hasWarning = true;
                }
            });
            // We no longer show the global alert box since it's already under each product
        }
        
        var anyVisible = $('.stock-warning-message.d-flex').length > 0;
        if (anyVisible || hasWarning) {
            setSubmitEnabled(false);
            return true;
        }
        return false;
    }
</script>
@endpush
