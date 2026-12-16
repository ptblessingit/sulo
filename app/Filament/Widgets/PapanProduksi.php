<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Pesanans\PesananResource;
use App\Models\Pesanan;
use Filament\Widgets\Widget;

class PapanProduksi extends Widget
{
    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('pesanan.lihat');
    }

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.papan-produksi';

    public const KOLOM = [
        'potong' => ['Potong', ['dikonfirmasi', 'potong']],
        'bordir' => ['Bordir', ['bordir']],
        'jahit' => ['Jahit', ['jahit']],
        'selesai' => ['Selesai', ['selesai', 'dikirim']],
    ];

    public const MAKS = 5;

    public const PROGRES = ['dikonfirmasi' => 5, 'potong' => 25, 'bordir' => 50, 'jahit' => 75, 'selesai' => 100, 'dikirim' => 100];

    /** @return array<string, array{judul: string, kartu: array<int, array<string, mixed>>}> */
    public function getKolom(): array
    {
        $pesanan = Pesanan::with(['pelanggan', 'items.jenisStola'])
            ->where(fn ($q) => $q->whereIn('status', ['dikonfirmasi', 'potong', 'bordir', 'jahit', 'selesai'])
                ->orWhere(fn ($q) => $q->where('status', 'dikirim')->where('updated_at', '>=', now()->subDays(7))))
            ->orderByRaw('tanggal_kirim is null')->orderBy('tanggal_kirim')->orderBy('tanggal')
            ->get();

        $hasil = [];
        foreach (self::KOLOM as $kunci => [$judul, $status]) {
            $semua = $pesanan->whereIn('status', $status);
            $hasil[$kunci] = [
                'judul' => $judul,
                'jumlah' => $semua->count(),
                'kartu' => $semua->take(self::MAKS)->map(fn (Pesanan $p) => $this->kartu($p))->values()->all(),
                'lainnya' => max(0, $semua->count() - self::MAKS),
            ];
        }

        return $hasil;
    }

    /** @return array<string, mixed> */
    private function kartu(Pesanan $p): array
    {
        $item = $p->items->first();
        $produk = $item?->jenisStola?->nama ?? 'Tanpa item';
        if ($p->items->count() > 1) {
            $produk .= ' +'.($p->items->count() - 1).' produk';
        }
        $selesai = in_array($p->status, ['selesai', 'dikirim']);
        $tenggat = $p->tanggal_kirim;

        return [
            'nomor' => $p->nomor,
            'pelanggan' => $p->pelanggan?->nama ?? '-',
            'produk' => $produk.' · '.$p->items->sum('jumlah').' unit',
            'progres' => self::PROGRES[$p->status] ?? 0,
            'status' => $p->status,
            'keterangan' => $selesai
                ? ($p->status === 'dikirim' ? 'Dikirim/diambil' : 'Siap kirim')
                : ($tenggat ? 'Tenggat '.$tenggat->translatedFormat('j M') : ($p->status === 'dikonfirmasi' ? 'Menunggu potong' : 'Tanpa tenggat')),
            'mendesak' => ! $selesai && $tenggat && $tenggat->lte(today()->addDays(3)),
            'url' => PesananResource::getUrl('edit', ['record' => $p]),
            'invoice' => $selesai ? route('pesanan.invoice', $p) : null,
        ];
    }
}
