<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf as Pdf;
use App\Services\ShuService;

class LpjController extends Controller
{
    public function lpj(Request $r, ShuService $shu)
    {
        $r->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ]);
        $from = $r->query('from', now()->startOfYear()->toDateString());
        $to = $r->query('to', now()->endOfYear()->toDateString());

        $pendapatan = $shu->pendapatan($from, $to);
        $biaya      = $shu->biaya($from, $to);
        $nilaiSHU   = $shu->hitungSHU($pendapatan, $biaya);

        return response()->json([
            'periode'    => ['from'=>$from, 'to'=>$to],
            'pendapatan' => $pendapatan,
            'biaya'      => $biaya,
            'surplus_usaha' => $nilaiSHU,
            'sisa_shu'   => $nilaiSHU,
            // Legacy key retained for existing mobile API clients.
            'shu'        => $nilaiSHU,
        ]);
    }

    public function lpjPdf(Request $r, ShuService $shu)
    {
        $r->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ]);
        $from = $r->query('from', now()->startOfYear()->toDateString());
        $to = $r->query('to', now()->endOfYear()->toDateString());

        $pendapatan = $shu->pendapatan($from, $to);
        $biaya      = $shu->biaya($from, $to);
        $nilaiSHU   = $shu->hitungSHU($pendapatan, $biaya);

        $pdf = Pdf::loadView('pdf.lpj', compact(
            'from','to','pendapatan','biaya','nilaiSHU'
        ))->setPaper('A4','portrait');

        return $pdf->download('LPJ-Koperasi.pdf');
    }
}
