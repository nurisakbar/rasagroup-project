@extends($layout ?? 'layouts.admin')

@section('title', 'Edit Outlet')
@section('page-title', 'Edit Outlet')

@section('breadcrumb')
    <li><a href="{{ route(($routePrefix ?? 'admin.outlets') . '.index') }}">Outlet dan Subdist</a></li>
    <li class="active">Edit</li>
@endsection

@section('content')
<div class="row">
    <div class="col-md-6">
        <div class="box box-warning">
            <div class="box-header with-border">
                <h3 class="box-title">Form Edit {{ \App\Models\UserLevelChange::label($user->customerLevel()) }}</h3>
            </div>
            <form action="{{ route(($routePrefix ?? 'admin.outlets') . '.update', $user) }}" method="POST">
                @csrf
                @method('PUT')
                <div class="box-body">
                    @php
                        $recruiter = $user->salesPerson?->name ?? $user->referringDistributor?->name;
                    @endphp
                    <div class="form-group">
                        <label>Nama</label>
                        <input type="text" class="form-control" value="{{ $user->name }}" readonly>
                    </div>

                    <div class="form-group">
                        <label>Email</label>
                        <input type="text" class="form-control" value="{{ $user->email }}" readonly>
                    </div>

                    <div class="form-group">
                        <label>No. Telepon</label>
                        <input type="text" class="form-control" value="{{ $user->phone ?: '-' }}" readonly>
                    </div>

                    @if($canChooseHub ?? false)
                        @include('admin.outlets.partials.hub-field')
                    @else
                        <div class="form-group">
                            <label>Hub</label>
                            <input type="text" class="form-control" value="{{ $user->hub?->name ?? '-' }}" readonly>
                        </div>
                    @endif

                    <div class="form-group @error('sales_code') has-error @enderror">
                        <label for="sales_code">Sales / Distributor Perekrut</label>
                        <select class="form-control select2" style="width: 100%;" id="sales_code" name="sales_code">
                            <option value="">-- Tanpa Sales --</option>
                            @php $currentSalesCode = old('sales_code', $user->sales_code); @endphp
                            @foreach($salesList as $sales)
                                <option value="{{ $sales->sales_code }}" {{ (string) $currentSalesCode === (string) $sales->sales_code ? 'selected' : '' }}>
                                    {{ $sales->name }} ({{ $sales->sales_code }})
                                </option>
                            @endforeach
                            @if($user->sales_code && ! collect($salesList)->contains('sales_code', $user->sales_code))
                                <option value="{{ $user->sales_code }}" {{ (string) $currentSalesCode === (string) $user->sales_code ? 'selected' : '' }}>{{ $recruiter ?? 'Sales' }} ({{ $user->sales_code }})</option>
                            @endif
                        </select>
                        <span class="help-block">Mengganti sales otomatis memindahkan hub mengikuti hub sales baru, kecuali hub dipilih manual di atas.</span>
                        @error('sales_code') <span class="help-block">{{ $message }}</span> @enderror
                    </div>

                    <div class="form-group" style="padding: 10px; background: #fcf8e3; border: 1px solid #faebcc; border-radius: 4px;">
                        <div class="checkbox" style="margin: 0;">
                            <label>
                                <input type="hidden" name="is_reseller" value="0">
                                <input type="checkbox" name="is_reseller" value="1" id="is_reseller" {{ old('is_reseller', $user->is_reseller) ? 'checked' : '' }}>
                                <strong>Tandai sebagai Reseller</strong>
                            </label>
                        </div>
                        @if($user->reseller_marked_at)
                            <p class="help-block" style="margin-bottom: 0;">
                                Ditandai sejak {{ $user->reseller_marked_at->timezone(\App\Support\Wib::TZ)->format('d M Y H:i') }} WIB.
                            </p>
                        @endif
                    </div>

                </div>

                <div class="box-footer">
                    <a href="{{ route(($routePrefix ?? 'admin.outlets') . '.index', ['tab' => $user->customerLevel()]) }}" class="btn btn-default">Kembali</a>
                    <button type="submit" class="btn btn-warning pull-right">Perbarui User</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    $(document).ready(function() {
        $('.select2').select2({
            placeholder: "Pilih Sales",
            allowClear: true
        });
    });
</script>
@endpush
