<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class LaporanSimpananAnggotaService
{
    public function rows()
    {
        $members = DB::table('user')
            ->where('role', 'MEMBER')
            ->select('id', 'full_name', 'tanggal_gabung', 'created_at')
            ->orderBy('full_name')
            ->get();

        $savings = DB::table('simpanan')
            ->whereNotNull('paid_at')
            ->whereNotNull('approved_at')
            ->select('user_id', 'type', DB::raw('SUM(amount) as total'))
            ->groupBy('user_id', 'type')
            ->get()
            ->groupBy('user_id');

        $perLoan = DB::table('pinjaman')
            ->leftJoin('cicilan', 'cicilan.loan_id', '=', 'pinjaman.id')
            ->whereNotNull('pinjaman.approved_at')
            ->select(
                'pinjaman.id',
                'pinjaman.user_id',
                'pinjaman.loan_type',
                'pinjaman.amount as total_pinjaman',
                DB::raw('SUM(CASE WHEN cicilan.paid_at IS NOT NULL THEN cicilan.amount ELSE 0 END) as total_dibayar')
            )
            ->groupBy('pinjaman.id', 'pinjaman.user_id', 'pinjaman.loan_type', 'pinjaman.amount');

        $loans = DB::query()->fromSub($perLoan, 'approved_loans')
            ->select(
                'user_id',
                'loan_type',
                DB::raw('SUM(total_pinjaman) as total_pinjaman'),
                DB::raw('SUM(total_dibayar) as total_dibayar')
            )
            ->groupBy('user_id', 'loan_type')
            ->get()
            ->groupBy('user_id');

        return $members->map(function ($member) use ($savings, $loans) {
            $memberSavings = $savings->get($member->id, collect())->keyBy('type');
            $memberLoans = $loans->get($member->id, collect());
            $pokok = (float) ($memberSavings->get('pokok')->total ?? 0);
            $wajib = (float) ($memberSavings->get('wajib')->total ?? 0);
            $manasuka = (float) ($memberSavings->get('manasuka')->total ?? 0);

            $loanBalance = function (string $type) use ($memberLoans): float {
                $loan = $memberLoans->firstWhere('loan_type', $type);
                return $loan
                    ? max(0, (float) $loan->total_pinjaman - (float) $loan->total_dibayar)
                    : 0;
            };

            return [
                'nama' => $member->full_name,
                'tahun_masuk' => $member->tanggal_gabung
                    ? (int) substr($member->tanggal_gabung, 0, 4)
                    : (int) date('Y', strtotime($member->created_at)),
                'simpanan_pokok' => $pokok,
                'simpanan_wajib' => $wajib,
                'simpanan_manasuka' => $manasuka,
                'total_simpanan' => $pokok + $wajib + $manasuka,
                'sisa_pinjaman_reguler' => $loanBalance('REGULER'),
                'dantal' => $loanBalance('TALANGAN'),
            ];
        })->values();
    }
}
