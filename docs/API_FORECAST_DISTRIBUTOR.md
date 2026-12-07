# API Forecast Distributor

Membaca forecast kebutuhan distributor per produk per bulan (satuan botol/pcs). Hanya baca.

## Endpoint

`GET https://dev.rasaconnect.com/api/v1/forecast/distributors`

## Header

| Header | Isi |
|---|---|
| `X-API-KEY` | Kunci API, diberikan oleh admin RasaConnect |
| `Accept` | `application/json` |

## Parameter (semua opsional)

| Parameter | Keterangan |
|---|---|
| `year` | Tahun forecast. Default: tahun berjalan (WIB) |
| `distributor_id` | UUID distributor |
| `distributor_code` | Kode distributor, mis. `DST00014` |
| `page` | Halaman, default 1 |
| `per_page` | Baris per halaman, default 100, maksimal 500 |

Tanpa filter distributor, semua distributor dikembalikan.

## Contoh

```bash
curl -H "X-API-KEY: <KUNCI>" -H "Accept: application/json" \
  "https://dev.rasaconnect.com/api/v1/forecast/distributors?year=2027&distributor_code=DST00014"
```

## Respons

```json
{
  "year": 2027,
  "totals": { "months": { "m01": 120, "m02": 100, "...": 0, "m12": 0 }, "total": 220 },
  "data": [
    {
      "distributor": { "id": "uuid", "code": "DST00014", "qad_customer_code": "ZH00001", "name": "Nama Distributor" },
      "product": { "id": "uuid", "item_number": "FMB010-MD03", "description": "Nama produk", "brand": "Brand" },
      "months": { "m01": 120, "m02": 100, "...": 0, "m12": 0 },
      "total": 220,
      "updated_at": "2026-12-07T03:00:00+00:00"
    }
  ],
  "meta": { "current_page": 1, "per_page": 100, "total_rows": 1, "last_page": 1 }
}
```

`totals` dihitung dari seluruh baris sesuai filter, bukan hanya halaman yang ditampilkan.

## Kode galat

| Kode | Arti |
|---|---|
| 401 | Header `X-API-KEY` tidak dikirim |
| 403 | Kunci salah |
| 422 | Parameter tidak valid |
| 429 | Lebih dari 60 permintaan per menit |
| 503 | Kunci belum dikonfigurasi di server |
