@extends('layouts.shop')

@section('title', 'Riwayat Stok')

@section('content')
<div class="page-header breadcrumb-wrap">
    <div class="container">
        <div class="breadcrumb">
            <a href="{{ route('home') }}" rel="nofollow"><i class="fi-rs-home mr-5"></i>Beranda</a>
            <span></span> <a href="{{ route('buyer.dashboard') }}">Akun Saya</a>
            <span></span> <a href="{{ route('distributor.stock.index', ['warehouse_id' => $warehouse->id]) }}">Kelola Stock</a>
            <span></span> Riwayat Stok
        </div>
    </div>
</div>

<div class="container mb-80 mt-50">
    <div class="row">
        <div class="col-lg-4">
            @include('buyer.partials.sidebar')
        </div>
        <div class="col-lg-8">
            <div class="tab-content account dashboard-content pl-50">
                <div class="tab-pane fade show active" role="tabpanel">
                    <div class="card border-0 shadow-sm border-radius-10">
                        <div class="card-header bg-white border-bottom p-4">
                            <a href="{{ route('distributor.stock.index', ['warehouse_id' => $warehouse->id]) }}" class="text-brand font-sm fw-bold mb-10 d-inline-block"><i class="fi-rs-arrow-left mr-5"></i> Kembali ke Kelola Stock</a>
                            <h3 class="mb-0">Riwayat Stok</h3>
                            <p class="text-muted font-sm mb-0">
                                Semua perubahan stok di <strong>{{ $warehouse->name }}</strong>: penyesuaian manual, penambahan dari pembelian yang sudah selesai, POS, dan order subdist.
                                @if($product)
                                    <br>Produk: <strong>{{ $product->code }}</strong> {{ $product->display_name }}
                                    <a href="{{ route('distributor.stock.histories', ['warehouse_id' => $warehouse->id]) }}" class="ms-2">(tampilkan semua produk)</a>
                                @endif
                            </p>
                            @if($warehouses->count() > 1)
                                <form method="GET" action="{{ route('distributor.stock.histories') }}" class="mt-2">
                                    <select name="warehouse_id" class="form-select form-select-sm" style="max-width: 280px; border-radius: 10px;" onchange="this.form.submit()">
                                        @foreach($warehouses as $wh)
                                            <option value="{{ $wh->id }}" {{ $wh->id === $warehouse->id ? 'selected' : '' }}>{{ $wh->name }}</option>
                                        @endforeach
                                    </select>
                                </form>
                            @endif
                        </div>
                        <div class="card-body p-4">
                            <div class="mb-3">
                                <input type="search" id="history-search" class="form-control" placeholder="Cari produk, keterangan, atau nomor order..." autocomplete="off">
                            </div>
                            <div class="table-responsive">
                                <table id="history-table" class="table table-clean font-sm w-100">
                                    <thead>
                                        <tr class="main-heading">
                                            <th>Waktu</th>
                                            <th>Produk</th>
                                            <th>Perubahan Stok</th>
                                            <th>Keterangan</th>
                                            <th>Oleh</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    var debounce;
    var table = $('#history-table').DataTable({
        processing: true,
        serverSide: true,
        searching: true,
        ajax: {
            url: "{{ route('distributor.stock.histories') }}",
            data: function (d) {
                d.warehouse_id = "{{ $warehouse->id }}";
                @if($product) d.product_id = "{{ $product->id }}"; @endif
            }
        },
        columns: [
            { data: 'waktu', name: 'created_at', orderable: false },
            { data: 'produk', name: 'product_id', orderable: false },
            { data: 'perubahan', name: 'stock_after', orderable: false },
            { data: 'keterangan', name: 'notes', orderable: false },
            { data: 'oleh', name: 'user_id', orderable: false }
        ],
        order: [],
        pageLength: 25,
        dom: 'rtip',
        language: {
            processing: '<div class="spinner-border spinner-border-sm text-brand" role="status"></div>',
            info: "Menampilkan _START_ - _END_ dari _TOTAL_",
            emptyTable: "Belum ada riwayat perubahan stok",
            zeroRecords: "Tidak ada data yang cocok",
            paginate: { previous: '<i class="fi-rs-angle-left"></i>', next: '<i class="fi-rs-angle-right"></i>' }
        }
    });
    $('#history-search').on('keyup input', function () {
        var val = $(this).val();
        clearTimeout(debounce);
        debounce = setTimeout(function () { table.search(val).draw(); }, 280);
    });
});
</script>
@endpush
