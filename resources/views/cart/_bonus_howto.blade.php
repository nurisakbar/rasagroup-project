@php
    $buyNames = $rule->buyProducts->map(fn ($p) => $p->display_name)->values();
    $giftNames = $rule->giftProducts->map(fn ($p) => $p->display_name)->values();
    $unit = $rule->unitLabel();
    $limit = 5;
    $maxText = $rule->max_gift_qty ? 'maksimal '.$rule->max_gift_qty.' '.$unit.' bonus per pesanan' : '';
@endphp
<div class="mt-10" style="font-size: 13px; background: #fff; border: 1px solid #EFE3D3; border-radius: 10px; padding: 10px 12px;">
    <div class="fw-bold mb-5" style="color: #6A1B1B;">Cara mendapatkan bonus</div>
    <ol class="mb-0" style="padding-left: 18px;">
        <li>
            Beli minimal <strong>{{ $rule->buy_qty }} {{ $unit }}</strong> dari produk berikut
            (jumlah semua produk di bawah dihitung bersama):
            <ul style="padding-left: 16px; list-style: disc;">
                @foreach($buyNames->take($limit) as $name)
                    <li>{{ $name }}</li>
                @endforeach
            </ul>
            @if($buyNames->count() > $limit)
                <details><summary class="text-muted" style="cursor: pointer;">+{{ $buyNames->count() - $limit }} produk lainnya</summary>
                    <ul style="padding-left: 16px; list-style: disc;">
                        @foreach($buyNames->slice($limit) as $name)<li>{{ $name }}</li>@endforeach
                    </ul>
                </details>
            @endif
        </li>
        <li>
            @if($rule->isFixed())
                Anda otomatis mendapat <strong>{{ $rule->gift_qty }} {{ $unit }}</strong> bonus: <strong>{{ $giftNames->first() }}</strong>.
            @else
                Anda mendapat <strong>{{ $rule->gift_qty }} {{ $unit }}</strong> bonus, pilih salah satu produk:
                <ul style="padding-left: 16px; list-style: disc;">
                    @foreach($giftNames->take($limit) as $name)<li>{{ $name }}</li>@endforeach
                </ul>
                @if($giftNames->count() > $limit)
                    <details><summary class="text-muted" style="cursor: pointer;">+{{ $giftNames->count() - $limit }} pilihan lainnya</summary>
                        <ul style="padding-left: 16px; list-style: disc;">
                            @foreach($giftNames->slice($limit) as $name)<li>{{ $name }}</li>@endforeach
                        </ul>
                    </details>
                @endif
            @endif
        </li>
        <li>
            @if($rule->is_multiple)
                Berlaku kelipatan: setiap {{ $rule->buy_qty }} {{ $unit }} pembelian mendapat {{ $rule->gift_qty }} {{ $unit }} bonus{{ $maxText ? ', '.$maxText : '' }}.
            @else
                Bonus diberikan satu kali per pesanan{{ $maxText ? ' ('.$maxText.')' : '' }}.
            @endif
        </li>
        @if($rule->ends_at)
            <li>Berlaku sampai {{ $rule->ends_at->format('d/m/Y H:i') }}.</li>
        @endif
    </ol>
</div>
