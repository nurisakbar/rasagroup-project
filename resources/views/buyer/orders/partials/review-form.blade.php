@php
    $reviewItems = $order->items->filter(fn ($item) => $item->product)->unique('product_id');
    $myReviews = \App\Models\ProductReview::where('order_id', $order->id)->get()->keyBy('product_id');
@endphp
<div class="card border-0 shadow-sm border-radius-15 overflow-hidden mb-4" id="ulasan">
    <div class="card-body p-4">
        <h5 class="mb-1 text-brand font-md"><i class="fi-rs-star mr-5"></i>Beri Ulasan Produk</h5>
        <p class="font-sm text-muted mb-3">Pilih jumlah bintang, tulis pendapat Anda, lalu kirim. Ulasan akan tampil di halaman produk.</p>

        @foreach($reviewItems as $item)
            @php $mine = $myReviews->get($item->product_id); @endphp
            <form action="{{ route('buyer.orders.reviews.store', $order) }}" method="POST" class="border-top pt-3 mt-3">
                @csrf
                <input type="hidden" name="product_id" value="{{ $item->product_id }}">
                <a href="{{ route('products.show', $item->product->slug ?: $item->product_id) }}" class="fw-bold font-sm text-dark d-block">
                    {{ $item->product->display_name ?? $item->product->name }}
                </a>
                <div class="review-stars">
                    @for($star = 5; $star >= 1; $star--)
                        <input type="radio" name="rating" id="star-{{ $item->id }}-{{ $star }}" value="{{ $star }}" required @checked($mine?->rating === $star)>
                        <label for="star-{{ $item->id }}-{{ $star }}" title="{{ $star }} bintang">&#9733;</label>
                    @endfor
                </div>
                <textarea name="comment" class="form-control mb-2" rows="2" maxlength="1000" placeholder="Bagaimana produknya? (boleh dikosongkan)">{{ $mine?->comment }}</textarea>
                <button type="submit" class="btn btn-brand rounded-pill px-4">{{ $mine ? 'Perbarui Ulasan' : 'Kirim Ulasan' }}</button>
                @if($mine)
                    <span class="font-xs text-success ms-2">&#10003; Sudah diulas</span>
                @endif
            </form>
        @endforeach
    </div>
</div>
<style>
    .review-stars { display: inline-flex; flex-direction: row-reverse; margin: 4px 0 8px; }
    .review-stars input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .review-stars label { font-size: 34px; line-height: 1; color: #D8CFC6; cursor: pointer; padding: 0 3px; margin: 0; }
    .review-stars input:checked ~ label, .review-stars label:hover, .review-stars label:hover ~ label { color: #F5A623; }
    .review-stars input:focus-visible + label { outline: 2px solid #6A1B1B; border-radius: 4px; }
</style>
