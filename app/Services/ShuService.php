<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

class ShuService
{
    /** Current calendar-year SHU balance: approved member SHU minus expenses. */
    public function ringkasan(): array
    {
        $tahun = now()->year;

        $pendapatan = round((float) DB::table('pendapatan')
            ->where('status', 'APPROVED')
            ->where('type', 'SHU')
            ->whereNotNull('approved_at')
            ->whereYear('approved_at', $tahun)
            ->sum('amount'), 2);

        $pengeluaran = round((float) DB::table('expense')
            ->whereNotNull('approved_at')
            ->whereYear('approved_at', $tahun)
            ->sum('amount'), 2);

        return [
            'tahun' => $tahun,
            'pendapatan_shu' => $pendapatan,
            'pengeluaran' => $pengeluaran,
            'sisa_shu' => round($pendapatan - $pengeluaran, 2),
        ];
    }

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
            'shu_anggota'   => round((float) $jasaPinjaman, 2),
            // Keep the old response key for existing report clients.
            'jasa_pinjaman' => round((float) $jasaPinjaman, 2),
            'administrasi'  => 0.0,
            'total_pendapatan' => round((float) $jasaPinjaman, 2),
            'total'         => round((float) $jasaPinjaman, 2),
        ];
    }

    public function biaya($from, $to): array
    {
        $operasional = DB::table('expense')
            ->whereDate('approved_at', '>=', $from)
            ->whereDate('approved_at', '<=', $to)
            ->sum('amount');

        return [
            'operasional' => round((float) $operasional, 2),
            'total'       => round((float) $operasional, 2),
        ];
    }

    public function hitungSHU(array $pendapatan, array $biaya): float
    {
        return round((float) $pendapatan['total'] - (float) $biaya['total'], 2);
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
