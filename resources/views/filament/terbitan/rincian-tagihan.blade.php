@php
    $rp = fn ($v) => $v === null ? '—' : 'Rp '.number_format((int) $v, 0, ',', '.');
    $baris = collect($t['baris'])->when($hanyaSiap ?? false, fn ($c) => $c->where('dikunci', true)->where('diinvoice', false));
    $total = $baris->sum(fn ($b) => (int) $b['subtotal']);
@endphp
<div class="sp" style="gap:12px">
    <div class="sp-gulir">
        <table class="sp-tabel" style="min-width:0">
            <thead><tr><th scope="col">Edisi</th><th scope="col" class="sp-angka">Eks</th><th scope="col">Kelas</th><th scope="col" class="sp-angka">Harga</th><th scope="col" class="sp-angka">Subtotal</th><th scope="col">Keterangan</th></tr></thead>
            <tbody>
            @foreach ($baris as $b)
                <tr>
                    <th scope="row"><span class="sp-nama sp-mono">{{ $b['kode'] }}</span><span class="sp-kecil sp-redup">{{ $b['nama'] }}</span></th>
                    <td class="sp-angka">{{ number_format($b['jumlah'], 0, ',', '.') }}</td>
                    <td>{{ $b['kelas'] ? ($b['kelas'] === 'CITY' ? 'Kota' : 'Desa') : '—' }}</td>
                    <td class="sp-angka">{{ $rp($b['harga']) }}</td>
                    <td class="sp-angka"><strong>{{ $rp($b['subtotal']) }}</strong></td>
                    <td>
                        @if ($b['diinvoice'])<span class="sp-pil sp-pil-hijau">Sudah diinvoice</span>
                        @elseif ($b['dikunci'])<span class="sp-pil sp-pil-teal">Harga dibekukan</span>
                        @elseif ($b['harga'] === null)<span class="sp-pil sp-pil-merah">{{ $b['kelas'] ? 'Harga edisi belum ada' : 'Belum diklasifikasi' }}</span>
                        @else<span class="sp-pil sp-pil-kuning">Perkiraan</span>@endif
                    </td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr><th scope="row">{{ ($hanyaSiap ?? false) ? 'Total invoice' : 'Harus dibayar' }}</th><td class="sp-angka">{{ number_format($baris->sum('jumlah'), 0, ',', '.') }}</td><td></td><td></td><td class="sp-angka" style="font-size:16px">{{ $rp($total) }}</td><td></td></tr></tfoot>
        </table>
    </div>
    @if (! ($hanyaSiap ?? false) && $t['diinvoice'])
        <p class="sp-kecil sp-redup" style="margin:0">Sudah diinvoice {{ $rp($t['diinvoice']) }} ({{ implode(', ', $t['invoice']) }}) · dibayar {{ $rp($t['dibayar']) }} · sisa <strong style="color:#1E2A31">{{ $rp($t['diinvoice'] - $t['dibayar']) }}</strong></p>
    @endif
    @if (! ($hanyaSiap ?? false) && $t['perkiraan'])
        <p class="sp-kecil sp-redup" style="margin:0">"Perkiraan" memakai kelas dan harga saat ini. Angka pasti setelah batch klasis dikunci di menu Invoice terbitan.</p>
    @endif
</div>
