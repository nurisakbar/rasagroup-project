{{--
    Pilih rekening distributor tujuan transfer (halaman checkout). Tanpa tombol salin:
    nomor rekening ditampilkan lengkap di halaman instruksi setelah pesanan dibuat.
    Variabel: $accounts (koleksi DistributorBankAccount).
--}}
@php
    $bankLogos = [
        'BCA' => 'bca.png', 'BNI' => 'bni.png', 'BRI' => 'bri.png', 'Mandiri' => 'mandiri.png',
        'BSI (Bank Syariah Indonesia)' => 'bsi.png', 'CIMB Niaga' => 'cimb.png', 'Danamon' => 'danamon.svg',
        'Maybank Indonesia' => 'maybank.png', 'Permata' => 'permata.png', 'Bank Sinarmas' => 'sinarmas.png',
    ];
    $selectedId = old('destination_account_id', $accounts->first()?->id);
@endphp
<div class="dba-list" role="radiogroup" aria-label="Pilih rekening tujuan transfer">
    @foreach($accounts as $account)
        @php
            $logo = $bankLogos[$account->bank_name] ?? null;
            $words = array_values(array_filter(preg_split('/[\s\/]+/', trim(preg_replace('/\(.*\)|^Bank\s+/i', '', $account->bank_name))), fn ($w) => preg_match('/[A-Za-z]/', $w)));
            $initials = strtoupper(count($words) >= 2 ? mb_substr($words[0], 0, 1) . mb_substr($words[1], 0, 1) : mb_substr($words[0] ?? 'BK', 0, 3));
            $last4 = substr($account->account_number, -4);
        @endphp
        <label class="dba-card dba-select">
            <input type="radio" name="destination_account_id" value="{{ $account->id }}" {{ (string) $selectedId === (string) $account->id ? 'checked' : '' }}>
            <span class="dba-radio"></span>
            <span class="dba-logo">
                @if($logo)
                    <img src="{{ asset('images/banks/' . $logo) }}" alt="{{ $account->bank_name }}">
                @else
                    <span>{{ $initials }}</span>
                @endif
            </span>
            <span class="dba-info">
                <span class="dba-bank d-block">{{ $account->bank_name }}</span>
                <span class="dba-name d-block">a.n. {{ $account->account_name }} · •••• {{ $last4 }}</span>
            </span>
        </label>
    @endforeach
</div>
@error('destination_account_id')<div class="text-danger font-sm mt-5">{{ $message }}</div>@enderror

@once
<style>
    .dba-select { cursor: pointer; position: relative; margin: 0; }
    .dba-select input { position: absolute; opacity: 0; pointer-events: none; }
    .dba-radio { flex: 0 0 20px; height: 20px; border-radius: 50%; border: 2px solid #D9C3B0; background: #fff; transition: all .2s; position: relative; }
    .dba-select input:checked ~ .dba-radio { border-color: #6A1B1B; }
    .dba-select input:checked ~ .dba-radio::after { content: ''; position: absolute; inset: 3px; border-radius: 50%; background: #6A1B1B; }
    .dba-select:has(input:checked) { border-color: #6A1B1B; box-shadow: 0 6px 16px rgba(106, 27, 27, 0.10); }
    .dba-select input:focus-visible ~ .dba-radio { outline: 2px solid #6A1B1B; outline-offset: 2px; }
</style>
@endonce
