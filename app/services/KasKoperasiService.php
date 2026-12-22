<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class KasKoperasiService
{

    public function saldoAwal($tanggal)
    {
        // ==========================
        // INFLOW
        // ==========================

        $simpanan = DB::table('simpanan')
            ->whereNotNull('paid_at')
            ->whereNotNull('approved_at')
            ->where('amount', '>', 0)
            ->whereDate('paid_at', '<', $tanggal)
            ->sum('amount');

        $cicilan = DB::table('cicilan')
            ->join('pinjaman', 'pinjaman.id', '=', 'cicilan.loan_id')
            ->whereNotNull('cicilan.paid_at')
            ->whereNotNull('pinjaman.approved_at')
            ->whereDate('cicilan.paid_at', '<', $tanggal)
            ->sum('cicilan.amount');

        $pendapatan = DB::table('pendapatan')
            ->where('status', 'APPROVED')
            ->where('type', 'SHU')
            ->whereNotNull('approved_at')
            ->whereDate('approved_at', '<', $tanggal)
            ->sum('amount');

        // ==========================
        // OUTFLOW
        // ==========================

        $pinjaman = DB::table('pinjaman')
            ->whereNotNull('approved_at')
            ->whereDate('approved_at', '<', $tanggal)
            ->sum('amount');

        $expense = DB::table('expense')
            ->whereDate('approved_at', '<', $tanggal)
            ->sum('amount');

        $withdrawal = DB::table('tarik_simpanan')
            ->where('status', 'PAID')
            ->whereNotNull('paid_at')
            ->whereDate('paid_at', '<', $tanggal)
            ->sum('amount');

        return round((float) (

            ($simpanan + $cicilan + $pendapatan)

            -

            ($pinjaman + $expense + $withdrawal)

        ), 2);
    }
    private function totalSimpanan()
    {
        return (float) DB::table('simpanan')
            ->whereNotNull('paid_at')
            ->whereNotNull('approved_at')
            ->where('amount', '>', 0)
            ->sum('amount');
    }

    private function totalCicilan()
    {
        return (float) DB::table('cicilan')
            ->join('pinjaman', 'pinjaman.id', '=', 'cicilan.loan_id')
            ->whereNotNull('cicilan.paid_at')
            ->whereNotNull('pinjaman.approved_at')
            ->sum('cicilan.amount');
    }
    private function totalPinjaman()
    {
        return (float) DB::table('pinjaman')
            ->whereNotNull('approved_at')
            ->sum('amount');
    }

    private function totalExpense()
    {
        return (float) DB::table('expense')
            ->sum('amount');
    }
    private function totalWithdrawal()
    {
        return (float) DB::table('tarik_simpanan')
            ->where('status', 'PAID')
            ->whereNotNull('paid_at')
            ->sum('amount');
    }

    private function totalPendapatan()
    {
        return (float) DB::table('pendapatan')
            ->where('status', 'APPROVED')
            ->where('type', 'SHU')
            ->whereNotNull('approved_at')
            ->sum('amount');
    }

    public function kasSummary()
    {
        $simpanan    = round($this->totalSimpanan(), 2);
        $cicilan     = round($this->totalCicilan(), 2);
        $pendapatan  = round($this->totalPendapatan(), 2);

        $pinjaman    = round($this->totalPinjaman(), 2);
        $expense     = round($this->totalExpense(), 2);
        $withdrawal  = round($this->totalWithdrawal(), 2);

        // Semua pemasukan
        $inflow = round($simpanan + $cicilan + $pendapatan, 2);

        // Semua pengeluaran
        $outflow = round($pinjaman + $expense + $withdrawal, 2);

        // Saldo kas
        $saldo = round($inflow - $outflow, 2);

        return [

            "simpanan"    => $simpanan,
            "cicilan"     => $cicilan,
            "pendapatan"  => $pendapatan,
            "pendapatan_shu_anggota" => $pendapatan,
            "pinjaman"    => $pinjaman,
            "expense"     => $expense,
            "withdrawal"  => $withdrawal,
            "inflow"      => $inflow,
            "outflow"     => $outflow,
            "saldo"       => $saldo

        ];
    }

    /** Cash transactions recorded from January 1 through today. */
    public function kasSummaryTahunIni(): array
    {
        $start = now()->startOfYear();
        $end = now()->endOfDay();

        $simpanan = round((float) DB::table('simpanan')
            ->whereNotNull('paid_at')->whereNotNull('approved_at')
            ->where('amount', '>', 0)->whereBetween('paid_at', [$start, $end])
            ->sum('amount'), 2);

        $cicilan = round((float) DB::table('cicilan')
            ->join('pinjaman', 'pinjaman.id', '=', 'cicilan.loan_id')
            ->whereNotNull('pinjaman.approved_at')->whereNotNull('cicilan.paid_at')
            ->whereBetween('cicilan.paid_at', [$start, $end])
            ->sum('cicilan.amount'), 2);

        $pendapatanShu = round((float) DB::table('pendapatan')
            ->where('status', 'APPROVED')->where('type', 'SHU')
            ->whereNotNull('approved_at')->whereBetween('approved_at', [$start, $end])
            ->sum('amount'), 2);

        $pinjaman = round((float) DB::table('pinjaman')
            ->whereNotNull('approved_at')->whereBetween('approved_at', [$start, $end])
            ->sum('amount'), 2);

        $pengeluaran = round((float) DB::table('expense')
            ->whereNotNull('approved_at')->whereBetween('approved_at', [$start, $end])
            ->sum('amount'), 2);

        $penarikan = round((float) DB::table('tarik_simpanan')
            ->where('status', 'PAID')->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$start, $end])
            ->sum('amount'), 2);

        $inflow = round($simpanan + $cicilan + $pendapatanShu, 2);
        $outflow = round($pinjaman + $pengeluaran + $penarikan, 2);

        return [
            'tahun' => now()->year,
            'simpanan' => $simpanan,
            'cicilan' => $cicilan,
            'pendapatan_shu' => $pendapatanShu,
            'pinjaman' => $pinjaman,
            'pengeluaran' => $pengeluaran,
            'penarikan' => $penarikan,
            'inflow' => $inflow,
            'outflow' => $outflow,
            'arus_bersih' => round($inflow - $outflow, 2),
        ];
    }

    public function statusKas()
    {
        $saldo = $this->kasSummary()['saldo'];
        if ($saldo < 0) {
            return [
                "saldo" => $saldo,
                "status" => "KRITIS",
                "color" => "RED"
            ];
        }

        if ($saldo <= 10000000) {
            return [
                "saldo" => $saldo,
                "status" => "WASPADA",
                "color" => "ORANGE"
            ];
        }
        return [
            "saldo" => $saldo,
            "status" => "AMAN",
            "color" => "GREEN"

        ];
    }

    public function kasSummaryAkuntansi()
    {
        $kas = $this->kasSummary();

        return [
            "saldo_kas"      => $kas["saldo"],
            "pendapatan_shu" => $kas["pendapatan"],
            "pendapatan_shu_anggota" => $kas["pendapatan"],
            "pengeluaran"    => $kas["expense"],
            "withdrawal"     => $kas["withdrawal"],
            "saldo_bersih"   => $kas["saldo"]

        ];
    }

    private function inflowPeriode(Carbon $start, Carbon $end)
    {
        $simpanan = DB::table('simpanan')
            ->selectRaw("
                DATE_FORMAT(paid_at,'%Y-%m') periode,
                SUM(amount) total
            ")
            ->whereNotNull('paid_at')
            ->whereNotNull('approved_at')
            ->where('amount', '>', 0)
            ->whereBetween('paid_at', [$start, $end])
            ->groupBy('periode');

        $cicilan = DB::table('cicilan')
            ->join('pinjaman', 'pinjaman.id', '=', 'cicilan.loan_id')
            ->selectRaw("
                DATE_FORMAT(cicilan.paid_at,'%Y-%m') periode,
                SUM(cicilan.amount) total
            ")
            ->whereNotNull('cicilan.paid_at')
            ->whereNotNull('pinjaman.approved_at')
            ->whereBetween('cicilan.paid_at', [$start, $end])
            ->groupBy('periode');

        $pendapatan = DB::table('pendapatan')
            ->selectRaw("
                DATE_FORMAT(approved_at,'%Y-%m') periode,
                SUM(amount) total
            ")
            ->where('status', 'APPROVED')
            ->where('type', 'SHU')
            ->whereNotNull('approved_at')
            ->whereDate('approved_at', '>=', $start->toDateString())
            ->whereDate('approved_at', '<=', $end->toDateString())
            ->groupByRaw("DATE_FORMAT(approved_at,'%Y-%m')");

        return DB::query()
            ->fromSub(

                $simpanan
                    ->unionAll($cicilan)
                    ->unionAll($pendapatan),

                'x'

            )

            ->selectRaw("
                periode,
                SUM(total) inflow
            ")

            ->groupBy('periode')

            ->pluck('inflow', 'periode');
    }

    private function outflowPeriode(Carbon $start, Carbon $end)
    {

        $pinjaman = DB::table('pinjaman')
            ->selectRaw("
            DATE_FORMAT(approved_at,'%Y-%m') periode,
            SUM(amount) total
        ")
            ->whereNotNull('approved_at')
            ->whereBetween('approved_at', [$start, $end])
            ->groupBy('periode');

        $expense = DB::table('expense')
            ->selectRaw("
            DATE_FORMAT(approved_at,'%Y-%m') periode,
            SUM(amount) total
        ")
            ->whereBetween('approved_at', [$start, $end])
            ->groupBy('periode');

        $withdrawal = DB::table('tarik_simpanan')
            ->selectRaw("
            DATE_FORMAT(paid_at,'%Y-%m') periode,
            SUM(amount) total
        ")
            ->where('status', 'PAID')
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$start, $end])
            ->groupBy('periode');

        return DB::query()

            ->fromSub(

                $pinjaman
                    ->unionAll($expense)
                    ->unionAll($withdrawal),
                'x'

            )

            ->selectRaw("
            periode,
            SUM(total) outflow
        ")

            ->groupBy('periode')

            ->pluck('outflow', 'periode');
    }


    public function saldoAkhir()
    {
        return $this->kasSummary()['saldo'];
    }


    /**
     * ============================
     * INFLOW PER BULAN
     * ============================
     */
    public function inflowBulanan($bulan = 12)
    {
        $start = now()
            ->subMonths($bulan - 1)
            ->startOfMonth();

        $end = now()->endOfMonth();

        return $this->inflowPeriode(
            $start,
            $end
        );
    }


    /**
     * ============================
     * OUTFLOW PER BULAN
     * ============================
     */
    public function outflowBulanan($bulan = 12)
    {
        $start = now()
            ->subMonths($bulan - 1)
            ->startOfMonth();

        $end = now()->endOfMonth();

        return $this->outflowPeriode(
            $start,
            $end
        );
    }
    /**
     * ============================
     * GABUNG SEMUA UNTUK GRAFIK
     * ============================
     */
    public function grafikKas($bulan = 12)
    {

        $start = now()
            ->subMonths($bulan - 1)
            ->startOfMonth();

        $end = now()->endOfMonth();

        $saldo = $this->saldoAwal($start);

        $inflow = $this->inflowPeriode(
            $start,
            $end
        );

        $outflow = $this->outflowPeriode(
            $start,
            $end
        );

        $periode = [];

        $date = $start->copy();

        while ($date <= $end) {

            $periode[] = $date->format('Y-m');

            $date->addMonth();
        }

        $hasil = [];

        foreach ($periode as $p) {

            $masuk = round((float) ($inflow[$p] ?? 0), 2);

            $keluar = round((float) ($outflow[$p] ?? 0), 2);

            $saldo = round($saldo + $masuk - $keluar, 2);

            $hasil[] = [

                "periode" => $p,

                "inflow" => $masuk,

                "outflow" => $keluar,

                "saldo" => round($saldo, 2)

            ];
        }

        return [

            "saldo_awal" => $this->saldoAwal($start),

            "data" => $hasil

        ];
    }

    public function grafikKasTahunan($tahun = null)
    {

        $tahun = $tahun ?? now()->year;

        $start = Carbon::create($tahun, 1, 1)->startOfDay();
        $end = Carbon::create($tahun, 12, 31)->endOfDay();

        $saldo = $this->saldoAwal($start);

        $inflow = $this->inflowPeriode(
            $start,
            $end
        );

        $outflow = $this->outflowPeriode(
            $start,
            $end
        );

        $data = [];

        for ($i = 1; $i <= 12; $i++) {

            $periode = sprintf(
                "%04d-%02d",
                $tahun,
                $i
            );

            $masuk = round((float) ($inflow[$periode] ?? 0), 2);

            $keluar = round((float) ($outflow[$periode] ?? 0), 2);

            $saldo = round($saldo + $masuk, 2);

            $saldo = round($saldo - $keluar, 2);

            $data[] = [

                "periode" => $periode,
                "inflow" => $masuk,
                "outflow" => $keluar,
                "saldo" => round($saldo, 2)

            ];
        }

        return [

            "saldo_awal" => $this->saldoAwal($start),

            "data" => $data

        ];
    }

    public function saldoRealtime()
    {
        return $this->kasSummary();
    }

    public function statusSaldo($saldo)
    {
        if ($saldo < 0) {
            return [
                'saldo' => $saldo,
                'status' => 'KRITIS',
                'color' => 'RED',
            ];
        } elseif ($saldo <= 10000000) {
            return [
                'saldo' => $saldo,
                'status' => 'WASPADA',
                'color' => 'ORANGE',
            ];
        }

        return [
            'saldo' => $saldo,
            'status' => 'AMAN',
            'color' => 'GREEN',
        ];
    }
}
