<?php

namespace App\Services;

use App\Models\ModelSimpanan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SimpananAutoService
{
    /**
     * ===============================
     * SIMPANAN POKOK (1x SEUMUR HIDUP)
     * ===============================
     */
    public function ensurePokok(int $userId): void
    {
        // POKOK TIDAK TERIKAT TAHUN
        ModelSimpanan::firstOrCreate(
            [
                'user_id' => $userId,
                'type'    => 'pokok',
            ],
            [
                // period boleh diisi tanggal daftar / created_at
                'period'  => now(), 
                'paid_at' => null,
            ]
        );
    }

    public function ensureManasuka(int $userId): void
    {
        // Cari manasuka yang masih AKTIF (belum dibayar)
        $active = ModelSimpanan::where('user_id', $userId)
            ->where('type', 'manasuka')
            ->whereNull('paid_at')
            ->first();

        // Jika masih ada yang aktif → JANGAN buat baru
        if ($active) {
            return;
        }

        // Jika tidak ada / yang lama sudah paid → buat baru
        ModelSimpanan::create([
            'user_id' => $userId,
            'type'    => 'manasuka',
            'period'  => now(),   // bebas, tidak dipakai logika periode
            'paid_at' => null,
        ]);
    }


    /**
     * ===============================
     * SIMPANAN WAJIB (BERDASARKAN PERIODE JENIS SIMPANAN)
     * ===============================
     */
    public function ensureWajibPeriods(int $userId): int
    {
        $created = 0;
        // The newest WAJIB period in the master table is the active generation
        // period. Older rows remain as historical configurations.
        $config = DB::table('jenis_simpanan')
            ->where('code', 'WAJIB')
            ->where('mandatory', 1)
            ->whereNotNull('periode')
            ->orderByDesc('periode')
            ->orderByDesc('id')
            ->first(['periode', 'amount']);

        if (!$config) {
            return 0;
        }

        $year = (int) $config->periode;
        $start = Carbon::create($year, 1, 1)->startOfMonth();
        $end = $start->copy()->endOfYear();

        // Regeneration synchronizes generated unpaid bills with the current
        // master amount. Paid records preserve the amount that was collected.
        ModelSimpanan::where('user_id', $userId)
            ->where('type', 'wajib')
            ->whereNull('paid_at')
            ->whereBetween('period', [$start->toDateString(), $end->toDateString()])
            ->update(['amount' => (float) $config->amount]);

        $existing = ModelSimpanan::where('user_id', $userId)
            ->where('type', 'wajib')
            ->whereBetween('period', [$start->toDateString(), $end->toDateString()])
            ->pluck('period')
            ->map(fn ($period) => Carbon::parse($period)->startOfMonth()->format('Y-m'))
            ->all();
        $existing = array_fill_keys($existing, true);

        for ($offset = 0; $offset < 12; $offset++) {
            $period = $start->copy()->addMonthsNoOverflow($offset)->startOfMonth();
            if (isset($existing[$period->format('Y-m')])) {
                continue;
            }

            // Skip a concurrent duplicate if another request generated this month first.
            $created += ModelSimpanan::insertOrIgnore([
                'user_id' => $userId,
                'type' => 'wajib',
                'amount' => (float) $config->amount,
                'period' => $period->toDateString(),
                'paid_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $created;
    }
}
