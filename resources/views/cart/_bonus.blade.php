@php $bonus = $bonus ?? []; $otherRules = $otherRules ?? collect(); @endphp
@if(count($bonus) || count($otherRules))
    <div class="mb-30" style="border: 1px solid #E3D6C8; border-radius: 14px; background: #fffaf3; padding: 16px 18px;">
        <h5 class="mb-15" style="color: #6A1B1B; font-weight: 800;"><i class="fi-rs-gift mr-5"></i>Bonus Pembelian</h5>
        @php $gifts = collect($bonus)->filter(fn ($e) => $e['qualified'] && $e['selected'] && $e['gift_pcs'] > 0); @endphp
        @if($gifts->isNotEmpty())
            <div class="mb-20" style="background: #fff; border: 1px solid #EFE3D3; border-radius: 12px; padding: 4px 14px;">
                @foreach($gifts as $g)
                    @php $gp = $g['selected']; @endphp
                    <div class="d-flex align-items-center" style="gap: 14px; padding: 12px 0; {{ $loop->last ? '' : 'border-bottom: 1px dashed #EFE3D3;' }}">
                        <img src="{{ $gp->image_url ?: asset('themes/nest-frontend/assets/imgs/shop/product-1-1.jpg') }}" alt="{{ $gp->name }}" onerror="this.src='{{ asset('themes/nest-frontend/assets/imgs/shop/product-1-1.jpg') }}'" style="width: 56px; height: 56px; object-fit: contain; border: 1px solid #eee; border-radius: 8px; background: #fff;">
                        <div style="flex: 1;">
                            <span class="badge bg-success mb-5">BONUS</span>
                            <h6 class="mb-0"><a class="text-heading" href="{{ route('products.show', $gp) }}">{{ $gp->display_name }}</a></h6>
                            <small class="text-muted">{{ $g['rule']->name }}</small>
                        </div>
                        <div class="text-muted" style="min-width: 60px; text-align: center;">x {{ $g['gift_pcs'] }}</div>
                        <h5 class="text-success mb-0" style="min-width: 70px; text-align: right;">Gratis</h5>
                    </div>
                @endforeach
            </div>
        @endif
        @foreach($bonus as $e)
            @php $rule = $e['rule']; @endphp
            <div class="mb-15 pb-15" style="{{ $loop->last ? '' : 'border-bottom: 1px dashed #E3D6C8;' }}">
                <div class="fw-bold">{{ $rule->name }}</div>
                @if($e['qualified'])
                    <div class="text-success mb-5"><i class="fi-rs-check mr-5"></i>Selamat! Anda mendapat {{ $e['gift_units'] }} {{ $rule->unitLabel() }} bonus.</div>
                    @if($rule->isFixed())
                        <div>Bonus: <strong>{{ $e['selected']?->display_name }}</strong> × {{ $e['gift_units'] }} {{ $rule->unitLabel() }}@if($e['gift_pcs'] != $e['gift_units']) ({{ $e['gift_pcs'] }} pcs)@endif</div>
                    @else
                        <label class="d-block mb-5" style="font-size: 14px;">Pilih produk bonus Anda:</label>
                        <select class="form-select js-bonus-choice" data-rule="{{ $rule->id }}" style="max-width: 460px;">
                            <option value="">-- Pilih produk bonus --</option>
                            @foreach($e['options'] as $opt)
                                <option value="{{ $opt->id }}" {{ $e['selected']?->id === $opt->id ? 'selected' : '' }}>{{ $opt->display_name }}</option>
                            @endforeach
                        </select>
                        @if($e['needs_choice'])
                            <div class="text-danger mt-5" style="font-size: 13px;">Pilih produk bonus sebelum checkout.</div>
                        @elseif($e['selected'])
                            <div class="mt-5" style="font-size: 13px;">Bonus: {{ $e['gift_units'] }} {{ $rule->unitLabel() }}@if($e['gift_pcs'] != $e['gift_units']) ({{ $e['gift_pcs'] }} pcs)@endif</div>
                        @endif
                    @endif
                    @if($rule->is_multiple && $e['remaining'] > 0 && (! $rule->max_gift_qty || $e['gift_units'] < $rule->max_gift_qty))
                        <div class="text-muted mt-5" style="font-size: 13px;">Tambah {{ $e['remaining'] }} {{ $rule->unitLabel() }} lagi untuk bonus tambahan.</div>
                    @endif
                @else
                    <div class="text-muted">Beli {{ $e['remaining'] }} {{ $rule->unitLabel() }} lagi untuk mendapat {{ $rule->gift_qty }} {{ $rule->unitLabel() }} bonus
                        ({{ $rule->isFixed() ? $rule->giftProducts->first()?->display_name : 'pilih produk bebas' }}).</div>
                @endif
                @include('cart._bonus_howto', ['rule' => $rule])
            </div>
        @endforeach
        @foreach($otherRules as $rule)
            <div class="mb-15 pb-15" style="{{ $loop->last ? '' : 'border-bottom: 1px dashed #E3D6C8;' }}">
                <div class="fw-bold">{{ $rule->name }}</div>
                <div class="text-muted">Belum ada produk syarat di keranjang Anda.</div>
                @include('cart._bonus_howto', ['rule' => $rule])
            </div>
        @endforeach
    </div>
@endif
