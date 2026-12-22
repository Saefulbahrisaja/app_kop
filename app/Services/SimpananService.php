<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SimpananService
{
  public function summary()
{
   
    $simpananGroup = DB::table('simpanan')
        ->whereNotNull('paid_at')
        ->whereNotNull('approved_at')
        ->select('type', DB::raw('SUM(amount) as total'))
        ->groupBy('type')
        ->pluck('total', 'type');

    $totalSimpanan = round((float) $simpananGroup->sum(), 2);


    return [
        // Rincian Simpanan (Sesuai kategori di UI)
        'pokok'    => round((float) ($simpananGroup['pokok'] ?? 0), 2),
        'wajib'    => round((float) ($simpananGroup['wajib'] ?? 0), 2),
        'manasuka' => round((float) ($simpananGroup['manasuka'] ?? 0), 2),
        'total_simpanan' => $totalSimpanan,

    ];
}

}
