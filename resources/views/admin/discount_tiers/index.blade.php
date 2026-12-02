@extends('layouts.admin')

@section('title', 'Potongan Harga & Diskon')
@section('page-title', 'Potongan Harga & Diskon')
@section('page-description', 'Daftar pengaturan diskon berdasarkan tipe customer')

@section('breadcrumb')
    <li><a href="{{ route('admin.dashboard') }}"><i class="fa fa-dashboard"></i> Dashboard</a></li>
    <li class="active">Potongan Harga</li>
@endsection

@section('content')
    <div class="box box-primary">
        <div class="box-header with-border">
            <h3 class="box-title"><i class="fa fa-percent"></i> Daftar Tipe Customer</h3>
        </div>
        <div class="box-body table-responsive">
            <table class="table table-bordered table-striped table-hover">
                <thead>
                    <tr>
                        <th style="width: 50px;" class="text-center">No</th>
                        <th style="width: 220px;">Tipe Customer</th>
                        <th>Keterangan</th>
                        <th style="width: 140px;" class="text-center">Tier Aktif</th>
                        <th style="width: 120px;" class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($customerTypes as $typeKey => $meta)
                        @php
                            $rows = $rulesByType[$typeKey] ?? collect();
                            $activeCount = $rows->where('is_active', true)->count();
                            $totalCount = $rows->count();
                        @endphp
                        <tr>
                            <td class="text-center">{{ $loop->iteration }}</td>
                            <td><strong>{{ $meta['label'] }}</strong></td>
                            <td>{{ $meta['description'] }}</td>
                            <td class="text-center">
                                @if($activeCount > 0)
                                    <span class="label label-success">{{ $activeCount }} / {{ $totalCount }} Tier Aktif</span>
                                @else
                                    <span class="label label-default">Belum ada tier aktif</span>
                                @endif
                            </td>
                            <td class="text-center">
                                <a href="{{ route('admin.discount-tiers.show', $typeKey) }}" class="btn btn-primary btn-xs">
                                    <i class="fa fa-eye"></i> Detail
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
