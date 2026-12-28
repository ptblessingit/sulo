@php
    $n = fn ($v) => number_format((int) $v, 0, ',', '.');
    $t = max(1, $h['total']);
    $pct = (int) round(($h['lengkap'] + $h['induk']) / $t * 100);
@endphp
<div class="sp">
    @if ($h['total'] === 0)
        <div class="sp-kartu sp-kosong">Tidak ada jemaat{{ ($h['lingkup'] ?? null) ? ' di '.$h['lingkup'] : '' }} yang cocok dengan saringan. Matikan "Hanya yang memesan" untuk melihat semua.</div>
    @else
    <div class="sp-kelas-ringkas">
        <div class="sp-kaca sp-kelas-progres">
            <div class="sp-kelas-progres-atas"><span class="sp-redup">Siap dikirim</span><strong>{{ $pct }}%</strong></div>
            <div class="sp-kelas-bar" aria-hidden="true">
                <div style="flex: {{ $h['lengkap'] }} 1 0; background: #0F5163"></div>
                <div style="flex: {{ $h['induk'] }} 1 0; background: #2BB38A"></div>
                <div style="flex: {{ $h['nama'] }} 1 0; background: #E8B04B"></div>
                <div style="flex: {{ $h['kosong'] }} 1 0; background: #D86A5C"></div>
            </div>
            <span class="sp-kecil sp-redup">{{ $n($h['total']) }} Jemaat, C.K., dan T.K.{{ ($h['lingkup'] ?? null) ? ' di '.$h['lingkup'] : '' }} sesuai saringan · siap = alamat lengkap atau dititip ke Jemaat induk ({{ $n($h['induk']) }})</span>
        </div>
        <button type="button" wire:click="$set('activeTab', 'lengkap')" class="sp-kartu sp-kelas-stat" style="text-align:left;cursor:pointer"><span class="sp-redup"><i style="background:#0F5163"></i>Lengkap</span><strong style="color:#0F5163">{{ $n($h['lengkap']) }}</strong><span class="sp-kecil sp-redup">ada desa/jalan, bisa dipakai kurir</span></button>
        <button type="button" wire:click="$set('activeTab', 'perlu')" class="sp-kartu sp-kelas-stat" style="text-align:left;cursor:pointer"><span class="sp-redup"><i style="background:#E8B04B"></i>Hanya nama gereja</span><strong style="color:#A0661B">{{ $n($h['nama']) }}</strong><span class="sp-kecil sp-redup">perlu ditambah desa/jalan</span></button>
        <button type="button" wire:click="$set('activeTab', 'perlu')" class="sp-kartu sp-kelas-stat" style="text-align:left;cursor:pointer"><span class="sp-redup"><i style="background:#D86A5C"></i>Kosong</span><strong style="color:#A4362C">{{ $n($h['kosong']) }}</strong><span class="sp-kecil sp-redup">belum ada alamat</span></button>
    </div>
    @endif
</div>
