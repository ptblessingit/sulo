@php $rp = fn ($v) => number_format((int) $v, 0, ',', '.'); $aktif = $invoices->reject->batal(); @endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<title>Rekap invoice {{ $judul }}</title>
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;600;700&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
<style>
@page { size: A4 portrait; margin: 14mm 12mm; }
body { margin: 0; font-family: "IBM Plex Sans", system-ui, sans-serif; color: #1E2A31; font-size: 10pt; }
.alat { display: flex; justify-content: center; padding: 12px; border-bottom: 1px solid #E2E9ED; }
.alat button { font: inherit; font-size: 14px; font-weight: 600; min-height: 42px; padding: 0 18px; border-radius: 12px; border: 0; background: #0F5163; color: #fff; cursor: pointer; }
main { max-width: 186mm; margin: 0 auto; padding: 8mm 0; }
h1 { margin: 0; font-size: 16pt; } .redup { color: #56656E; } .mono { font-family: "IBM Plex Mono", monospace; }
table { width: 100%; border-collapse: collapse; margin-top: 6mm; }
th, td { padding: 2.4mm 2mm; border-bottom: .3mm solid #E2E9ED; text-align: left; vertical-align: top; }
thead th { background: #F3F7F9; font-size: 8.5pt; color: #56656E; }
.k { text-align: right; white-space: nowrap; } tfoot td, tfoot th { font-weight: 700; border-top: .5mm solid #1E2A31; border-bottom: 0; }
.ttd { display: flex; justify-content: space-between; margin-top: 14mm; } .ttd div { text-align: center; min-width: 60mm; } .ttd .garis { margin-top: 20mm; border-top: .3mm solid #1E2A31; padding-top: 1mm; }
@media print { .alat { display: none; } main { padding: 0; } }
</style>
</head>
<body>
<div class="alat"><button type="button" onclick="window.print()">Cetak rekap (A4)</button></div>
<main>
    <span class="redup">{{ $set->nama_perusahaan ?: 'PT SULO' }} · Rekap invoice terbitan</span>
    <h1>{{ $judul }}</h1>
    <span class="redup">{{ $aktif->count() }} dokumen aktif · dicetak {{ now()->timezone('Asia/Makassar')->translatedFormat('d F Y H.i') }} WITA</span>
    <table>
        <thead><tr><th style="width:5%">No</th><th style="width:21%">Nomor</th><th style="width:30%">Penerima</th><th style="width:16%">Edisi</th><th class="k" style="width:7%">Eks</th><th class="k" style="width:12%">Total</th><th style="width:9%">Status</th></tr></thead>
        <tbody>
        @foreach ($invoices as $i => $inv)
            <tr @if ($inv->batal()) style="color:#8A959C;text-decoration:line-through" @endif>
                <td>{{ $i + 1 }}</td><td class="mono" style="font-size:8.5pt">{{ $inv->nomor }}</td><td>{{ $inv->penerima_nama }}</td>
                <td class="mono" style="font-size:8.5pt">{{ $inv->baris->pluck('kode_edisi')->implode(', ') }}</td>
                <td class="k">{{ $inv->kredit() ? '−' : '' }}{{ $rp($inv->baris->sum('jumlah')) }}</td><td class="k">{{ $inv->kredit() ? '−' : '' }}{{ $rp($inv->total) }}</td><td>{{ $inv->statusBayar() }}</td>
            </tr>
        @endforeach
        </tbody>
        @php $tanda = fn ($v) => $v->kredit() ? -1 : 1; @endphp
        <tfoot><tr><th colspan="4">Jumlah bersih (tanpa yang dibatalkan, setelah nota kredit)</th><td class="k">{{ $rp($aktif->sum(fn ($v) => $tanda($v) * $v->baris->sum('jumlah'))) }}</td><td class="k">{{ $rp($aktif->sum(fn ($v) => $tanda($v) * $v->total)) }}</td><td></td></tr>
        <tr><th colspan="5" style="border-top:0;font-weight:400">Sudah dibayar</th><td class="k" style="border-top:0;font-weight:400">{{ $rp($aktif->sum('dibayar')) }}</td><td style="border-top:0"></td></tr></tfoot>
    </table>
    <div class="ttd"><div>Diserahkan oleh,<div class="garis">{{ $set->penanda_tangan_invoice ?: ' ' }}</div>{{ $set->nama_perusahaan ?: 'PT SULO' }}</div><div>Diterima oleh,<div class="garis">&nbsp;</div>{{ $judul }}</div></div>
</main>
</body>
</html>
