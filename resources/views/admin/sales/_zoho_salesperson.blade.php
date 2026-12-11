                        <div class="form-group @error('zoho_salesperson_id') has-error @enderror">
                            <label for="zoho_salesperson_id">Salesperson Zoho</label>
                            <select class="form-control" id="zoho_salesperson_id" name="zoho_salesperson_id">
                                <option></option>
                                @foreach($zohoSalespersons as $zsp)
                                    @php($taken = $zohoTaken[$zsp['id']] ?? null)
                                    @php($sameName = mb_strtolower(trim($sale->name ?? '')) === mb_strtolower($zsp['name']))
                                    <option value="{{ $zsp['id'] }}" {{ (string) old('zoho_salesperson_id', ($sale->zoho_salesperson_id ?? null)) === $zsp['id'] ? 'selected' : '' }}>{{ $zsp['name'] }}{{ $sameName ? ' (nama sama)' : '' }}{{ $taken ? ' - dipakai: '.$taken : '' }}</option>
                                @endforeach
                                @if(($sale->zoho_salesperson_id ?? null) && ! collect($zohoSalespersons)->contains('id', ($sale->zoho_salesperson_id ?? null)))
                                    <option value="{{ ($sale->zoho_salesperson_id ?? null) }}" selected>ID {{ ($sale->zoho_salesperson_id ?? null) }} (tidak ada di daftar Zoho)</option>
                                @endif
                            </select>
                            <span class="help-block">Dikirim sebagai Salesperson di Sales Order dan Invoice Zoho. Kosong = tidak dikirim. <a href="{{ $sale ? route('admin.sales.edit', ['sale' => $sale, 'refresh_zoho' => 1]) : route('admin.sales.create', ['refresh_zoho' => 1]) }}">Muat ulang daftar dari Zoho</a></span>
                            @if(session('zoho_error'))
                                <span class="help-block text-danger">{{ session('zoho_error') }}</span>
                            @endif
                        </div>

@push('scripts')
<script>
    $(function () {
        $('#zoho_salesperson_id').select2({
            theme: 'bootstrap',
            width: '100%',
            placeholder: '- Belum dihubungkan -',
            allowClear: true
        });
    });
</script>
@endpush
