@php
    $rp = fn ($v) => 'Rp '.number_format((int) $v, 0, ',', '.');
    $rek = array_values(array_filter(preg_split('/\R/', (string) $set->rekening_bank) ?: []));
    $alamat = trim((string) $set->alamat_perusahaan);
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>{{ $invoices->count() === 1 ? $invoices->first()->nomor : 'Invoice '.$judul }}</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;600;700&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
<style>
@page { size: A5 portrait; margin: 0; }
* { box-sizing: border-box; }
body { margin: 0; background: #E9EFF2; font-family: "IBM Plex Sans", system-ui, sans-serif; color: #1E2A31; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.alat { position: sticky; top: 0; display: flex; gap: 10px; justify-content: center; padding: 12px; background: rgba(255,255,255,.85); backdrop-filter: blur(8px); border-bottom: 1px solid #E2E9ED; }
.alat button, .alat a { font: inherit; font-size: 14px; font-weight: 600; min-height: 42px; padding: 0 18px; border-radius: 12px; border: 1px solid #D6E0E5; background: #fff; color: #0F5163; text-decoration: none; display: inline-flex; align-items: center; cursor: pointer; }
.alat .utama { background: #0F5163; color: #fff; border: 0; }
.hal { width: 148mm; height: 210mm; margin: 16px auto; background: #fff; padding: 10mm 10mm 8mm; position: relative; display: flex; flex-direction: column; gap: 5mm; overflow: hidden; box-shadow: 0 10px 30px rgba(20,60,80,.12); page-break-after: always; break-after: page; }
.hal::before { content: ""; position: absolute; left: 0; top: 0; right: 0; height: 2mm; background: linear-gradient(90deg, #11566A, #3B9DB0); }
.kop { display: flex; justify-content: space-between; gap: 4mm; }
.kop-kiri { display: flex; gap: 3mm; align-items: center; }
.kop img { width: 13mm; height: 13mm; object-fit: contain; }
.kop strong { font-size: 13pt; letter-spacing: .06em; display: block; }
.kop small { display: block; font-size: 8pt; color: #56656E; line-height: 1.35; max-width: 70mm; white-space: pre-line; }
.judul { text-align: right; }
.judul b { display: block; font-size: 17pt; letter-spacing: .12em; color: #0F5163; }
.mono { font-family: "IBM Plex Mono", monospace; }
.judul .mono { font-size: 9.5pt; font-weight: 600; }
.batal { color: #A4362C; font-weight: 700; font-size: 9pt; }
.kepada { display: grid; grid-template-columns: 1.45fr 1fr; gap: 4mm; padding: 4mm; border-radius: 3mm; background: #F3F7F9; font-size: 9pt; }
.lbl { font-size: 7pt; font-weight: 600; letter-spacing: .08em; color: #56656E; display: block; }
.kepada strong { font-size: 11pt; display: block; margin: .5mm 0; }
.redup { color: #56656E; }
table { width: 100%; border-collapse: collapse; font-size: 9pt; }
th, td { padding: 2.2mm 2.5mm; text-align: left; border-bottom: .3mm solid #E2E9ED; vertical-align: top; }
thead th { background: #F3F7F9; font-size: 7.5pt; font-weight: 600; color: #56656E; }
.k { text-align: right; white-space: nowrap; }
tfoot th, tfoot td { border-bottom: 0; font-weight: 700; }
tfoot .total { font-size: 12pt; color: #0F5163; }
.terbilang { margin: -2mm 0 0; font-size: 8.5pt; color: #56656E; font-style: italic; }
.bawah { display: grid; grid-template-columns: 1.3fr 1fr; gap: 4mm; align-items: start; font-size: 9pt; }
.bayar { padding: 3mm 3.5mm; border: .3mm solid #E2E9ED; border-radius: 3mm; display: flex; flex-direction: column; gap: .8mm; }
.ttd { text-align: center; display: flex; flex-direction: column; align-items: center; gap: 1mm; }
.ttd .garis { margin-top: 14mm; border-top: .3mm solid #1E2A31; padding-top: 1mm; min-width: 40mm; font-weight: 600; }
.terbilang-baris { display: flex; justify-content: space-between; align-items: center; gap: 4mm; margin-top: -2mm; }
.terbilang-baris .terbilang { margin: 0; }
.lunas { flex: 0 0 auto; transform: rotate(-8deg); border: .8mm solid #17694F; color: #17694F; font-weight: 700; font-size: 16pt; letter-spacing: .12em; padding: 1mm 4mm; border-radius: 2mm; opacity: .8; }
.kaki { margin-top: auto; display: flex; justify-content: space-between; gap: 4mm; padding-top: 2.5mm; border-top: .3mm dashed #C3CED4; font-size: 7.5pt; color: #56656E; }
@media print { body { background: #fff; } .alat { display: none; } .hal { margin: 0; box-shadow: none; } }
</style>
</head>
<body>
@unless ($publik ?? false)
<div class="alat"><button type="button" class="utama" onclick="window.print()">Cetak A5</button>@if ($urlDot ?? null)<a href="{{ $urlDot }}">Versi dot matrix</a>@endif</div>
@endunless
@foreach ($invoices as $inv)
<section class="hal" aria-label="Invoice {{ $inv->nomor }}">
    <div class="kop">
        <div class="kop-kiri">
            @if ($set->logo)<img src="{{ asset('storage/'.$set->logo) }}" alt="">@endif
            <div><strong>{{ $set->nama_perusahaan ?: 'PT SULO' }}</strong><small>{{ $alamat }}@if ($set->telepon_perusahaan){{ $alamat ? "\n" : '' }}Telp. {{ $set->telepon_perusahaan }}@endif</small></div>
        </div>
        <div class="judul"><b>{{ $inv->judul() }}</b><span class="mono">{{ $inv->nomor }}</span>@if ($inv->batal())<span class="batal" style="display:block">DIBATALKAN</span>@endif</div>
    </div>
    <div class="kepada">
        <div><span class="lbl">KEPADA</span><strong>Majelis {{ $inv->penerima_nama }}</strong>
            <span class="redup">{{ $inv->klasis_nama }}@if ($inv->wilayah_nama) · {{ $inv->wilayah_nama }}@endif</span><br>
            @if ($inv->kelas_harga)<span class="redup">Kelas harga: <b style="color:#1E2A31">{{ $inv->kelas_harga === 'CITY' ? 'Kota' : 'Desa' }}</b></span>@endif</div>
        <div><span class="lbl">TANGGAL</span>{{ $inv->tanggal->translatedFormat('d F Y') }}
            @if ($inv->kredit())<span class="lbl" style="margin-top:2mm">MENGURANGI INVOICE</span><span class="mono">{{ $inv->asal?->nomor }}</span>@endif
            @if ($inv->jatuh_tempo)<span class="lbl" style="margin-top:2mm">JATUH TEMPO</span>{{ $inv->jatuh_tempo->translatedFormat('d F Y') }}@endif</div>
    </div>
    <table>
        <thead><tr><th style="width:48%">Terbitan</th><th class="k" style="width:10%">Eks</th><th class="k" style="width:20%">Harga</th><th class="k" style="width:22%">Subtotal</th></tr></thead>
        <tbody>
        @foreach ($inv->baris as $b)
            <tr><td><b style="font-weight:600">{{ $b->nama_terbitan }}</b><br><span class="mono redup" style="font-size:7.5pt">{{ $b->kode_edisi }}</span></td>
                <td class="k">{{ number_format($b->jumlah, 0, ',', '.') }}</td><td class="k">{{ $rp($b->harga) }}</td><td class="k" style="font-weight:600">{{ $rp($b->subtotal) }}</td></tr>
        @endforeach
        </tbody>
        <tfoot><tr><th>{{ $inv->kredit() ? 'Total pengurang' : 'Total' }}</th><td></td><td></td><td class="k total">{{ $inv->kredit() ? '− ' : '' }}{{ $rp($inv->total) }}</td></tr>
        @if (! $inv->kredit() && ! $inv->batal())
            @foreach ($inv->notaKredit as $nk)
                <tr><td class="redup" style="font-weight:400">Nota kredit <span class="mono">{{ $nk->nomor }}</span></td><td></td><td></td><td class="k" style="font-weight:400">− {{ $rp($nk->total) }}</td></tr>
            @endforeach
            @if ($inv->dikreditkan > 0)<tr><td>Tagihan bersih</td><td></td><td></td><td class="k">{{ $rp($inv->tagihanBersih()) }}</td></tr>@endif
        @endif
        @if ($inv->dibayar > 0 && ! $inv->batal())
            <tr><td class="redup" style="font-weight:400">Sudah dibayar</td><td></td><td></td><td class="k" style="font-weight:400">{{ $rp($inv->dibayar) }}</td></tr>
            @if ($inv->lebihBayar() > 0)
                <tr><td>Lebih bayar</td><td></td><td></td><td class="k">{{ $rp($inv->lebihBayar()) }}</td></tr>
            @else
                <tr><td>Sisa tagihan</td><td></td><td></td><td class="k">{{ $rp($inv->sisa()) }}</td></tr>
            @endif
        @endif
        </tfoot>
    </table>
    <div class="terbilang-baris">
        <p class="terbilang">Terbilang: {{ \App\Support\Terbilang::rupiah($inv->kredit() ? $inv->total : $inv->tagihanBersih()) }}</p>
        @if (! $inv->batal() && ! $inv->kredit() && $inv->sisa() === 0 && $inv->tagihanBersih() > 0)<div class="lunas" aria-label="Lunas">LUNAS</div>@endif
    </div>
    <div class="bawah">
        @if ($inv->kredit())
        <div class="bayar"><span class="lbl">KETERANGAN</span>
            <span>Nota kredit ini mengurangi tagihan invoice <span class="mono">{{ $inv->asal?->nomor }}</span> karena pesanan dikurangi.</span>
            @if ($inv->metadata['alasan'] ?? null)<span class="redup" style="font-size:8pt">Alasan: {{ $inv->metadata['alasan'] }}</span>@endif
            <span class="redup" style="font-size:8pt">Bila invoice itu sudah dibayar, kelebihannya dikembalikan atau diperhitungkan.</span></div>
        @else
        <div class="bayar"><span class="lbl">PEMBAYARAN</span>
            @forelse ($rek as $r)<span @class(['mono' => $loop->index === 0])>{{ $r }}</span>@empty<span class="redup">Rekening belum diisi di Pengaturan.</span>@endforelse
            <span class="redup" style="font-size:8pt">Tulis nomor invoice di berita transfer.</span></div>
        @endif
        <div class="ttd"><span class="lbl">HORMAT KAMI</span><span class="garis">{{ $set->penanda_tangan_invoice ?: ' ' }}</span><span class="redup" style="font-size:8pt">Keuangan {{ $set->nama_perusahaan ?: 'PT SULO' }}</span></div>
    </div>
    <div class="kaki"><span>{{ match (true) { $inv->kredit() => 'Nota kredit', $inv->susulan() => 'Invoice susulan · pesanan tambahan', $inv->baris->count() > 1 => 'Invoice gabungan · '.$inv->baris->count().' edisi', default => 'Invoice per edisi' } }} · {{ $inv->klasis_nama }}</span><span>{{ $inv->nomor }}</span></div>
</section>
@endforeach
</body>
</html>
