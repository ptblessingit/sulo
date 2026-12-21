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
        <div class="sp-kartu sp-kelas-stat"><span class="sp-redup">Harga belum lengkap</span><strong @style(['color:#A4362C' => $ringkas['kurang'] > 0])>{{ $n($ringkas['kurang']) }}</strong><span class="sp-kecil sp-redup">jemaat tanpa kelas atau edisi tanpa harga</span></div>
    </div>
    <div>{{ $this->table }}</div>
</div>
</x-filament-panels::page>
