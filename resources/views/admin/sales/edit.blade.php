@extends('layouts.admin')

@section('title', 'Edit Sales')
@section('page-title', 'Edit Sales')
@section('page-description', 'Ubah data Sales')

@section('breadcrumb')
    <li><a href="{{ route('admin.sales.index') }}">Sales</a></li>
    <li class="active">Edit Sales</li>
@endsection

@section('content')
    <div class="row">
        <div class="col-md-6">
            <div class="box box-warning">
                <div class="box-header with-border">
                    <h3 class="box-title">Form Edit Sales</h3>
                </div>
                <!-- /.box-header -->
                <!-- form start -->
                <form role="form" action="{{ route('admin.sales.update', $sale) }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="box-body">
                        <div class="form-group @error('name') has-error @enderror">
                            <label for="name">Nama <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="name" name="name" value="{{ old('name', $sale->name) }}" required>
                            @error('name')
                                <span class="help-block">{{ $message }}</span>
                            @enderror
                        </div>
                        
                        <div class="form-group @error('sales_code') has-error @enderror">
                            <label for="sales_code">Code Sales</label>
                            <input type="text" class="form-control" id="sales_code" name="sales_code" value="{{ old('sales_code', $sale->sales_code) }}">
                            @error('sales_code')
                                <span class="help-block">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group @error('warehouse_id') has-error @enderror">
                            <label for="warehouse_id">Hub</label>
                            <select class="form-control" id="warehouse_id" name="warehouse_id">
                                <option value="">- Pilih Hub -</option>
                                @foreach($hubs as $hub)
                                    <option value="{{ $hub->id }}" {{ (string) old('warehouse_id', $sale->warehouse_id) === (string) $hub->id ? 'selected' : '' }}>{{ $hub->name }}</option>
                                @endforeach
                            </select>
                            <span class="help-block">Hub asal kode sales ini. Pilihan hanya hub dengan Gudang Order "outlet".</span>
                            @error('warehouse_id')
                                <span class="help-block">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group @error('zoho_salesperson_id') has-error @enderror">
                            <label for="zoho_salesperson_id">Salesperson Zoho</label>
                            <select class="form-control" id="zoho_salesperson_id" name="zoho_salesperson_id">
                                <option value="">- Belum dihubungkan -</option>
                                @foreach($zohoSalespersons as $zsp)
                                    @php($taken = $zohoTaken[$zsp['id']] ?? null)
                                    @php($sameName = mb_strtolower(trim($sale->name)) === mb_strtolower($zsp['name']))
                                    <option value="{{ $zsp['id'] }}" {{ (string) old('zoho_salesperson_id', $sale->zoho_salesperson_id) === $zsp['id'] ? 'selected' : '' }}>{{ $zsp['name'] }}{{ $sameName ? ' (nama sama)' : '' }}{{ $taken ? ' - dipakai: '.$taken : '' }}</option>
                                @endforeach
                                @if($sale->zoho_salesperson_id && ! collect($zohoSalespersons)->contains('id', $sale->zoho_salesperson_id))
                                    <option value="{{ $sale->zoho_salesperson_id }}" selected>ID {{ $sale->zoho_salesperson_id }} (tidak ada di daftar Zoho)</option>
                                @endif
                            </select>
                            <span class="help-block">Dikirim sebagai Salesperson di Sales Order dan Invoice Zoho. Kosong = tidak dikirim. <a href="{{ route('admin.sales.edit', ['sale' => $sale, 'refresh_zoho' => 1]) }}">Muat ulang daftar dari Zoho</a></span>
                            @if(session('zoho_error'))
                                <span class="help-block text-danger">{{ session('zoho_error') }}</span>
                            @endif
                        </div>

                        <div class="form-group @error('email') has-error @enderror">
                            <label for="email">Email <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" id="email" name="email" value="{{ old('email', $sale->email) }}" required>
                            @error('email')
                                <span class="help-block">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group @error('phone') has-error @enderror">
                            <label for="phone">Nomor Telepon / WhatsApp</label>
                            <input type="text" class="form-control" id="phone" name="phone" value="{{ old('phone', $sale->phone) }}" placeholder="Contoh: 081234567890">
                            @error('phone')
                                <span class="help-block">{{ $message }}</span>
                            @enderror
                        </div>
                        
                        <div class="form-group @error('password') has-error @enderror">
                            <label for="password">Password (Opsional)</label>
                            <input type="password" class="form-control" id="password" name="password" placeholder="Kosongkan jika tidak ingin mengubah password">
                            @error('password')
                                <span class="help-block">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="form-group">
                            <label for="password_confirmation">Konfirmasi Password</label>
                            <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" placeholder="Isi hanya jika Anda mengisi kolom Password">
                        </div>

                        <div class="form-group">
                            <div class="checkbox">
                                <label>
                                    <input type="checkbox" name="is_active" value="1" {{ old('is_active', $sale->is_active) ? 'checked' : '' }}>
                                    Status Aktif
                                </label>
                            </div>
                        </div>
                    </div>
                    <!-- /.box-body -->

                    <div class="box-footer">
                        <a href="{{ route('admin.sales.index') }}" class="btn btn-default">Batal</a>
                        <button type="submit" class="btn btn-warning pull-right">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
            <!-- /.box -->
        </div>
    </div>
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        $('.rupiah').on('keyup', function(e) {
            $(this).val(formatRupiah($(this).val()));
        });

        function formatRupiah(angka, prefix) {
            var number_string = angka.toString().replace(/[^,\d]/g, ''),
                split = number_string.split(','),
                sisa = split[0].length % 3,
                rupiah = split[0].substr(0, sisa),
                ribuan = split[0].substr(sisa).match(/\d{3}/gi);

            if (ribuan) {
                var separator = sisa ? '.' : '';
                rupiah += separator + ribuan.join('.');
            }

            rupiah = split[1] != undefined ? rupiah + ',' + split[1] : rupiah;
            return prefix == undefined ? rupiah : (rupiah ? prefix + rupiah : '');
        }
    });
</script>
@endpush
