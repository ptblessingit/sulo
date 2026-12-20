<?php

namespace App\Http\Controllers;

use App\Domain\Publication\Services\PesananPublikService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Halaman publik /pesan-terbitan untuk Jemaat, C.K., dan T.K. Tanpa login. */
class PesananPublikController extends Controller
{
    public function show(Request $request, PesananPublikService $layanan)
    {
        abort_unless(config('terbitan.pesanan_publik.aktif'), 404);
        $pilihan = $request->validate(['jemaat' => ['nullable', 'uuid']]);
        $organizationId = (string) ($pilihan['jemaat'] ?? '');
        $congregations = $layanan->tempat();
        $editions = $layanan->edisi();
        $summary = null;
        $klasisId = '';
        if ($organizationId !== '') {
            abort_unless($congregations->contains('id', $organizationId), 404);
            $summary = $layanan->ringkasan($organizationId, $editions);
            $klasisId = $summary['klasis_id'];
        }

        return response()->view('terbitan.pesan-terbitan', [
            'congregations' => $congregations,
            'editions' => $editions,
            'summary' => $summary,
            'klasisId' => $klasisId,
            'organizationId' => $organizationId,
            'receipt' => $request->session()->get('pesanan_publik_bukti'),
            'kontak' => config('terbitan.pesanan_publik.kontak'),
        ])->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function store(Request $request, PesananPublikService $layanan)
    {
        abort_unless(config('terbitan.pesanan_publik.aktif'), 404);
        $data = $request->validate([
            'klasis_id' => ['required', 'uuid'],
            'organization_id' => ['required', 'uuid'],
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_phone' => ['required', 'regex:/^\+?[0-9][0-9\s-]{7,19}$/'],
            'delivery_address' => ['required', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'mj_quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'rh_quantity' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'confirmation' => ['accepted'],
            'website' => ['nullable', 'max:0'], // jebakan bot
        ]);
        foreach (['contact_name', 'contact_phone', 'delivery_address', 'notes'] as $kunci) {
            $data[$kunci] = trim((string) ($data[$kunci] ?? ''));
        }
        if ($data['contact_name'] === '' || $data['delivery_address'] === '') {
            throw ValidationException::withMessages(['order' => 'Nama dan alamat wajib diisi.']);
        }

        $editions = $layanan->edisi();
        $summary = $layanan->ringkasan($data['organization_id'], $editions);
        abort_unless($summary['klasis_id'] === $data['klasis_id'], 404);
        foreach ($summary['items'] as $kunci => $item) {
            if ((int) ($data[$kunci.'_quantity'] ?? 0) > 0 && ! $item['can_order']) {
                throw ValidationException::withMessages(['order' => $editions[$kunci]->code.': '.$item['message']
                    .($item['ordered_by'] ? ' oleh '.$item['ordered_by'] : '').'. Pesanan tidak diubah.']);
            }
        }

        $bukti = $layanan->kirim($data['organization_id'], $data);

        return redirect()->route('pesan-terbitan.show', ['jemaat' => $data['organization_id']])
            ->with('pesanan_publik_bukti', $bukti);
    }
}
