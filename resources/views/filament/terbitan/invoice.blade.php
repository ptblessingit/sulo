@php
    use App\Enums\PublicationOrderBatchStatus as St;
    $n = fn ($v) => number_format((int) $v, 0, ',', '.');
    $tile = fn (string $kode) => match (strtoupper($kode)) { 'MJ' => 'sp-tile-biru', 'RH' => 'sp-tile-hijau', default => 'sp-tile-teal' };
    $hb = $hitungBatch;
    $tb = max(1, $hb['total']);
@endphp
<x-filament-panels::page>
<div class="sp">
    <div class="sp-baris-alat">
        <div class="sp-tahun" role="tablist" aria-label="Tahun terbitan">
            @foreach ($daftarTahun as $y)
                <button type="button" role="tab" aria-selected="{{ $y === $tahunAktif ? 'true' : 'false' }}" wire:click="pilihTahun({{ $y }})" @class(['sp-tahun-on' => $y === $tahunAktif])>{{ $y }}</button>
            @endforeach
        </div>
        <div class="sp-chip-edisi" role="group" aria-label="Edisi">
            @foreach ($r['terbitan'] as $t)
                @foreach ($t['slot'] as $s)
                    @if ($s['ada'])
                        <button type="button" wire:click="pilihEdisi('{{ $s['id'] }}')" aria-pressed="{{ $edisiAktif?->id === $s['id'] ? 'true' : 'false' }}" @class(['sp-chip', 'sp-chip-on' => $edisiAktif?->id === $s['id']])>
                            <span class="sp-tile sp-tile-kecil {{ $tile($t['kode']) }}" aria-hidden="true"></span>{{ $t['per_tahun'] > 1 ? $t['nama'].' '.$s['romawi'] : $s['kode'] }}
                        </button>
                    @endif
                @endforeach
            @endforeach
        </div>
    </div>

    <div class="sp-ringkas">
        <div class="sp-kartu sp-kelas-stat"><span class="sp-redup">Total tagihan {{ $tahunAktif }}</span><strong>Rp {{ $n($kpi['total']) }}</strong><span class="sp-kecil sp-redup">{{ $n($kpi['jumlah']) }} invoice aktif{{ $kpi['kredit'] ? ' · setelah '.$n($kpi['kredit']).' nota kredit' : '' }}</span></div>
        <div class="sp-kartu sp-kelas-stat"><span class="sp-redup">Sudah dibayar</span><strong style="color:#17694F">Rp {{ $n($kpi['dibayar']) }}</strong><span class="sp-kecil sp-redup">{{ $n($kpi['lunas']) }} invoice lunas</span></div>
        <div class="sp-kartu sp-kelas-stat"><span class="sp-redup">Piutang</span><strong style="color:#A4362C">Rp {{ $n($kpi['piutang']) }}</strong><span class="sp-kecil sp-redup">{{ $n($kpi['belum_lunas']) }} invoice belum lunas</span></div>
        <div class="sp-kartu sp-kelas-stat"><span class="sp-redup">Batch siap ditagih</span><strong style="color:#0F5163">{{ $hb['kunci'] }} <small class="sp-redup" style="font-size:15px;font-weight:500">dari {{ $hb['total'] }}</small></strong><span class="sp-kecil sp-redup">batch klasis {{ $edisiAktif?->code }} dikunci</span></div>
    </div>

    @if ($edisiAktif)
    <section class="sp-kartu sp-grup" aria-labelledby="judul-batch">
        <div class="sp-grup-kepala sp-batch-kepala">
            <div><h2 id="judul-batch">Batch klasis {{ $edisiAktif->code }}</h2>
                <span class="sp-redup sp-kecil">Verifikasi, lalu kunci. Saat dikunci, kelas dan harga dibekukan; setelah itu invoice bisa dibuat.</span></div>
            <div class="sp-batch-bar">
                <span class="sp-kecil sp-redup">Dikunci {{ $hb['kunci'] }} · Terverifikasi {{ $hb['verifikasi'] }} · Draft {{ $hb['draft'] }}</span>
                <div class="sp-bar" aria-hidden="true"><div class="sp-hijau" style="flex:{{ max($hb['kunci'], $tb * .03) }}"></div><div class="sp-kuning" style="flex:{{ max($hb['verifikasi'], $tb * .03) }}"></div><div class="sp-abu" style="flex:{{ max($hb['draft'], $tb * .03) }}"></div></div>
            </div>
        </div>
        @unless ($hargaLengkap)
            <div class="sp-peringatan">Harga Kelas Kota dan Kelas Desa untuk {{ $edisiAktif->code }} belum lengkap. Isi di menu Edisi terbitan sebelum mengunci batch.</div>
        @endunless
        <div class="sp-gulir">
            <table class="sp-tabel">
                <thead><tr><th scope="col" style="width:30%">Klasis</th><th scope="col" class="sp-angka" style="width:9%">Penerima</th><th scope="col" class="sp-angka" style="width:10%">Eksemplar</th><th scope="col" style="width:15%">Batch</th><th scope="col" style="width:14%">Invoice</th><th scope="col" style="width:22%"><span class="sr-only">Aksi</span></th></tr></thead>
                <tbody>
                @forelse ($batch as $b)
                    <tr>
                        <th scope="row"><span class="sp-nama">{{ $b['klasis'] }}</span><span class="sp-redup sp-kecil">{{ $b['wilayah'] }}</span></th>
                        <td class="sp-angka">{{ $n($b['penerima']) }}</td>
                        <td class="sp-angka"><strong>{{ $n($b['eksemplar']) }}</strong></td>
                        <td>
                            <span @class(['sp-pil', 'sp-pil-teal' => $b['status'] === St::Locked, 'sp-pil-kuning' => $b['status'] === St::Verified, 'sp-pil-abu' => $b['status'] === St::Draft])>{{ $b['status']->label() }}</span>
                            @if ($b['tanpa_kelas'] > 0)<span class="sp-kecil" style="display:block;color:#A4362C;margin-top:4px">{{ $b['tanpa_kelas'] }} belum punya kelas harga</span>@endif
                        </td>
                        <td>
                            @if ($b['status'] === St::Locked)
                                <span @class(['sp-pil', 'sp-pil-hijau' => $b['ditagih'] === $b['penerima'], 'sp-pil-abu' => $b['ditagih'] < $b['penerima']])>{{ $b['ditagih'] }}/{{ $b['penerima'] }} ditagih</span>
                            @else
                                <span class="sp-redup">—</span>
                            @endif
                        </td>
                        <td class="sp-aksi">
                            @if ($b['status'] === St::Draft && $boleh['verifikasi']){{ ($this->verifikasiAction)(['batch' => $b['id']]) }}@endif
                            @if ($b['status'] !== St::Locked && $boleh['kunci']){{ ($this->kunciAction)(['batch' => $b['id']]) }}@endif
                            @if ($b['status'] === St::Locked && $b['ditagih'] < $b['penerima'] && $boleh['invoice']){{ ($this->invoiceEdisiAction)(['batch' => $b['id']]) }}@endif
                            @if ($b['status'] !== St::Draft && $b['ditagih'] === 0 && $boleh['buka']){{ ($this->bukaKunciAction)(['batch' => $b['id']]) }}@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="sp-redup" style="text-align:center;padding:24px">Belum ada batch klasis untuk edisi ini.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endif

    <div>{{ $this->table }}</div>
</div>
</x-filament-panels::page>
