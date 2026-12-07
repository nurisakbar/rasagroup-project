@php
    $total = $reviews->count();
    $average = (float) $reviews->avg('rating');
@endphp
<h4 class="mb-20">Ulasan Pelanggan</h4>

@if($total === 0)
    <p class="text-muted">Belum ada ulasan untuk produk ini.</p>
@else
    <div class="rv-summary">
        <div class="rv-score">
            <span class="rv-average">{{ number_format($average, 1, ',', '.') }}</span>
            <span class="rv-stars" aria-label="{{ number_format($average, 1, ',', '.') }} dari 5 bintang">
                @for($i = 1; $i <= 5; $i++)<span class="{{ $i <= round($average) ? 'on' : '' }}">&#9733;</span>@endfor
            </span>
            <span class="rv-total">{{ $total }} ulasan</span>
        </div>
        <div class="rv-bars">
            @for($star = 5; $star >= 1; $star--)
                @php $count = $reviews->where('rating', $star)->count(); @endphp
                <div class="rv-bar-row">
                    <span class="rv-bar-label">{{ $star }} &#9733;</span>
                    <span class="rv-bar"><span style="width: {{ $count / $total * 100 }}%"></span></span>
                    <span class="rv-bar-count">{{ $count }}</span>
                </div>
            @endfor
        </div>
    </div>

    @foreach($reviews as $review)
        <div class="rv-item">
            <img src="{{ asset('images/avatar-ulasan.svg') }}" alt="" class="rv-avatar">
            <div class="rv-body">
                <div class="rv-top">
                    <span class="rv-name">{{ \Illuminate\Support\Str::substr($review->user?->name ?? 'Pembeli', 0, 3) }}***</span>
                    <span class="rv-date">{{ $review->created_at->locale('id')->translatedFormat('d F Y') }}</span>
                </div>
                <span class="rv-stars" aria-label="{{ $review->rating }} dari 5 bintang">
                    @for($i = 1; $i <= 5; $i++)<span class="{{ $i <= $review->rating ? 'on' : '' }}">&#9733;</span>@endfor
                </span>
                @if(filled($review->comment))
                    <p class="rv-comment">{!! nl2br(e($review->comment)) !!}</p>
                @endif
            </div>
        </div>
    @endforeach
@endif

<style>
    .rv-summary { display: flex; flex-wrap: wrap; gap: 24px; align-items: center; padding: 20px; margin-bottom: 20px; background: #FAF6F1; border: 1px solid #E3D6C8; border-radius: 16px; }
    .rv-score { display: flex; flex-direction: column; align-items: center; min-width: 120px; }
    .rv-average { font-size: 44px; font-weight: 800; color: #253D4E; line-height: 1.1; }
    .rv-total, .rv-date { font-size: 13px; color: #7E7E7E; }
    .rv-stars { display: inline-flex; gap: 2px; font-size: 18px; line-height: 1.2; color: #D8CFC6; }
    .rv-stars .on { color: #F5A623; }
    .rv-bars { flex: 1; min-width: 200px; }
    .rv-bar-row { display: flex; align-items: center; gap: 10px; font-size: 13px; color: #6B7280; }
    .rv-bar-label { width: 32px; }
    .rv-bar { flex: 1; height: 8px; border-radius: 8px; background: #E8E1DA; overflow: hidden; }
    .rv-bar span { display: block; height: 100%; background: #F5A623; }
    .rv-bar-count { width: 28px; text-align: right; }
    .rv-item { display: flex; gap: 14px; padding: 18px 0; border-bottom: 1px solid #F0E6DB; }
    .rv-item:last-of-type { border-bottom: 0; }
    .rv-avatar { width: 48px; height: 48px; flex: 0 0 48px; border-radius: 50%; }
    .rv-body { flex: 1; min-width: 0; }
    .rv-top { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px 12px; }
    .rv-name { font-weight: 700; color: #253D4E; }
    .rv-comment { margin: 6px 0 0; color: #4F5D77; word-break: break-word; }
</style>
