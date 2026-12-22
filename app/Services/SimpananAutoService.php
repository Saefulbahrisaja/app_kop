<?php

namespace App\Services;

use App\Models\ModelSimpanan;
use Carbon\Carbon;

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
     * SIMPANAN WAJIB (JAN–DES TAHUN AKTIF)
     * ===============================
     */
    public function ensureWajibPeriods(int $userId): int
    {
        // During December, prepare the coming calendar year; otherwise use the
        // current calendar year. This makes January through December available.
        $targetYear = now()->month === 12 ? now()->year + 1 : now()->year;
        $start = Carbon::create($targetYear, 1, 1)->startOfMonth();
        $end = Carbon::create($targetYear, 12, 1)->startOfMonth();
        $existing = ModelSimpanan::where('user_id', $userId)
            ->where('type', 'wajib')
            ->whereBetween('period', [$start->toDateString(), $end->toDateString()])
            ->pluck('period')
            ->map(fn ($period) => Carbon::parse($period)->startOfMonth()->format('Y-m'))
            ->all();
        $existing = array_fill_keys($existing, true);
        $created = 0;

        for ($offset = 0; $offset < 12; $offset++) {
            $period = $start->copy()->addMonthsNoOverflow($offset)->startOfMonth();
            if (isset($existing[$period->format('Y-m')])) {
                continue;
            }

            // Skip a concurrent duplicate if another request generated this month first.
            $inserted = ModelSimpanan::insertOrIgnore([
                'user_id' => $userId,
                'type' => 'wajib',
                'amount' => 0,
                'period' => $period->toDateString(),
                'paid_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $created += $inserted;
        }

        return $created;
    }
}
