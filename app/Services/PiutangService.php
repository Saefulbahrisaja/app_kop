<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class PiutangService
{
    private function approvedLoanBalances()
    {
        $year = now()->year;
        return DB::table('pinjaman')
            ->leftJoin('cicilan', 'cicilan.loan_id', '=', 'pinjaman.id')
            ->whereNotNull('pinjaman.approved_at')
            ->whereYear('pinjaman.approved_at', $year)
            ->whereDate('pinjaman.approved_at', '<=', today())
            ->select('pinjaman.id', 'pinjaman.user_id', 'pinjaman.loan_type', 'pinjaman.amount')
            ->selectRaw(
                'SUM(CASE WHEN cicilan.paid_at IS NOT NULL AND YEAR(cicilan.paid_at) = ? AND DATE(cicilan.paid_at) <= ? THEN cicilan.amount ELSE 0 END) as paid_amount',
                [$year, today()->toDateString()]
            )
            ->groupBy('pinjaman.id', 'pinjaman.user_id', 'pinjaman.loan_type', 'pinjaman.amount')
            ->get();
    }

    public function summary()
    {
        $loans = $this->approvedLoanBalances();
        $totalPinjaman = round((float) $loans->sum(fn ($loan) => (float) $loan->amount), 2);
        $totalCicilan = round((float) $loans->sum(fn ($loan) => (float) $loan->paid_amount), 2);
        $sisaPiutang = round((float) $loans->sum(fn ($loan) => max(0, (float) $loan->amount - (float) $loan->paid_amount)), 2);

        return [
            'tahun' => now()->year,
            'total_pinjaman' => $totalPinjaman,
            'total_terbayar' => $totalCicilan,
            'sisa_piutang'   => $sisaPiutang,
        ];
    }

    public function grafikSisaPiutangBulanan($bulan = 12)
    {
        $monthCount = 12;
        $start = Carbon::now()->startOfYear();
        $end = Carbon::now()->endOfYear();
        $loans = DB::table('pinjaman')->whereNotNull('approved_at')
            ->whereYear('approved_at', $start->year)->whereDate('approved_at', '<=', today())
            ->get(['id', 'amount', 'approved_at']);
        $loanIds = $loans->pluck('id');
        $paidByLoan = $loanIds->isEmpty() ? collect() : DB::table('cicilan')
            ->whereIn('loan_id', $loanIds)->whereNotNull('paid_at')
            ->whereYear('paid_at', $start->year)->whereDate('paid_at', '<=', today())
            ->get(['loan_id', 'amount', 'paid_at'])->groupBy('loan_id');

        $balances = [];
        $principal = 0.0;
        foreach ($loans as $loan) $balances[$loan->id] = 0.0;

        $result = [];
        for ($offset = 0; $offset < $monthCount; $offset++) {
            $periodStart = $start->copy()->addMonthsNoOverflow($offset)->startOfMonth();
            if ($periodStart->gt($end)) break;
            $periodEnd = $periodStart->copy()->endOfMonth()->min(now());
            if ($periodEnd->lt($periodStart)) $periodEnd = $periodStart->copy()->endOfMonth();

            foreach ($loans as $loan) {
                $approval = Carbon::parse($loan->approved_at);
                if ($approval->betweenIncluded($periodStart, $periodEnd)) {
                    $balances[$loan->id] = (float) $loan->amount;
                    $principal += (float) $loan->amount;
                }
                foreach ($paidByLoan->get($loan->id, collect()) as $payment) {
                    if (Carbon::parse($payment->paid_at)->betweenIncluded($periodStart, $periodEnd)) {
                        $balances[$loan->id] = max(0, ($balances[$loan->id] ?? 0) - (float) $payment->amount);
                    }
                }
            }

            $outstanding = array_sum($balances);
            $result[] = [
                'periode' => $periodStart->format('Y-m'),
                'pinjaman' => round($principal, 2),
                'cicilan' => round(max(0, $principal - $outstanding), 2),
                'sisa_piutang' => round($outstanding, 2),
            ];
        }

        return $result;
    }

    public function grafikSisaPiutangPerAnggota()
{
    $loans = $this->approvedLoanBalances();
    $members = DB::table('user')
        ->whereIn('id', $loans->pluck('user_id')->unique())
        ->get(['id', 'full_name'])
        ->keyBy('id');

    return $loans->groupBy('user_id')->map(function ($memberLoans, $userId) use ($members) {
        $principal = round((float) $memberLoans->sum(fn ($loan) => (float) $loan->amount), 2);
        $paid = round((float) $memberLoans->sum(fn ($loan) => (float) $loan->paid_amount), 2);
        $balance = round((float) $memberLoans->sum(fn ($loan) => max(0, (float) $loan->amount - (float) $loan->paid_amount)), 2);

        return [
            'anggota_id' => $userId,
            'nama' => $members->get($userId)?->full_name,
            'total_pinjaman' => $principal,
            'terbayar' => $paid,
            'sisa_piutang' => $balance,
        ];
    })->filter(fn ($row) => $row['sisa_piutang'] > 0)
        ->sortByDesc('sisa_piutang')
        ->values();
}

public function proyeksiPiutangByDueDate($bulanKeDepan = 6)
{
    $start = Carbon::now()->startOfMonth();
    $end   = Carbon::now()->endOfYear();
    $monthCount = $end->month - $start->month + 1;

    $data = DB::table('cicilan')
        ->join('pinjaman', 'pinjaman.id', '=', 'cicilan.loan_id')
        ->selectRaw("
            DATE_FORMAT(cicilan.due_date, '%Y-%m') as periode,
            SUM(cicilan.amount) as total
        ")
        ->whereNull('cicilan.paid_at')
        ->whereNotNull('pinjaman.approved_at')
        ->whereYear('pinjaman.approved_at', now()->year)
        ->whereDate('pinjaman.approved_at', '<=', today())
        ->whereDate('cicilan.due_date', '>=', $start->toDateString())
        ->whereDate('cicilan.due_date', '<=', $end->toDateString())
        ->groupBy('periode')
        ->orderBy('periode')
        ->get();

    // Pastikan semua bulan muncul (walau nol)
    $result = [];
    for ($i = 0; $i < $monthCount; $i++) {
        $periode = $start->copy()->addMonths($i)->format('Y-m');

        $row = $data->firstWhere('periode', $periode);

        $result[] = [
            'periode' => $periode,
            'piutang_jatuh_tempo' => round((float) ($row->total ?? 0), 2),
        ];
    }

    return $result;
}

}
