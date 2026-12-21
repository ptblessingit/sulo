@php $n = fn ($v) => number_format((int) $v, 0, ',', '.'); @endphp
<x-filament-panels::page>
<div class="sp">
    <div class="sp-baris-alat">
        <div class="sp-tahun" role="tablist" aria-label="Tahun terbitan">
            @foreach ($daftarTahun as $y)
                <button type="button" role="tab" aria-selected="{{ $y === $tahunAktif ? 'true' : 'false' }}" wire:click="pilihTahun({{ $y }})" @class(['sp-tahun-on' => $y === $tahunAktif])>{{ $y }}</button>
            @endforeach
        </div>
        <span class="sp-redup sp-total">Klik <strong>Rincian</strong> untuk melihat hitungan per edisi sebelum mencetak.</span>
    </div>
    <div class="sp-ringkas">
        <div class="sp-kartu sp-kelas-stat"><span class="sp-redup">Harus dibayar {{ $tahunAktif }}</span><strong>Rp {{ $n($ringkas['total']) }}</strong><span class="sp-kecil sp-redup">{{ $n($ringkas['jemaat']) }} jemaat/C.K./T.K.</span></div>
        <div class="sp-kartu sp-kelas-stat"><span class="sp-redup">Harga sudah dibekukan</span><strong style="color:#0F5163">Rp {{ $n($ringkas['pasti']) }}</strong><span class="sp-kecil sp-redup">sisanya perkiraan; batch belum dikunci</span></div>
        <div class="sp-kartu sp-kelas-stat"><span class="sp-redup">Sudah diinvoice</span><strong>Rp {{ $n($ringkas['diinvoice']) }}</strong><span class="sp-kecil sp-redup">dibayar Rp {{ $n($ringkas['dibayar']) }}</span></div>
        <div class="sp-kartu sp-kelas-stat"><span class="sp-redup">Harga belum lengkap</span><strong @style(['color:#A4362C' => $ringkas['kurang'] > 0])>{{ $n($ringkas['kurang']) }}</strong>
            <span class="sp-kecil sp-redup">{{ $ringkas['kurang'] === 0 ? 'semua bisa dihitung' : $n($ringkas['tanpa_kelas']).' kelas belum ditetapkan'.($ringkas['edisi_tanpa_harga'] ? ' · harga kosong: '.implode(', ', $ringkas['edisi_tanpa_harga']) : '') }}</span></div>
    </div>
    @if ($ringkas['tanpa_kelas'] > 0 && $ringkas['url_kelas'])
        <div class="sp-peringatan" style="margin:0;display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between">
            <span>{{ $n($ringkas['tanpa_kelas']) }} jemaat/C.K./T.K. yang memesan belum punya kelas Kota/Desa, jadi tagihannya belum bisa dihitung.</span>
            <a class="sp-tombol" href="{{ $ringkas['url_kelas'] }}">Isi kelas harga</a>
        </div>
    @endif
    @if ($ringkas['edisi_tanpa_harga'])
        <div class="sp-peringatan" style="margin:0">Harga Kelas Kota/Desa belum diisi untuk {{ implode(', ', $ringkas['edisi_tanpa_harga']) }}. Diisi oleh Keuangan atau Admin di menu Edisi terbitan.</div>
    @endif
    @if ($ringkas['perlu_susulan'] + $ringkas['perlu_kredit'] > 0)
        <div class="sp-peringatan" style="margin:0;display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between">
            <span>Pesanan diubah setelah ditagih:
                {{ collect([$ringkas['perlu_susulan'] ? $n($ringkas['perlu_susulan']).' perlu invoice susulan' : null, $ringkas['perlu_kredit'] ? $n($ringkas['perlu_kredit']).' perlu nota kredit' : null])->filter()->implode(' · ') }}.
                Diterbitkan oleh Keuangan.</span>
            <button type="button" class="sp-tombol" wire:click="$set('tableFilters.status.value', 'perubahan')">Tampilkan</button>
        </div>
    @endif
    <div>{{ $this->table }}</div>
</div>
</x-filament-panels::page>
