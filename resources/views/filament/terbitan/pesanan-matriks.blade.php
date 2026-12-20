@php
    $n = fn ($v) => number_format((int) $v, 0, ',', '.');
    $tile = fn (string $kode) => match (strtoupper($kode)) { 'MJ' => 'sp-tile-biru', 'RH' => 'sp-tile-hijau', default => 'sp-tile-teal' };
    $kolom = $m['kolom'];
    $jenis = ['congregation' => 'Jemaat', 'branch_congregation' => 'C.K.', 'worship_place' => 'T.K.'];
    $kelasKolom = fn ($k) => ! $k['ada'] ? '' : (strtoupper($k['terbitan']) === 'MJ' ? 'sp-kol-biru' : 'sp-kol-hijau');
    $lebar = max(10, (int) floor(52 / max(1, count($kolom))));
@endphp
<x-filament-panels::page>
<div class="sp">
    <div class="sp-baris-alat">
        <div class="sp-tahun" role="tablist" aria-label="Tahun terbitan">
            @foreach ($daftarTahun as $y)
                <button type="button" role="tab" aria-selected="{{ $y === $tahunAktif ? 'true' : 'false' }}" wire:click="pilihTahun({{ $y }})" @class(['sp-tahun-on' => $y === $tahunAktif])>{{ $y }}</button>
            @endforeach
        </div>
        <div class="sp-tampilan" aria-label="Tampilan">
            <a href="{{ $urlRingkasan }}">Ringkasan</a>
            <span class="sp-tampilan-on" aria-current="page">Matriks</span>
        </div>
        <input type="search" class="sp-cari" aria-label="Cari jemaat atau klasis" placeholder="Cari jemaat, C.K., T.K., atau klasis" wire:model.live.debounce.400ms="cari">
        <select class="sp-pilih" aria-label="Wilayah" wire:model.live="wilayah">
            <option value="">Semua wilayah</option>
            @foreach ($m['wilayah'] as $uid => $nama)<option value="{{ $uid }}">{{ $nama }}</option>@endforeach
        </select>
        <select class="sp-pilih" aria-label="Tampilkan" wire:model.live="tampil">
            <option value="memesan">Yang sudah memesan</option>
            @foreach ($m['ringkasan']['terbitan'] as $t)<option value="belum:{{ $t['kode'] }}">Belum memesan {{ $t['nama'] }}</option>@endforeach
        </select>
    </div>

    <div class="sp-ringkas">
        @foreach ($kolom as $k)
            <div @class(['sp-kartu sp-stat', 'sp-stat-kosong' => ! $k['ada']])>
                <span class="sp-tile {{ $k['ada'] ? $tile($k['terbitan']) : 'sp-tile-abu' }}" aria-hidden="true"></span>
                <span class="sp-stat-teks"><span class="sp-mono sp-kecil sp-redup">{{ $k['kode'] }} · {{ mb_strtoupper($k['periode']) }}</span>
                    <strong>{{ $k['ada'] ? $n($k['eksemplar']).' eks' : '—' }}</strong>
                    <span class="sp-kecil sp-redup">{{ $k['ada'] ? $n($k['pemesan']).' pemesan' : 'Belum dibuat' }}</span></span>
            </div>
        @endforeach
    </div>

    <p class="sp-redup sp-kecil" style="margin:0">{{ $n($m['jumlah_baris']) }} tempat pelayanan di {{ $n(count($m['grup'])) }} klasis{{ str_starts_with($tampil, 'belum:') ? ' belum memesan' : '' }}.</p>

    @forelse ($m['grup'] as $g)
        <section class="sp-kartu sp-grup" aria-label="{{ $g['klasis'] }}">
            <div class="sp-grup-kepala">
                <div><h2>{{ $g['klasis'] }}</h2><span class="sp-redup sp-kecil">{{ $g['wilayah'] ?? 'Tanpa wilayah' }} · {{ count($g['baris']) }} tempat pelayanan</span></div>
            </div>
            <div class="sp-gulir">
                <table class="sp-tabel">
                    <thead><tr>
                        <th scope="col" style="width:{{ 100 - $lebar * count($kolom) - 12 }}%">Tempat pelayanan</th>
                        <th scope="col" style="width:12%">Jenis</th>
                        @foreach ($kolom as $k)<th scope="col" class="sp-angka {{ $kelasKolom($k) }}" style="width:{{ $lebar }}%">{{ $k['label'] }}</th>@endforeach
                    </tr></thead>
                    <tbody>
                    @foreach ($g['baris'] as $b)
                        <tr>
                            <th scope="row"><span class="sp-nama">{{ $b['nama'] }}</span>@if ($b['induk'])<span class="sp-redup sp-kecil">Induk: {{ $b['induk'] }}</span>@endif</th>
                            <td class="sp-redup">{{ $jenis[$b['jenis']] ?? $b['jenis'] }}</td>
                            @foreach ($kolom as $k)
                                @php $q = $k['ada'] ? ($b['jumlah'][$k['id']] ?? null) : null; @endphp
                                <td class="sp-angka {{ $kelasKolom($k) }}">{!! $q ? '<strong>'.$n($q).'</strong>' : '<span class="sp-redup">—</span>' !!}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr>
                        <th scope="row">Subtotal</th><td><br></td>
                        @foreach ($kolom as $k)<td class="sp-angka {{ $kelasKolom($k) }}">{!! $k['ada'] ? '<strong>'.$n($g['subtotal'][$k['id']] ?? 0).'</strong>' : '<span class="sp-redup">—</span>' !!}</td>@endforeach
                    </tr></tfoot>
                </table>
            </div>
        </section>
    @empty
        <div class="sp-kartu sp-kosong">Tidak ada tempat pelayanan yang cocok.</div>
    @endforelse
</div>
</x-filament-panels::page>
