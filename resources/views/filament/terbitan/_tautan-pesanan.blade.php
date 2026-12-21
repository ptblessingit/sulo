@php $t = \App\Support\TautanPesanan::info(); @endphp
<section class="sp-kaca sp-tautan" aria-labelledby="judul-tautan"
    x-data="{ salin: false, async copy(teks) { try { await navigator.clipboard.writeText(teks); } catch (e) { const a = document.createElement('textarea'); a.value = teks; document.body.appendChild(a); a.select(); document.execCommand('copy'); a.remove(); } this.salin = true; setTimeout(() => this.salin = false, 2000); } }">
    <div class="sp-tautan-teks">
        <div class="sp-tautan-judul">
            <h2 id="judul-tautan">Tautan pemesanan untuk jemaat</h2>
            <span @class(['sp-pil', 'sp-pil-hijau' => $t['aktif'], 'sp-pil-merah' => ! $t['aktif']])>{{ $t['aktif'] ? 'Menerima pesanan' : ($t['nyala'] ? 'Edisi belum dibuka' : 'Formulir dimatikan') }}</span>
        </div>
        <div class="sp-tautan-url">
            <code>{{ $t['url'] }}</code>
        </div>
        <span class="sp-kecil sp-redup">
            @forelse ($t['edisi'] as $e){{ $e['kode'] }}: {{ $e['dibuka'] ? 'dibuka' : 'ditutup' }}@if (! $loop->last) · @endif @empty Edisi untuk formulir belum ada. @endforelse
            · Satu tautan untuk semua Jemaat, C.K., dan T.K.
        </span>
    </div>
    <div class="sp-tautan-aksi">
        <button type="button" class="sp-tombol" x-on:click="copy(@js($t['url']))">
            <span x-show="! salin">Salin tautan</span><span x-show="salin" x-cloak>Tersalin ✓</span>
        </button>
        <button type="button" class="sp-tombol" x-on:click="copy(@js($t['pesan']))">Salin pesan</button>
        <a class="sp-tombol sp-tombol-wa" href="https://wa.me/?text={{ rawurlencode($t['pesan']) }}" target="_blank" rel="noopener noreferrer">Bagikan ke WhatsApp</a>
        <a class="sp-tombol" href="{{ $t['url'] }}" target="_blank" rel="noopener noreferrer">Buka</a>
    </div>
</section>
