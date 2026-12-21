<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<title>Dot matrix · {{ $judul }}</title>
<style>
/* 10 cpi = Courier 12 pt; 6 baris per inci = 12 pt. Pilih printer dengan driver "Generic / Text Only" atau atur kertas sesuai. */
@page { size: 9.5in {{ $kertas === 'PENUH' ? '11in' : '5.5in' }}; margin: 0.25in 0.35in; }
body { margin: 0; background: #E9EFF2; font-family: system-ui, sans-serif; }
.alat { position: sticky; top: 0; display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; align-items: center; padding: 12px; background: rgba(255,255,255,.9); border-bottom: 1px solid #E2E9ED; font-size: 13px; color: #56656E; }
.alat button, .alat a { font: inherit; font-size: 14px; font-weight: 600; min-height: 42px; padding: 0 18px; border-radius: 12px; border: 1px solid #D6E0E5; background: #fff; color: #0F5163; text-decoration: none; display: inline-flex; align-items: center; cursor: pointer; }
.alat .utama { background: #0F5163; color: #fff; border: 0; }
pre { width: 8.8in; height: {{ $kertas === 'PENUH' ? '10.5in' : '5in' }}; margin: 16px auto; padding: 0; background: #fff; font-family: "Courier New", Courier, monospace; font-size: 12pt; line-height: 12pt; color: #000; white-space: pre; overflow: hidden; box-shadow: 0 6px 20px rgba(20,60,80,.12); page-break-after: always; break-after: page; }
@media print { body { background: #fff; } .alat { display: none; } pre { margin: 0; box-shadow: none; } }
</style>
</head>
<body>
<div class="alat">
    <button type="button" class="utama" onclick="window.print()">Cetak dot matrix</button>
    <a href="{{ $urlUnduh }}">Unduh teks (.txt)</a>
    <span>Kertas {{ $kertas === 'PENUH' ? '9,5 × 11 inci' : '9,5 × 5,5 inci' }} · 80 kolom · skala 100%</span>
</div>
@foreach ($teks as $t)<pre>{{ $t }}</pre>@endforeach
</body>
</html>
