<?php

namespace App\Http\Controllers;

use App\Services\LaporanSimpananAnggotaService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class LaporanAnggotaController extends Controller
{
    public function data(LaporanSimpananAnggotaService $report)
    {
        return response()->json([
            'success' => true,
            'judul' => 'SIMPANAN ANGGOTA SAMPAI '.now()->translatedFormat('d F Y'),
            'data' => $report->rows(),
        ]);
    }

    public function pdf(Request $request, LaporanSimpananAnggotaService $report)
    {
        $rows = $report->rows();
        $tanggalCetak = now()->translatedFormat('d F Y');
        $pdf = Pdf::loadView('pdf.laporan-simpanan-anggota', compact('rows', 'tanggalCetak'))
            ->setPaper('a4', 'landscape');

        return $pdf->download('Laporan-Simpanan-Anggota-'.now()->format('Ymd').'.pdf');
    }
}
