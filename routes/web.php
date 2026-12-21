<?php

use App\Http\Controllers\InvoiceTerbitanController;
use App\Http\Controllers\PdfController;
use App\Http\Controllers\PesananPublikController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

// Formulir pesanan publik (dipindah dari SIGET). Nyala/mati lewat TERBITAN_PESANAN_PUBLIK.
Route::get('/pesan-terbitan', [PesananPublikController::class, 'show'])->middleware('throttle:30,1')->name('pesan-terbitan.show');
Route::post('/pesan-terbitan', [PesananPublikController::class, 'store'])->middleware('throttle:5,1')->name('pesan-terbitan.store');
// Tautan lama per jemaat dari SIGET memakai id SIGET yang sudah tidak ada: arahkan ke formulir bersama.
Route::redirect('/pesan-terbitan/{lama}', '/pesan-terbitan')->where('lama', '.*');

// Invoice yang dibuka penerima dari tautan WhatsApp (bertanda tangan, 60 hari).
Route::get('/invoice/{invoice}', [InvoiceTerbitanController::class, 'publik'])->middleware(['signed', 'throttle:30,1'])->name('invoice-terbitan.publik');

Route::middleware(['auth', 'can:invoice_terbitan.lihat'])->prefix('admin/cetak/invoice-terbitan')->name('invoice-terbitan.')->group(function () {
    Route::get('klasis/a5', [InvoiceTerbitanController::class, 'a5Klasis'])->name('a5-klasis');
    Route::get('klasis/dot-matrix', [InvoiceTerbitanController::class, 'dotKlasis'])->name('dot-klasis');
    Route::get('klasis/rekap', [InvoiceTerbitanController::class, 'rekap'])->name('rekap');
    Route::get('jemaat/a5', [InvoiceTerbitanController::class, 'a5Jemaat'])->name('a5-jemaat');
    Route::get('jemaat/dot-matrix', [InvoiceTerbitanController::class, 'dotJemaat'])->name('dot-jemaat');
    Route::get('{invoice}/a5', [InvoiceTerbitanController::class, 'a5'])->name('a5');
    Route::get('{invoice}/dot-matrix', [InvoiceTerbitanController::class, 'dot'])->name('dot');
});

Route::middleware('auth')->prefix('admin/cetak')->group(function () {
    Route::get('penawaran/{perhitungan}', [PdfController::class, 'penawaran'])->middleware('can:hpp.lihat')->name('penawaran.pdf');
    Route::get('pesanan/{pesanan}/penawaran', [PdfController::class, 'pesananPenawaran'])->middleware('can:pesanan.lihat')->name('pesanan.penawaran');
    Route::get('pesanan/{pesanan}/invoice', [PdfController::class, 'pesananInvoice'])->middleware('can:invoice.lihat')->name('pesanan.invoice');
    Route::get('laporan.pdf', [PdfController::class, 'laporanPdf'])->middleware('can:laporan.lihat')->name('laporan.pdf');
    Route::get('laporan.xlsx', [PdfController::class, 'laporanExcel'])->middleware('can:laporan.lihat')->name('laporan.excel');
});
