@php
    $h = $this->hasil;
    $rp = fn ($n) => ($n < 0 ? '-' : '') . 'Rp ' . number_format(abs((float) $n), 0, ',', '.');
    $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 4, ',', '.'), '0'), ',');
    $pct = fn ($n) => number_format((float) $n, 1, ',', '.') . '%';
@endphp
<x-filament-panels::page>
    <x-filament::section>
        {{ $this->form }}
    </x-filament::section>

    @if ($h)
        @php
            $harga = max((float) $h['harga_jual'], 1);
            $laba = (float) $h['laba'];
            $bagian = [
                ['Bahan', $h['biaya_bahan'], '#0F5163'],
                ['Upah', $h['biaya_upah'], '#C47A8D'],
                ['Overhead', $h['biaya_overhead'], '#D1D5DB'],
                ['Laba', $laba, '#2F855A'],
            ];
            $terbesar = collect($h['rincian_bahan'])->sortByDesc('biaya')->first();
        @endphp

        <div class="sulo-grid-harga">
            <div class="sulo-kartu sulo-harga">
                <span class="sulo-label">Harga jual per unit</span>
                <span class="sulo-angka-besar">{{ $rp($h['harga_jual']) }}</span>
                <span class="sulo-label" style="font-weight:400">{{ $h['strategi'] }} dari HPP {{ $rp($h['hpp']) }}</span>
                @if ($h['ppn_persen'] > 0)
                    <span class="sulo-label" style="font-weight:400">Dengan PPN {{ $num($h['ppn_persen']) }}%: {{ $rp($h['harga_jual_ppn']) }}</span>
                @endif
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:auto">
                    <span class="sulo-pil {{ $laba >= 0 ? 'sulo-pil-laba' : 'sulo-pil-rugi' }}">{{ $laba >= 0 ? 'Laba' : 'Rugi' }} {{ $rp(abs($laba)) }} / unit</span>
                    <span class="sulo-pil sulo-pil-garis">Margin {{ $pct($h['margin_persen']) }}</span>
                </div>
            </div>

            <div class="sulo-kartu sulo-komposisi">
                <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap">
                    <h2 style="margin:0;font-size:18px;font-weight:600">Ke mana {{ $rp($h['harga_jual']) }} itu pergi?</h2>
                    <span class="sulo-label" style="font-size:13px;font-weight:400">per unit {{ $h['jenis_stola'] }}</span>
                </div>
                <div class="sulo-bar" role="img" aria-label="Komposisi harga jual: @foreach ($bagian as [$n, $v]){{ $n }} {{ $pct($v / $harga * 100) }}@if (! $loop->last), @endif @endforeach">
                    @foreach ($bagian as [$n, $v, $w])
                        @if ($v > 0)
                            <div style="flex: {{ round($v) }} 1 0; background: {{ $w }}" title="{{ $n }} {{ $rp($v) }}"></div>
                        @endif
                    @endforeach
                </div>
                <div class="sulo-legenda">
                    @foreach ($bagian as [$n, $v, $w])
                        <div>
                            <span style="display:flex;align-items:center;gap:8px;font-size:13px"><span class="sulo-titik" style="background:{{ $w }}"></span>{{ $n === 'Laba' && $v < 0 ? 'Rugi' : $n }}</span>
                            <span style="font-size:18px;font-weight:700;{{ $n === 'Laba' ? ($v >= 0 ? 'color:#166534' : 'color:#B91C1C') : '' }}">{{ $rp($v) }}</span>
                            <span class="sulo-label" style="font-size:12px;font-weight:400">{{ $pct($v / $harga * 100) }}</span>
                        </div>
                    @endforeach
                </div>
                @if ($terbesar && $terbesar['biaya'] > 0)
                    <p class="sulo-catatan">{{ $terbesar['bahan'] }} menyumbang {{ $pct($terbesar['biaya'] / $harga * 100) }} harga jual. Jika harganya naik 10%, laba per unit turun {{ $rp($terbesar['biaya'] * 0.1) }}.</p>
                @endif
            </div>
        </div>

        <div class="sulo-mini">
            @foreach ([
                ['HPP per unit', $rp($h['hpp'])],
                ['Total penjualan (' . $h['jumlah'] . ' unit)', $rp($h['total_penjualan'])],
                ['Total laba pesanan', $rp($h['total_laba'])],
                ['Titik impas per bulan', $h['bep_unit'] ? $h['bep_unit'] . ' unit' : 'Di bawah biaya variabel'],
            ] as [$label, $nilai])
                <div class="sulo-kartu">
                    <div class="sulo-label" style="font-size:13px;font-weight:400">{{ $label }}</div>
                    <div class="sulo-mini-nilai">{{ $nilai }}</div>
                </div>
            @endforeach
        </div>

        <div class="sulo-kartu">
            <h2 style="margin:0 0 16px;font-size:18px;font-weight:600">Rincian HPP: {{ $h['jenis_stola'] }}</h2>
            <div style="overflow-x:auto">
                <table class="sulo-tabel">
                    <thead>
                        <tr><th style="width:30%">Komponen</th><th style="width:14%">Kelompok</th><th style="width:38%">Hitungan</th><th class="kanan" style="width:18%">Biaya</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($h['rincian_bahan'] as $b)
                            <tr>
                                <th scope="row" style="font-weight:500">{{ $b['bahan'] }}</th>
                                <td><span class="sulo-tag sulo-tag-bahan">Bahan</span></td>
                                <td style="opacity:.85">{{ $num($b['jumlah']) }} {{ $b['satuan'] }}@if ($b['persen_susut'] > 0) + susut {{ $num($b['persen_susut']) }}%@endif × {{ 'Rp ' . number_format($b['harga'], fmod($b['harga'], 1) ? 2 : 0, ',', '.') }}</td>
                                <td class="kanan">{{ $rp($b['biaya']) }}</td>
                            </tr>
                        @endforeach
                        @foreach ($h['rincian_upah'] as $u)
                            <tr>
                                <th scope="row" style="font-weight:500">{{ $u['proses'] }}</th>
                                <td><span class="sulo-tag sulo-tag-upah">Upah</span></td>
                                <td style="opacity:.85">@if ($u['upah_borongan'] !== null) Borongan per unit @else {{ $u['menit'] }} menit ÷ 60 × {{ $rp($u['tarif_per_jam']) }}/jam @endif</td>
                                <td class="kanan">{{ $rp($u['biaya']) }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <th scope="row" style="font-weight:500">Overhead</th>
                            <td><span class="sulo-tag sulo-tag-overhead">Overhead</span></td>
                            <td style="opacity:.85">{{ $rp($h['overhead_bulanan']) }} per bulan, metode {{ $h['metode_overhead'] === 'per_menit' ? 'per menit produksi' : 'per unit' }}</td>
                            <td class="kanan">{{ $rp($h['biaya_overhead']) }}</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">HPP per unit</th><td></td>
                            <td style="font-weight:400;opacity:.7">Bahan {{ $rp($h['biaya_bahan']) }} + upah {{ $rp($h['biaya_upah']) }} + overhead {{ $rp($h['biaya_overhead']) }}</td>
                            <td class="kanan">{{ $rp($h['hpp']) }}</td>
                        </tr>
                        <tr class="sulo-jual">
                            <th scope="row">Harga jual ({{ $h['strategi'] }})</th><td></td><td></td>
                            <td class="kanan" style="font-size:16px">{{ $rp($h['harga_jual']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @else
        <x-filament::section>Pilih produk dan strategi margin. Bila daftarnya kosong, isi dulu di menu Master data.</x-filament::section>
    @endif
</x-filament-panels::page>
