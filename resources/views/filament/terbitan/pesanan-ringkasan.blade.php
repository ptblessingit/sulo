@php
    use App\Enums\PublicationEditionStatus as St;
    $n = fn ($v) => number_format((int) $v, 0, ',', '.');
    $tile = fn (string $kode) => match (strtoupper($kode)) { 'MJ' => 'sp-tile-biru', 'RH' => 'sp-tile-hijau', default => 'sp-tile-teal' };
    $pil = fn ($s) => match ($s) {
        St::OpenForOrder => ['Dibuka', 'sp-pil-hijau', 'sp-titik-hijau'],
        St::OrderClosed => ['Ditutup', 'sp-pil-kuning', 'sp-titik-kuning'],
        St::Draft => ['Draft', 'sp-pil-abu', 'sp-titik-abu'],
        St::Cancelled => ['Dibatalkan', 'sp-pil-merah', 'sp-titik-merah'],
        default => [$s->label(), 'sp-pil-teal', 'sp-titik-teal'],
    };
    $aktif = collect($r['terbitan'])->flatMap(fn ($t) => collect($t['slot'])->map(fn ($s) => [...$s, 't' => $t]))->firstWhere('id', $edisiAktif);
@endphp
<div class="sp">
    @include('filament.terbitan._tautan-pesanan')
    <div class="sp-baris-alat">
        <div class="sp-tahun" role="tablist" aria-label="Tahun terbitan">
            @foreach ($daftarTahun as $y)
                <button type="button" role="tab" aria-selected="{{ $y === $tahunAktif ? 'true' : 'false' }}" wire:click="pilihTahun({{ $y }})" @class(['sp-tahun-on' => $y === $tahunAktif])>{{ $y }}</button>
            @endforeach
        </div>
        <div class="sp-tampilan" aria-label="Tampilan">
            <span class="sp-tampilan-on" aria-current="page">Ringkasan</span>
            <a href="{{ $urlMatriks }}">Matriks</a>
        </div>
        <span class="sp-redup sp-total">Total {{ $r['tahun'] }}: <strong>{{ $n($r['eksemplar']) }} eksemplar</strong> dari {{ $n($r['tempat']) }} tempat pelayanan di {{ $n($r['klasis']) }} klasis</span>
    </div>

    @if (empty($r['terbitan']))
        <div class="sp-kartu sp-kosong">Belum ada edisi untuk tahun {{ $r['tahun'] }}.</div>
    @else
    <div class="sp-unggulan">
        @foreach ($r['terbitan'] as $t)
            @php
                $ada = collect($t['slot'])->where('ada', true);
                $b = ['draft' => $ada->sum(fn ($s) => $s['batch']['draft']), 'verifikasi' => $ada->sum(fn ($s) => $s['batch']['verifikasi']), 'kunci' => $ada->sum(fn ($s) => $s['batch']['kunci'])];
                $totalB = max(1, array_sum($b));
            @endphp
            <article class="sp-kaca sp-unggul">
                <div class="sp-unggul-atas">
                    <div class="sp-tile sp-tile-besar {{ $tile($t['kode']) }}" aria-hidden="true"></div>
                    <div class="sp-unggul-teks">
                        <span class="sp-redup">{{ $n($t['pemesan']) }} pemesan&nbsp; | &nbsp;{{ $n($t['eksemplar']) }} eksemplar</span>
                        <h2>{{ $t['nama'] }} {{ $r['tahun'] }}</h2>
                        <p class="sp-redup">{{ $t['siklus'] }}.@if ($t['bawa']) Pesanan dibawa sebagai jumlah awal edisi berikutnya.@endif</p>
                    </div>
                </div>
                <div class="sp-panel">
                    <div>
                        @if ($t['per_tahun'] > 1)
                            <span class="sp-label">Edisi tahun ini</span>
                            <div class="sp-bar">
                                @foreach ($t['slot'] as $s)
                                    @php $w = ! $s['ada'] ? 'sp-abu' : ($s['status'] === St::OpenForOrder ? 'sp-hijau' : ($s['status'] === St::OrderClosed ? 'sp-kuning' : 'sp-teal')); @endphp
                                    <div class="{{ $w }}" style="flex:1"><span>{{ $s['romawi'] }}</span></div>
                                @endforeach
                            </div>
                        @else
                            <span class="sp-label">Status batch klasis</span>
                            <div class="sp-bar" aria-hidden="true">
                                <div class="sp-hijau" style="flex:{{ max($b['kunci'], $totalB * .04) }}"></div>
                                <div class="sp-kuning" style="flex:{{ max($b['verifikasi'], $totalB * .04) }}"></div>
                                <div class="sp-abu" style="flex:{{ max($b['draft'], $totalB * .04) }}"></div>
                            </div>
                            <span class="sp-kecil sp-redup">Dikunci {{ $b['kunci'] }} · Terverifikasi {{ $b['verifikasi'] }} · Draft {{ $b['draft'] }}</span>
                        @endif
                    </div>
                    <div>
                        <span class="sp-label">Batch klasis</span>
                        <span class="sp-nilai">{{ $n(array_sum($b)) }} <small class="sp-redup">{{ $b['kunci'] }} dikunci</small></span>
                    </div>
                    <div>
                        <span class="sp-label">Edisi dibuka</span>
                        <span class="sp-nilai sp-mono">{{ $t['dibuka']['kode'] ?? '—' }}</span>
                    </div>
                </div>
            </article>
        @endforeach
    </div>

    <h2 class="sp-judul-bagian">Semua edisi {{ $r['tahun'] }}</h2>
    <div class="sp-edisi">
        @foreach ($r['terbitan'] as $t)
            @foreach ($t['slot'] as $s)
                @php $label = $t['per_tahun'] > 1 ? $t['nama'].' '.$s['romawi'].' · '.$s['periode'] : $s['kode'].' · Edisi '.$r['tahun']; @endphp
                @if ($s['ada'])
                    @php [$pt, $pk, $dt] = $pil($s['status']); $tb = max(1, array_sum($s['batch'])); @endphp
                    <button type="button" wire:click="pilihEdisi('{{ $s['id'] }}')" aria-pressed="{{ $s['id'] === $edisiAktif ? 'true' : 'false' }}" @class(['sp-kartu sp-ed', 'sp-ed-on' => $s['id'] === $edisiAktif])>
                        <span class="sp-ed-atas"><span class="sp-tile {{ $tile($t['kode']) }}" aria-hidden="true"></span>
                            <span class="sp-ed-teks"><span class="sp-redup sp-kecil">{{ $n($s['pemesan']) }} pemesan | {{ $n($s['eksemplar']) }} eks</span><strong>{{ $label }}</strong></span></span>
                        <span class="sp-titik {{ $dt }}" aria-hidden="true"><i></i></span>
                        <span class="sp-panel sp-panel-2">
                            <span><span class="sp-label">Batch klasis</span>
                                <span class="sp-bar sp-bar-tipis"><span class="sp-hijau" style="flex:{{ max($s['batch']['kunci'], $tb * .08) }}"></span><span class="sp-kuning" style="flex:{{ max($s['batch']['verifikasi'], $tb * .08) }}"></span><span class="sp-abu" style="flex:{{ max($s['batch']['draft'], $tb * .08) }}"></span></span></span>
                            <span><span class="sp-label">Status</span><span class="sp-pil {{ $pk }}">{{ $pt }}</span></span>
                        </span>
                    </button>
                @else
                    <div @class(['sp-kartu sp-ed sp-ed-kosong', 'sp-ed-perlu' => $s['perlu']])>
                        <span class="sp-ed-atas"><span class="sp-tile sp-tile-abu" aria-hidden="true"></span>
                            <span class="sp-ed-teks"><span class="sp-redup sp-kecil sp-mono">{{ $s['kode'] }}</span><strong>{{ $label }}</strong></span></span>
                        <span class="sp-titik {{ $s['perlu'] ? 'sp-titik-merah' : 'sp-titik-abu' }}" aria-hidden="true"><i></i></span>
                        <span class="sp-panel sp-panel-2">
                            <span><span class="sp-label">Batch klasis</span><span class="sp-bar sp-bar-tipis"><span class="sp-abu" style="flex:1"></span></span></span>
                            <span><span class="sp-label">Status</span><span class="sp-pil {{ $s['perlu'] ? 'sp-pil-merah' : 'sp-pil-abu' }}">{{ $s['perlu'] ? 'Belum dibuat' : 'Menyusul' }}</span></span>
                        </span>
                    </div>
                @endif
            @endforeach
        @endforeach
    </div>

    @if ($aktif)
        <div class="sp-judul-tabel">
            <h2>Pesanan {{ $aktif['t']['per_tahun'] > 1 ? $aktif['t']['nama'].' '.$aktif['romawi'] : $aktif['t']['nama'] }} · <span class="sp-mono">{{ $aktif['kode'] }}</span></h2>
            <span class="sp-redup">{{ $n($aktif['pemesan']) }} pemesan · {{ $n($aktif['eksemplar']) }} eksemplar</span>
        </div>
    @endif
    @endif
</div>
