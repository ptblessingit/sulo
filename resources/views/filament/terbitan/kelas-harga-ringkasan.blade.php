@php
    $n = fn ($v) => number_format((int) $v, 0, ',', '.');
    $t = max(1, $h['total']);
    $pct = (int) round(($h['kota'] + $h['desa']) / $t * 100);
@endphp
<div class="sp">
    @if ($h['total'] === 0 && ($h['lingkup'] ?? null))
        <div class="sp-kartu sp-kosong">Tidak ada jemaat, C.K., atau T.K. di {{ $h['lingkup'] }} yang cocok dengan saringan.</div>
    @elseif ($h['total'] === 0)
        <div class="sp-kartu sp-kosong">Tidak ada jemaat yang cocok dengan saringan. Matikan "Hanya yang memesan" untuk melihat semua, atau sinkronkan organisasi dari SIMPEG.</div>
    @else
    <div class="sp-kelas-ringkas">
        <div class="sp-kaca sp-kelas-progres">
            <div class="sp-kelas-progres-atas"><span class="sp-redup">Sudah diklasifikasi</span><strong>{{ $pct }}%</strong></div>
            <div class="sp-kelas-bar" aria-hidden="true">
                <div style="flex: {{ $h['kota'] }} 1 0; background: #0F5163"></div>
                <div style="flex: {{ $h['desa'] }} 1 0; background: #2BB38A"></div>
                <div style="flex: {{ $h['belum'] }} 1 0; background: #C9D1D6"></div>
            </div>
            <span class="sp-kecil sp-redup">{{ $n($h['total']) }} Jemaat, C.K., dan T.K.{{ ($h['lingkup'] ?? null) ? ' di '.$h['lingkup'] : '' }} sesuai saringan{{ ($h['terkunci'] ?? 0) ? ' · '.$n($h['terkunci']).' terkunci' : '' }}</span>
        @if ($h['tanpa_alamat'] ?? 0)
            <button type="button" class="sp-kecil" style="color:#A0661B;text-decoration:underline;background:none;border:0;padding:0;cursor:pointer" wire:click="$set('tableFilters.alamat.value', 'belum')">{{ $n($h['tanpa_alamat']) }} belum ada alamat kirim</button>
        @endif
        </div>
        <div class="sp-kartu sp-kelas-stat"><span class="sp-redup"><i style="background:#0F5163"></i>Kelas Kota</span><strong style="color:#0F5163">{{ $n($h['kota']) }}</strong><span class="sp-kecil sp-redup">memakai harga Kelas Kota</span></div>
        <div class="sp-kartu sp-kelas-stat"><span class="sp-redup"><i style="background:#2BB38A"></i>Kelas Desa</span><strong style="color:#17694F">{{ $n($h['desa']) }}</strong><span class="sp-kecil sp-redup">memakai harga Kelas Desa</span></div>
        <div class="sp-kartu sp-kelas-stat"><span class="sp-redup"><i style="background:#C9D1D6"></i>Belum diklasifikasi</span><strong>{{ $n($h['belum']) }}</strong><span class="sp-kecil sp-redup">harga pesanannya belum bisa dihitung</span></div>
    </div>
    @endif
</div>
