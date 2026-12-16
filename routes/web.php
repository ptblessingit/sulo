<?php

use App\Http\Controllers\PdfController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::middleware('auth')->prefix('admin/cetak')->group(function () {
    Route::get('penawaran/{perhitungan}', [PdfController::class, 'penawaran'])->middleware('can:hpp.lihat')->name('penawaran.pdf');
    Route::get('pesanan/{pesanan}/penawaran', [PdfController::class, 'pesananPenawaran'])->middleware('can:pesanan.lihat')->name('pesanan.penawaran');
    Route::get('pesanan/{pesanan}/invoice', [PdfController::class, 'pesananInvoice'])->middleware('can:invoice.lihat')->name('pesanan.invoice');
    Route::get('laporan.pdf', [PdfController::class, 'laporanPdf'])->middleware('can:laporan.lihat')->name('laporan.pdf');
    Route::get('laporan.xlsx', [PdfController::class, 'laporanExcel'])->middleware('can:laporan.lihat')->name('laporan.excel');
});
