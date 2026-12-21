@php
    $r = $getRecord();
    $k = $r->kelasHarga?->price_class?->value;
    $boleh = \App\Filament\Resources\Terbitan\KelasHargaJemaatResource::bolehKelola();
@endphp
<div class="sp-kelas-sel">
    @if ($boleh)
        <div class="sp-kelas" role="group" aria-label="Kelas harga {{ $r->nama }}">
            <button type="button" aria-pressed="{{ $k === 'CITY' ? 'true' : 'false' }}" wire:click="setKelas('{{ $r->uid }}', 'CITY')" wire:loading.attr="disabled" @class(['sp-kelas-kota' => $k === 'CITY'])>Kota</button>
            <button type="button" aria-pressed="{{ $k === 'VILLAGE' ? 'true' : 'false' }}" wire:click="setKelas('{{ $r->uid }}', 'VILLAGE')" wire:loading.attr="disabled" @class(['sp-kelas-desa' => $k === 'VILLAGE'])>Desa</button>
        </div>
    @elseif ($k)
        <span class="sp-pil {{ $k === 'CITY' ? 'sp-pil-teal' : 'sp-pil-hijau' }}">{{ $k === 'CITY' ? 'Kota' : 'Desa' }}</span>
    @endif
    @unless ($k)<span class="sp-kecil sp-redup">Belum diklasifikasi</span>@endunless
</div>
