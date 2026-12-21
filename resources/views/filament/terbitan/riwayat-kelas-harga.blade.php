<div class="sp">
    <p class="sp-kecil sp-redup" style="margin:0 0 .75rem">
        Kelas sekarang: <strong>{{ $kelas?->price_class?->label() ?? 'belum diklasifikasi' }}</strong>
        @if ($kelas?->terkunci()) · {{ $kelas->keteranganKunci() }} @endif
    </p>
    @if ($riwayat->isEmpty())
        <p class="sp-kecil sp-redup">Belum ada riwayat. Perubahan sebelum fitur ini dipasang tidak tercatat.</p>
    @else
        <table class="sp-riwayat">
            <thead><tr><th>Waktu</th><th>Perubahan</th><th>Oleh</th><th>Alasan</th></tr></thead>
            <tbody>
            @foreach ($riwayat as $l)
                <tr>
                    <td>{{ $l->created_at?->timezone(config('app.timezone'))->translatedFormat('j M Y H:i') }}</td>
                    <td>{{ $l->keterangan() }}</td>
                    <td>{{ $l->pengguna?->name ?? 'Sistem' }}</td>
                    <td>{{ $l->reason ?? '–' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
