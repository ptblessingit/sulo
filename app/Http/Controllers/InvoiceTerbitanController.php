<?php

namespace App\Http\Controllers;

use App\Models\InvoiceTerbitan;
use App\Models\Pengaturan;
use App\Support\InvoiceDotMatrix;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/** Cetak invoice terbitan: A5, dot matrix, rekap klasis A4, dan tautan bertanda tangan untuk WhatsApp. */
class InvoiceTerbitanController extends Controller
{
    private function klasis(Request $r): array
    {
        $d = $r->validate(['tahun' => ['required', 'integer', 'min:2000', 'max:2100'], 'klasis' => ['required', 'uuid'], 'aktif' => ['nullable', 'boolean']]);
        $inv = InvoiceTerbitan::with('baris')->where('tahun', $d['tahun'])->where('klasis_organization_id', $d['klasis'])
            ->when($r->boolean('aktif', true), fn ($q) => $q->where('status', InvoiceTerbitan::TERBIT))
            ->orderBy('penerima_nama')->orderBy('nomor')->get();
        abort_if($inv->isEmpty(), 404, 'Belum ada invoice untuk klasis ini.');

        return [$inv, $inv->first()->klasis_nama.' · '.$d['tahun']];
    }

    private function jemaat(Request $r): array
    {
        $d = $r->validate(['tahun' => ['required', 'integer', 'min:2000', 'max:2100'], 'organisasi' => ['required', 'uuid']]);
        $inv = InvoiceTerbitan::with('baris')->where('tahun', $d['tahun'])->where('organization_id', $d['organisasi'])
            ->where('status', InvoiceTerbitan::TERBIT)->orderBy('nomor')->get();
        abort_if($inv->isEmpty(), 404, 'Belum ada invoice untuk jemaat ini.');

        return [$inv, $inv->first()->penerima_nama.' · '.$d['tahun']];
    }

    public function a5Jemaat(Request $r)
    {
        [$inv, $judul] = $this->jemaat($r);

        return $this->tampilA5($inv, $judul, route('invoice-terbitan.dot-jemaat', $r->only('tahun', 'organisasi')));
    }

    public function dotJemaat(Request $r)
    {
        [$inv, $judul] = $this->jemaat($r);

        return $this->tampilDot($r, $inv, $judul);
    }

    public function a5(InvoiceTerbitan $invoice)
    {
        return $this->tampilA5(collect([$invoice->load('baris')]), $invoice->nomor,
            route('invoice-terbitan.dot', $invoice));
    }

    public function a5Klasis(Request $r)
    {
        [$inv, $judul] = $this->klasis($r);

        return $this->tampilA5($inv, $judul, route('invoice-terbitan.dot-klasis', $r->only('tahun', 'klasis')));
    }

    public function dot(Request $r, InvoiceTerbitan $invoice)
    {
        return $this->tampilDot($r, collect([$invoice->load('baris')]), $invoice->nomor);
    }

    public function dotKlasis(Request $r)
    {
        [$inv, $judul] = $this->klasis($r);

        return $this->tampilDot($r, $inv, $judul);
    }

    public function rekap(Request $r)
    {
        [$inv, $judul] = $this->klasis($r->merge(['aktif' => false]));

        return response()->view('cetak.invoice-terbitan-rekap', ['invoices' => $inv, 'judul' => $judul, 'set' => Pengaturan::aktif()])
            ->header('Cache-Control', 'no-store, private');
    }

    /** Dibuka penerima dari tautan WhatsApp; tautan bertanda tangan dan kedaluwarsa. */
    public function publik(InvoiceTerbitan $invoice)
    {
        return response()->view('cetak.invoice-terbitan-a5', ['invoices' => collect([$invoice->load('baris')]), 'judul' => $invoice->nomor,
            'set' => Pengaturan::aktif(), 'publik' => true])
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public static function tautanPublik(InvoiceTerbitan $invoice): string
    {
        return URL::temporarySignedRoute('invoice-terbitan.publik', now()->addDays(60), ['invoice' => $invoice->id]);
    }

    private function tampilA5(Collection $inv, string $judul, ?string $urlDot)
    {
        return response()->view('cetak.invoice-terbitan-a5', ['invoices' => $inv, 'judul' => $judul, 'set' => Pengaturan::aktif(), 'urlDot' => $urlDot])
            ->header('Cache-Control', 'no-store, private');
    }

    private function tampilDot(Request $r, Collection $inv, string $judul)
    {
        $set = Pengaturan::aktif();
        $kertas = $set->kertas_dot_matrix === 'PENUH' ? 'PENUH' : 'SETENGAH';
        $baris = InvoiceDotMatrix::barisHalaman($kertas);
        $teks = $inv->map(function ($v) use ($set, $baris) {
            $t = rtrim(InvoiceDotMatrix::teks($v, $set), "\r\n");
            $n = substr_count($t, "\n") + 1;

            return $t.str_repeat("\r\n", max(1, $baris - $n + 1));
        });
        if ($r->boolean('unduh')) {
            // Form feed antarhalaman supaya printer langsung ke lembar continuous berikutnya.
            return response(implode("\f", $teks->all()), 200, [
                'Content-Type' => 'text/plain; charset=us-ascii',
                'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^A-Za-z0-9_-]+/', '-', $judul).'.txt"',
                'Cache-Control' => 'no-store, private',
            ]);
        }

        return response()->view('cetak.invoice-terbitan-dot', ['teks' => $teks->map(fn ($t) => rtrim($t)), 'judul' => $judul, 'kertas' => $kertas,
            'urlUnduh' => $r->fullUrlWithQuery(['unduh' => 1])])->header('Cache-Control', 'no-store, private');
    }
}
