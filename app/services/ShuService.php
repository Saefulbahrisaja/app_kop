<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

class ShuService
{
    public function pendapatan($from, $to): array
    {
        // Cicilan adalah pengembalian pokok, bukan pendapatan jasa.
        // SHU input yang sudah disetujui menjadi sumber pendapatan jasa.
        $jasaPinjaman = DB::table('pendapatan')
            ->where('status', 'APPROVED')
            ->where('type', 'SHU')
            ->whereNotNull('approved_at')
            ->whereDate('approved_at', '>=', $from)
            ->whereDate('approved_at', '<=', $to)
            ->sum('amount');

        return [
            'shu_anggota'   => (float) $jasaPinjaman,
            // Keep the old response key for existing report clients.
            'jasa_pinjaman' => (float)$jasaPinjaman,
            'administrasi'  => 0.0,
            'total_pendapatan' => (float) $jasaPinjaman,
            'total'         => (float) $jasaPinjaman,
        ];
    }

    public function biaya($from, $to): array
    {
        $operasional = DB::table('expense')
            ->whereDate('approved_at', '>=', $from)
            ->whereDate('approved_at', '<=', $to)
            ->sum('amount');

        return [
            'operasional' => (float)$operasional,
            'total'       => (float)$operasional,
        ];
    }

    public function hitungSHU(array $pendapatan, array $biaya): float
    {
        return (float)($pendapatan['total'] - $biaya['total']);
    }

    public function pembagian(float $shu): array
    {
        return [
            'jasa_anggota' => $shu * 0.40,
            'cadangan'     => $shu * 0.25,
            'pengurus'     => $shu * 0.20,
            'pendidikan'   => $shu * 0.05,
            'sosial'       => $shu * 0.05,
            'pembangunan'  => $shu * 0.05,
        ];
    }
}
