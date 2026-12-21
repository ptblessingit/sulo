@php
    $r = $getRecord();
    $kh = $r->kelasHarga;
    $k = $kh?->price_class?->value;
    $kunci = $kh?->terkunci();
    $boleh = \App\Filament\Resources\Terbitan\KelasHargaJemaatResource::bolehKelola();
@endphp
<div class="sp-kelas-sel">
    @if ($kunci)
        {{-- Terkunci: tidak bisa diklik; buka kunci lewat ikon gembok terbuka (Admin/Keuangan). --}}
        <span class="sp-kelas-kunci" title="{{ $kh->keteranganKunci() }}">
            <span class="sp-pil {{ $k === 'CITY' ? 'sp-pil-teal' : 'sp-pil-hijau' }}">{{ $k === 'CITY' ? 'Kota' : 'Desa' }}</span>
            <x-filament::icon icon="heroicon-m-lock-closed" class="sp-gembok" aria-label="Terkunci" />
        </span>
    @elseif ($boleh)
        <div class="sp-kelas" role="group" aria-label="Kelas harga {{ $r->nama }}">
            <button type="button" aria-pressed="{{ $k === 'CITY' ? 'true' : 'false' }}" wire:click="setKelas('{{ $r->uid }}', 'CITY')" wire:loading.attr="disabled" @class(['sp-kelas-kota' => $k === 'CITY'])>Kota</button>
            <button type="button" aria-pressed="{{ $k === 'VILLAGE' ? 'true' : 'false' }}" wire:click="setKelas('{{ $r->uid }}', 'VILLAGE')" wire:loading.attr="disabled" @class(['sp-kelas-desa' => $k === 'VILLAGE'])>Desa</button>
        </div>
    @elseif ($k)
        <span class="sp-pil {{ $k === 'CITY' ? 'sp-pil-teal' : 'sp-pil-hijau' }}">{{ $k === 'CITY' ? 'Kota' : 'Desa' }}</span>
    @endif
    @unless ($k)<span class="sp-kecil sp-redup">Belum diklasifikasi</span>@endunless
</div>
