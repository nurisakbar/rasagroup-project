@php
    $buyNames = $rule->buyProducts->map(fn ($p) => $p->display_name)->values();
    $giftNames = $rule->giftProducts->map(fn ($p) => $p->display_name)->values();
    $unit = $rule->unitLabel();
    $limit = 5;
    $maxText = $rule->max_gift_qty ? 'maksimal '.$rule->max_gift_qty.' '.$unit.' bonus per pesanan' : '';
    $showValidity = $showValidity ?? true;
    $step = 0;
    $badge = 'display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;background:#6A1B1B;color:#fff;font-size:12px;font-weight:700;flex:0 0 22px;margin-right:10px;';
    $row = 'display:flex;align-items:flex-start;margin-bottom:12px;';
    $list = 'margin:6px 0 0;padding-left:18px;list-style:disc;';
@endphp
<div class="mt-10" style="font-size: 14px; line-height: 1.5; background: #fff; border: 1px solid #EFE3D3; border-radius: 12px; padding: 14px 16px;">
    <div class="fw-bold mb-15" style="color: #6A1B1B; font-size: 15px;">Cara mendapatkan bonus</div>

    <div style="{{ $row }}">
        <span style="{{ $badge }}">{{ ++$step }}</span>
        <div>
            Beli minimal <strong>{{ $rule->buy_qty }} {{ $unit }}</strong> dari produk berikut
            <span class="text-muted">(jumlah semua produk dihitung bersama)</span>
            <ul style="{{ $list }}">
                @foreach($buyNames->take($limit) as $name)<li>{{ $name }}</li>@endforeach
            </ul>
            @if($buyNames->count() > $limit)
                <details class="mt-5"><summary class="text-muted" style="cursor: pointer;">+{{ $buyNames->count() - $limit }} produk lainnya</summary>
                    <ul style="{{ $list }}">@foreach($buyNames->slice($limit) as $name)<li>{{ $name }}</li>@endforeach</ul>
                </details>
            @endif
        </div>
    </div>

    <div style="{{ $row }}">
        <span style="{{ $badge }}">{{ ++$step }}</span>
        <div>
            @if($rule->isFixed())
                Anda otomatis mendapat <strong>{{ $rule->gift_qty }} {{ $unit }}</strong> bonus: <strong>{{ $giftNames->first() }}</strong>.
            @else
                Anda mendapat <strong>{{ $rule->gift_qty }} {{ $unit }}</strong> bonus, pilih salah satu produk:
                <ul style="{{ $list }}">@foreach($giftNames->take($limit) as $name)<li>{{ $name }}</li>@endforeach</ul>
                @if($giftNames->count() > $limit)
                    <details class="mt-5"><summary class="text-muted" style="cursor: pointer;">+{{ $giftNames->count() - $limit }} pilihan lainnya</summary>
                        <ul style="{{ $list }}">@foreach($giftNames->slice($limit) as $name)<li>{{ $name }}</li>@endforeach</ul>
                    </details>
                @endif
            @endif
        </div>
    </div>

    <div style="{{ $row }}{{ ($showValidity && $rule->ends_at) ? '' : 'margin-bottom:0;' }}">
        <span style="{{ $badge }}">{{ ++$step }}</span>
        <div>
            @if($rule->is_multiple)
                Berlaku kelipatan: setiap {{ $rule->buy_qty }} {{ $unit }} pembelian mendapat {{ $rule->gift_qty }} {{ $unit }} bonus{{ $maxText ? ', '.$maxText : '' }}.
            @else
                Bonus diberikan satu kali per pesanan{{ $maxText ? ' ('.$maxText.')' : '' }}.
            @endif
        </div>
    </div>

    @if($showValidity && $rule->ends_at)
        <div style="{{ $row }}margin-bottom:0;">
            <span style="{{ $badge }}">{{ ++$step }}</span>
            <div>Berlaku sampai {{ $rule->ends_at->format('d/m/Y H:i') }}.</div>
        </div>
    @endif
</div>
