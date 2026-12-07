@php
    $proofUrl = \Illuminate\Support\Facades\Storage::disk('public')->url($order->payment_proof);
@endphp
<div class="mt-4 pt-3 border-top text-start">
    @if($order->payment_status === 'paid')
        <div class="alert alert-success font-sm mb-3">
            <i class="fi-rs-check mr-5"></i> Pembayaran sudah diverifikasi
        </div>
    @elseif($order->payment_status === 'pending' && $order->order_status !== 'cancelled')
        <div class="alert alert-info font-sm mb-3">
            <i class="fi-rs-time-fast mr-5"></i> Bukti Pembayaran Sedang Diverifikasi
        </div>
    @endif

    @if($order->payment_destination_account)
        <div class="mb-3">
            <span class="text-muted font-xs d-block">Anda mentransfer ke rekening:</span>
            <span class="fw-bold font-sm text-dark">{{ $order->payment_destination_account }}</span>
        </div>
    @endif

    @if($order->payment_submitted_at)
        <div class="mb-3">
            <span class="text-muted font-xs d-block">Bukti dikirim pada:</span>
            <span class="fw-bold font-sm text-dark">{{ $order->payment_submitted_at->format('d M Y, H:i') }} WIB</span>
        </div>
    @endif

    @if($order->payment_submit_note)
        <div class="mb-3">
            <span class="text-muted font-xs d-block">Catatan Anda:</span>
            <span class="font-sm text-dark">{{ $order->payment_submit_note }}</span>
        </div>
    @endif

    <span class="text-muted font-xs d-block mb-1">Bukti transfer:</span>
    <a href="{{ $proofUrl }}" target="_blank" rel="noopener" class="d-block text-center">
        <img src="{{ $proofUrl }}" alt="Bukti transfer pesanan {{ $order->order_number }}"
             style="max-width: 100%; max-height: 220px; border-radius: 10px; border: 1px solid #ececec;">
    </a>
    <a href="{{ $proofUrl }}" target="_blank" rel="noopener" class="btn btn-outline-brand rounded-pill w-100 mt-2">
        <i class="fi-rs-eye mr-5"></i> Lihat Bukti Transfer
    </a>
</div>
