@php
    /** @var \App\Models\Order $order */
    $lalamove = app(\App\Services\LalamoveOrderService::class);
    $llState = $lalamove->cancelState($order);
    $llTracking = is_array($order->lalamove_tracking) ? $order->lalamove_tracking : [];
    $llDriver = $llTracking['driver'] ?? null;
    $llStops = $llTracking['stops'] ?? [];
    $llEvents = array_reverse($llTracking['events'] ?? []);
    $llPrefix = $routePrefix ?? 'admin';
@endphp
<div class="well well-sm" style="background-color: #fffaf0; border-left: 3px solid #f39c12; margin-bottom: 0;">
    <h4 style="margin-top:0; font-size: 16px;"><i class="fa fa-motorcycle"></i> Lalamove</h4>

    <p style="margin-bottom: 8px;">
        Status booking: <span class="label label-info">{{ strtoupper(str_replace('_', ' ', (string) ($order->ekspedisiku_booking_status ?: '-'))) }}</span>
        @if(!empty($llTracking['share_link']))
            &nbsp;<a href="{{ $llTracking['share_link'] }}" target="_blank" class="btn btn-warning btn-xs"><i class="fa fa-external-link"></i> Lacak di Lalamove</a>
        @endif
    </p>

    @if($llDriver)
        <p style="margin-bottom: 8px;">
            <i class="fa fa-user"></i> Driver: <strong>{{ $llDriver['name'] ?? '-' }}</strong>
            @if(!empty($llDriver['phone'])) &middot; {{ $llDriver['phone'] }} @endif
            @if(!empty($llDriver['plate_number'])) &middot; <code>{{ $llDriver['plate_number'] }}</code> @endif
        </p>
    @endif

    <h5 style="margin: 10px 0 5px;"><strong>Status per Stop &amp; Bukti Pengiriman (POD)</strong></h5>
    @if(count($llStops) > 0)
        <table class="table table-condensed table-bordered" style="background:#fff; margin-bottom: 8px;">
            <thead><tr><th width="30">#</th><th>Stop</th><th width="110">Status</th><th width="150">Waktu</th><th width="90">POD</th></tr></thead>
            <tbody>
            @foreach($llStops as $i => $stop)
                <tr>
                    <td>{{ $i === 0 ? 'Pickup' : 'Drop '.$i }}</td>
                    <td><strong>{{ $stop['name'] ?? '-' }}</strong><br><small class="text-muted">{{ $stop['address'] ?? '' }}</small></td>
                    <td>{{ $stop['status'] ?? '-' }}</td>
                    <td>{{ !empty($stop['delivered_at']) ? \Carbon\Carbon::parse($stop['delivered_at'])->timezone('Asia/Jakarta')->format('d-m-Y H:i') . ' WIB' : '-' }}</td>
                    <td>
                        @if(!empty($stop['pod_image']))
                            <a href="{{ $stop['pod_image'] }}" target="_blank"><img src="{{ $stop['pod_image'] }}" alt="POD" style="max-width: 70px; max-height: 70px;"></a>
                        @else
                            <span class="text-muted">-</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @else
        <p class="text-muted" style="margin-bottom: 8px;">Belum ada data stop. Klik "Perbarui Detail" setelah order diambil/terkirim.</p>
    @endif

    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
        @if($order->ekspedisiku_shipment_id || $order->tracking_number)
            <form action="{{ route($llPrefix.'.orders.lalamove-sync', $order) }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-default btn-sm"><i class="fa fa-refresh"></i> Perbarui Detail (POD)</button>
            </form>
        @endif

        @if($llState['allowed'])
            <form action="{{ route($llPrefix.'.orders.lalamove-cancel', $order) }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-danger btn-sm"
                    onclick="return confirm('{{ $llState['phase'] === 'after_match' ? 'Driver sudah ter-match. Batalkan order Lalamove (batas '.\App\Services\LalamoveOrderService::CANCEL_WINDOW_MINUTES.' menit)?' : 'Batalkan order Lalamove sebelum driver ter-match?' }}')">
                    <i class="fa fa-ban"></i> Batalkan Order Lalamove
                </button>
            </form>
            @if($llState['phase'] === 'after_match' && $llState['deadline'])
                <small class="text-warning"><i class="fa fa-clock-o"></i> Batas pembatalan gratis: {{ $llState['deadline']->timezone('Asia/Jakarta')->format('H:i:s') }} WIB</small>
            @elseif($llState['phase'] === 'before_match')
                <small class="text-muted">Driver belum ter-match.</small>
            @endif
        @elseif(!empty($llState['reason']))
            <small class="text-muted"><i class="fa fa-info-circle"></i> {{ $llState['reason'] }}</small>
        @endif
    </div>

    @if(count($llEvents) > 0)
        <details style="margin-top: 10px;">
            <summary><small>Riwayat event webhook ({{ count($llEvents) }})</small></summary>
            <ul style="margin: 5px 0 0 15px; padding: 0; font-size: 12px;">
                @foreach(array_slice($llEvents, 0, 15) as $ev)
                    <li>{{ \Carbon\Carbon::parse($ev['at'])->timezone('Asia/Jakarta')->format('d-m H:i:s') }} &middot; {{ $ev['event'] ?? '-' }} @if(!empty($ev['status']))<strong>{{ $ev['status'] }}</strong>@endif</li>
                @endforeach
            </ul>
        </details>
    @endif
</div>
