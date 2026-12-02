@extends('layouts.admin')

@section('title', 'Potongan Harga & Diskon')
@section('page-title', 'Potongan Harga & Diskon')
@section('page-description', 'Pengaturan diskon dinamis per tipe customer (Reseller, Subdist, Outlet Distributor, dan Outlet Hub)')

@section('breadcrumb')
    <li><a href="{{ route('admin.dashboard') }}"><i class="fa fa-dashboard"></i> Dashboard</a></li>
    <li class="active">Potongan Harga</li>
@endsection

@push('styles')
<style>
    .discount-table th { vertical-align: middle !important; font-size: 12px; }
    .discount-table td { vertical-align: middle !important; }
    .discount-input { width: 88px; text-align: right; display: inline-block; }
    .carton-input { width: 80px; text-align: right; display: inline-block; }
    .range-badge { font-size: 11px; color: #666; display: block; margin-top: 2px; }
</style>
@endpush

@section('content')
    @if($errors->any())
        <div class="alert alert-danger alert-dismissible">
            <button type="button" class="close" data-dismiss="alert">&times;</button>
            <strong>Periksa kembali input Anda:</strong>
            <ul class="mb-0" style="margin-top: 5px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="callout callout-info">
        <h4 style="margin-top: 0;"><i class="fa fa-info-circle"></i> Cara Kerja Pengaturan Diskon</h4>
        <p style="margin-bottom: 0;">
            Sistem otomatis memilih tier dengan <strong>Min. Karton tertinggi</strong> yang memenuhi jumlah karton per grup kategori di keranjang.
            Isi <strong>Min. Karton = 0</strong> untuk diskon tanpa syarat MOQ. Diskon <strong>Outlet dari Distributor</strong> berlaku saat pembeli memakai kode sales milik Distributor, sedangkan <strong>Outlet Hub</strong> berlaku saat memakai kode sales Rasa / Hub.
        </p>
    </div>

    @foreach($customerTypes as $typeKey => $meta)
        @php
            $rows = $rulesByType[$typeKey] ?? collect();
            $activeRows = $rows->where('is_active', true)->values();
        @endphp
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">
                    <i class="fa fa-percent"></i> {{ $meta['label'] }}
                </h3>
                <div class="box-tools pull-right">
                    <button type="button" class="btn btn-primary btn-xs js-open-add-modal"
                            data-type="{{ $typeKey }}"
                            data-label="{{ $meta['label'] }}">
                        <i class="fa fa-plus"></i> Tambah Tier
                    </button>
                </div>
                <p class="text-muted" style="margin: 5px 0 0; font-size: 12px;">{{ $meta['description'] }}</p>
            </div>

            @if($rows->isEmpty())
                <div class="box-body text-center text-muted" style="padding: 25px;">
                    Belum ada aturan diskon untuk <strong>{{ $meta['label'] }}</strong>. Klik <strong>Tambah Tier</strong> untuk menambahkan.
                </div>
            @else
                <form method="POST" action="{{ route('admin.discount-tiers.bulk-update') }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="customer_type" value="{{ $typeKey }}">
                    <div class="box-body table-responsive">
                        <table class="table table-bordered table-striped discount-table">
                            <thead>
                                <tr>
                                    <th style="width: 150px;">Min. Karton</th>
                                    <th class="text-right">DRiPP<br><small>Syrup &amp; Sauce (%)</small></th>
                                    <th class="text-right">DRiPP<br><small>Pulp, Powder, Cocoa, Acc (%)</small></th>
                                    <th class="text-right">Multibev<br><small>Syrup (%)</small></th>
                                    <th class="text-right">Multibev<br><small>Powder &amp; Creamer (%)</small></th>
                                    <th class="text-center" style="width: 80px;">Aktif</th>
                                    <th class="text-center" style="width: 80px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rows as $row)
                                    @php
                                        $rangeLabel = '';
                                        if ($row->is_active) {
                                            $activeIdx = $activeRows->search(fn ($r) => $r->id === $row->id);
                                            $nextRow = ($activeIdx !== false && isset($activeRows[$activeIdx + 1])) ? $activeRows[$activeIdx + 1] : null;
                                            if ($row->min_cartons === 0 && ! $nextRow) {
                                                $rangeLabel = 'Tanpa MOQ (semua qty)';
                                            } elseif ($nextRow) {
                                                $max = max($row->min_cartons, $nextRow->min_cartons - 1);
                                                $rangeLabel = $row->min_cartons === $max
                                                    ? "{$row->min_cartons} karton"
                                                    : "{$row->min_cartons} – {$max} karton";
                                            } else {
                                                $rangeLabel = "≥ {$row->min_cartons} karton";
                                            }
                                        } else {
                                            $rangeLabel = 'Nonaktif';
                                        }
                                    @endphp
                                    <tr class="{{ $row->is_active ? '' : 'text-muted' }}">
                                        <td>
                                            <input type="number" min="0" step="1"
                                                   class="form-control input-sm carton-input"
                                                   name="rules[{{ $row->id }}][min_cartons]"
                                                   value="{{ $row->min_cartons }}" required>
                                            <span class="range-badge">{{ $rangeLabel }}</span>
                                        </td>
                                        <td class="text-right">
                                            <input type="number" min="0" max="100" step="0.01"
                                                   class="form-control input-sm discount-input"
                                                   name="rules[{{ $row->id }}][dripp_syrup_sauce_percent]"
                                                   value="{{ $row->dripp_syrup_sauce_percent }}" required>
                                        </td>
                                        <td class="text-right">
                                            <input type="number" min="0" max="100" step="0.01"
                                                   class="form-control input-sm discount-input"
                                                   name="rules[{{ $row->id }}][dripp_others_percent]"
                                                   value="{{ $row->dripp_others_percent }}" required>
                                        </td>
                                        <td class="text-right">
                                            <input type="number" min="0" max="100" step="0.01"
                                                   class="form-control input-sm discount-input"
                                                   name="rules[{{ $row->id }}][multibev_syrup_percent]"
                                                   value="{{ $row->multibev_syrup_percent }}" required>
                                        </td>
                                        <td class="text-right">
                                            <input type="number" min="0" max="100" step="0.01"
                                                   class="form-control input-sm discount-input"
                                                   name="rules[{{ $row->id }}][multibev_others_percent]"
                                                   value="{{ $row->multibev_others_percent }}" required>
                                        </td>
                                        <td class="text-center">
                                            <input type="checkbox" name="rules[{{ $row->id }}][is_active]" value="1" {{ $row->is_active ? 'checked' : '' }}>
                                        </td>
                                        <td class="text-center">
                                            <button type="submit" form="delete-rule-{{ $row->id }}" class="btn btn-danger btn-xs" title="Hapus tier">
                                                <i class="fa fa-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="box-footer text-right">
                        <button type="submit" class="btn btn-success btn-sm">
                            <i class="fa fa-save"></i> Simpan {{ $meta['label'] }}
                        </button>
                    </div>
                </form>

                @foreach($rows as $row)
                    <form method="POST" action="{{ route('admin.discount-tiers.destroy', $row) }}" id="delete-rule-{{ $row->id }}"
                          onsubmit="return confirm('Hapus tier min. {{ $row->min_cartons }} karton untuk {{ $meta['label'] }}?');">
                        @csrf
                        @method('DELETE')
                    </form>
                @endforeach
            @endif
        </div>
    @endforeach

    <!-- Modal Tambah Tier -->
    <div class="modal fade" id="addTierModal" tabindex="-1" role="dialog" aria-labelledby="addTierModalLabel">
        <div class="modal-dialog" role="document">
            <form method="POST" action="{{ route('admin.discount-tiers.store') }}" class="modal-content">
                @csrf
                <input type="hidden" name="customer_type" id="modal_customer_type" value="{{ old('customer_type') }}">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="addTierModalLabel"><i class="fa fa-plus"></i> Tambah Tier Diskon — <span id="modal_customer_label"></span></h4>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label for="modal_min_cartons">Minimal Karton (MOQ) <span class="text-danger">*</span></label>
                        <input type="number" min="0" step="1" class="form-control" id="modal_min_cartons" name="min_cartons" value="{{ old('min_cartons', 1) }}" required>
                        <p class="help-block">Isi 0 jika tanpa minimal karton (berlaku untuk semua qty).</p>
                    </div>
                    <div class="row">
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label>DRiPP Syrup &amp; Sauce (%) <span class="text-danger">*</span></label>
                                <input type="number" min="0" max="100" step="0.01" class="form-control" name="dripp_syrup_sauce_percent" value="{{ old('dripp_syrup_sauce_percent', 0) }}" required>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label>DRiPP Pulp, Powder, Cocoa, Acc (%) <span class="text-danger">*</span></label>
                                <input type="number" min="0" max="100" step="0.01" class="form-control" name="dripp_others_percent" value="{{ old('dripp_others_percent', 0) }}" required>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label>Multibev Syrup (%) <span class="text-danger">*</span></label>
                                <input type="number" min="0" max="100" step="0.01" class="form-control" name="multibev_syrup_percent" value="{{ old('multibev_syrup_percent', 0) }}" required>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label>Multibev Powder &amp; Creamer (%) <span class="text-danger">*</span></label>
                                <input type="number" min="0" max="100" step="0.01" class="form-control" name="multibev_others_percent" value="{{ old('multibev_others_percent', 0) }}" required>
                            </div>
                        </div>
                    </div>
                    <div class="checkbox">
                        <label>
                            <input type="checkbox" name="is_active" value="1" checked> Aktifkan tier ini
                        </label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> Simpan Tier</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    $(function () {
        $('.js-open-add-modal').on('click', function () {
            var type = $(this).data('type');
            var label = $(this).data('label');
            $('#modal_customer_type').val(type);
            $('#modal_customer_label').text(label);
            $('#addTierModal').modal('show');
        });
    });
</script>
@endpush
