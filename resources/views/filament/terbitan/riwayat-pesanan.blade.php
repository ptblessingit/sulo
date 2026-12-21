@php
    $sumber = fn (?string $s) => match ($s) {
        'PERMINTAAN_CUSTOMER' => 'Permintaan customer',
        'PUBLIC_ORDER_FORM' => 'Formulir publik',
        'PEMULIHAN_EXCEL', 'IMPOR_EXCEL' => 'Impor Excel',
        default => 'Input petugas',
    };
@endphp
<div class="sp">
    @if ($riwayat->isEmpty())
        <p class="sp-kecil sp-redup">Belum ada perubahan tercatat untuk pesanan ini.</p>
    @else
        <table class="sp-riwayat">
            <thead><tr><th>Waktu</th><th>Jumlah</th><th>Sumber</th><th>Oleh</th><th>Alasan</th></tr></thead>
            <tbody>
            @foreach ($riwayat as $c)
                <tr>
                    <td>{{ $c->created_at?->timezone(config('app.timezone'))->translatedFormat('j M Y H:i') }}</td>
                    <td style="white-space:nowrap">{{ $c->old_quantity }} → <strong>{{ $c->new_quantity }}</strong>
                        <span class="sp-redup">({{ $c->quantity_delta > 0 ? '+' : '' }}{{ $c->quantity_delta }})</span></td>
                    <td>{{ $sumber($c->source) }}</td>
                    <td>{{ $pengguna[$c->changed_by] ?? ($c->changed_by ? '–' : 'Sistem') }}</td>
                    <td>{{ $c->reason ?? '–' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
