@extends('layouts.admin')

@section('title', 'Setting Diskon — ' . $meta['label'])
@section('page-title', 'Setting Diskon: ' . $meta['label'])
@section('page-description', $meta['description'])

@section('breadcrumb')
    <li><a href="{{ route('admin.dashboard') }}"><i class="fa fa-dashboard"></i> Dashboard</a></li>
    <li><a href="{{ route('admin.discount-tiers.index') }}">Potongan Harga</a></li>
    <li class="active">{{ $meta['label'] }}</li>
@endsection

@push('styles')
<style>
    .discount-table th { vertical-align: middle !important; font-size: 12px; }
    .discount-table td { vertical-align: middle !important; }
    .discount-input { width: 88px; text-align: right; display: inline-block; }
    .carton-input { width: 86px; text-align: right; display: inline-block; }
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

    <div class="box box-primary">
        <div class="box-header with-border">
            <h3 class="box-title"><i class="fa fa-sliders"></i> Aturan Diskon {{ $meta['label'] }}</h3>
            <div class="box-tools pull-right">
                <a href="{{ route('admin.discount-tiers.index') }}" class="btn btn-default btn-xs">
                    <i class="fa fa-arrow-left"></i> Kembali
                </a>
                <button type="button" class="btn btn-primary btn-xs" data-toggle="modal" data-target="#addTierModal">
                    <i class="fa fa-plus"></i> Tambah Tier
                </button>
            </div>
        </div>

        @if($rows->isEmpty())
            <div class="box-body text-center text-muted" style="padding: 30px;">
                Belum ada aturan diskon untuk <strong>{{ $meta['label'] }}</strong>. Klik <strong>Tambah Tier</strong> untuk menambahkan.
            </div>
        @else
            <form method="POST" action="{{ route('admin.discount-tiers.bulk-update') }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="customer_type" value="{{ $typeKey }}">
                <div class="box-body table-responsive">
                    <p class="text-muted" style="font-size: 12px; margin-bottom: 12px;">
                        Isi <strong>Min. Karton</strong> dan <strong>Max. Karton</strong> untuk setiap tier. Kosongkan <strong>Max. Karton</strong> jika tanpa batas atas (mis. <code>≥ 19 karton</code> atau <code>≥ 51 karton</code>). Isi <strong>Min = 0</strong> &amp; <strong>Max kosong</strong> jika tanpa syarat MOQ.
                    </p>
                    <table class="table table-bordered table-striped discount-table">
                        <thead>
                            <tr>
                                <th style="width: 110px;">Min. Karton</th>
                                <th style="width: 125px;">Max. Karton<br><small>(kosong = ∞)</small></th>
                                <th class="text-right">DRiPP<br><small>Syrup &amp; Sauce (%)</small></th>
                                <th class="text-right">DRiPP<br><small>Pulp, Powder, Cocoa, Acc (%)</small></th>
                                <th class="text-right">Multibev<br><small>Syrup (%)</small></th>
                                <th class="text-right">Multibev<br><small>Powder &amp; Creamer (%)</small></th>
                                <th class="text-center" style="width: 75px;">Aktif</th>
                                <th class="text-center" style="width: 75px;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $row)
                                @php
                                    if (! $row->is_active) {
                                        $rangeLabel = 'Nonaktif';
                                    } elseif ($row->min_cartons === 0 && $row->max_cartons === null) {
                                        $rangeLabel = 'Tanpa MOQ';
                                    } elseif ($row->max_cartons === null) {
                                        $rangeLabel = "≥ {$row->min_cartons} karton";
                                    } elseif ($row->min_cartons === $row->max_cartons) {
                                        $rangeLabel = "{$row->min_cartons} karton";
                                    } else {
                                        $rangeLabel = "{$row->min_cartons} – {$row->max_cartons} karton";
                                    }
                                @endphp
                                <tr class="{{ $row->is_active ? '' : 'text-muted' }}">
                                    <td>
                                        <input type="number" min="0" step="1"
                                               class="form-control input-sm carton-input"
                                               name="rules[{{ $row->id }}][min_cartons]"
                                               value="{{ old("rules.{$row->id}.min_cartons", $row->min_cartons) }}" required>
                                    </td>
                                    <td>
                                        <input type="number" min="0" step="1"
                                               class="form-control input-sm carton-input"
                                               name="rules[{{ $row->id }}][max_cartons]"
                                               placeholder="Tanpa batas"
                                               value="{{ old("rules.{$row->id}.max_cartons", $row->max_cartons) }}">
                                        <span class="range-badge">{{ $rangeLabel }}</span>
                                    </td>
                                    <td class="text-right">
                                        <input type="number" min="0" max="100" step="0.01"
                                               class="form-control input-sm discount-input"
                                               name="rules[{{ $row->id }}][dripp_syrup_sauce_percent]"
                                               value="{{ old("rules.{$row->id}.dripp_syrup_sauce_percent", $row->dripp_syrup_sauce_percent) }}" required>
                                    </td>
                                    <td class="text-right">
                                        <input type="number" min="0" max="100" step="0.01"
                                               class="form-control input-sm discount-input"
                                               name="rules[{{ $row->id }}][dripp_others_percent]"
                                               value="{{ old("rules.{$row->id}.dripp_others_percent", $row->dripp_others_percent) }}" required>
                                    </td>
                                    <td class="text-right">
                                        <input type="number" min="0" max="100" step="0.01"
                                               class="form-control input-sm discount-input"
                                               name="rules[{{ $row->id }}][multibev_syrup_percent]"
                                               value="{{ old("rules.{$row->id}.multibev_syrup_percent", $row->multibev_syrup_percent) }}" required>
                                    </td>
                                    <td class="text-right">
                                        <input type="number" min="0" max="100" step="0.01"
                                               class="form-control input-sm discount-input"
                                               name="rules[{{ $row->id }}][multibev_others_percent]"
                                               value="{{ old("rules.{$row->id}.multibev_others_percent", $row->multibev_others_percent) }}" required>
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
                <div class="box-footer">
                    <a href="{{ route('admin.discount-tiers.index') }}" class="btn btn-default btn-sm">
                        <i class="fa fa-arrow-left"></i> Kembali ke Daftar
                    </a>
                    <button type="submit" class="btn btn-success btn-sm pull-right">
                        <i class="fa fa-save"></i> Simpan Perubahan
                    </button>
                </div>
            </form>

            @foreach($rows as $row)
                <form method="POST" action="{{ route('admin.discount-tiers.destroy', $row) }}" id="delete-rule-{{ $row->id }}"
                      onsubmit="return confirm('Hapus tier {{ $row->min_cartons }}{{ $row->max_cartons !== null ? '–'.$row->max_cartons : '+' }} karton untuk {{ $meta['label'] }}?');">
                    @csrf
                    @method('DELETE')
                </form>
            @endforeach
        @endif
    </div>

    <!-- Modal Tambah Tier -->
    <div class="modal fade" id="addTierModal" tabindex="-1" role="dialog" aria-labelledby="addTierModalLabel">
        <div class="modal-dialog" role="document">
            <form method="POST" action="{{ route('admin.discount-tiers.store') }}" class="modal-content">
                @csrf
                <input type="hidden" name="customer_type" value="{{ $typeKey }}">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="addTierModalLabel"><i class="fa fa-plus"></i> Tambah Tier Diskon — {{ $meta['label'] }}</h4>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label for="modal_min_cartons">Minimal Karton <span class="text-danger">*</span></label>
                                <input type="number" min="0" step="1" class="form-control" id="modal_min_cartons" name="min_cartons" value="{{ old('min_cartons', 1) }}" required>
                                <p class="help-block">Isi 0 jika tanpa MOQ.</p>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label for="modal_max_cartons">Maksimal Karton</label>
                                <input type="number" min="0" step="1" class="form-control" id="modal_max_cartons" name="max_cartons" placeholder="Kosongkan jika tanpa batas" value="{{ old('max_cartons') }}">
                                <p class="help-block">Kosongkan untuk tanpa batas atas.</p>
                            </div>
                        </div>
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
