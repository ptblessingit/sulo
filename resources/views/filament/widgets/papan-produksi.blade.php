<x-filament-widgets::widget>
    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap;margin-bottom:12px">
        <h2 style="margin:0;font-size:18px;font-weight:600">Papan produksi</h2>
        <a href="{{ \App\Filament\Resources\Pesanans\PesananResource::getUrl() }}" style="font-size:13px;font-weight:600;color:#0F5163">Semua pesanan</a>
    </div>
    <section class="sulo-papan" aria-label="Papan produksi">
        @foreach ($this->getKolom() as $kunci => $kolom)
            <div class="sulo-kolom">
                <div class="sulo-kolom-judul">
                    <span>{{ $kolom['judul'] }}</span>
                    <span class="sulo-jumlah {{ $kunci === 'selesai' ? 'sulo-jumlah-hijau' : '' }}">{{ $kolom['jumlah'] }}</span>
                </div>
                @forelse ($kolom['kartu'] as $k)
                    <div class="sulo-kartu-pesanan">
                        <div class="sulo-kp-atas">
                            <span>{{ $k['nomor'] }}</span>
                            <span class="{{ $k['mendesak'] ? 'sulo-telat' : '' }}" @if ($k['invoice']) style="color:#166534;font-weight:600" @endif>{{ $k['keterangan'] }}</span>
                        </div>
                        <a href="{{ $k['url'] }}" style="font-weight:600;font-size:15px;color:inherit;text-decoration:none">{{ $k['pelanggan'] }}</a>
                        <div style="font-size:13px;opacity:.8">{{ $k['produk'] }}</div>
                        @if ($k['invoice'])
                            <a href="{{ $k['invoice'] }}" target="_blank" style="font-size:13px;font-weight:600;color:#0F5163">Cetak invoice</a>
                        @else
                            <div class="sulo-progres" role="img" aria-label="Kemajuan {{ $k['progres'] }} persen"><div style="width: {{ $k['progres'] }}%"></div></div>
                        @endif
                    </div>
                @empty
                    <div class="sulo-kosong">Kosong</div>
                @endforelse
                @if ($kolom['lainnya'])
                    <a href="{{ \App\Filament\Resources\Pesanans\PesananResource::getUrl() }}" class="sulo-kosong" style="color:#0F5163;font-weight:600">+{{ $kolom['lainnya'] }} pesanan lagi</a>
                @endif
            </div>
        @endforeach
    </section>
</x-filament-widgets::widget>
