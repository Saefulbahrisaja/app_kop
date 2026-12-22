<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\SimpananService;
use App\Services\PiutangService;
use App\Models\ModelUser;
use App\Models\ModelCicilan;
use Carbon\Carbon;
use App\Services\KasKoperasiService;
use App\Services\StatusSaldoService;
use App\Services\ShuService;

class BendaharaController extends Controller
{
    /**
     * ======================
     * DASHBOARD UTAMA
     * ======================
     */
    public function dashboard(
        KasKoperasiService $kas,
        PiutangService $piutang,
        SimpananService $simpanan,
        StatusSaldoService $statusSaldoService,
        ShuService $shuService
    ) {

        $kasData = $kas->kasSummary();
        $kasTahun = $kas->kasSummaryTahunIni();
        $kasAkuntansi = $kas->kasSummaryAkuntansi();
        $piutangData = $piutang->summary();
        $simpananData = $simpanan->summary();
        $statusSaldo = $statusSaldoService->hitung(
            $kasAkuntansi['saldo_bersih'],
            $piutangData['sisa_piutang']

        );
        $shuData = $shuService->ringkasan();

        return response()->json([

            "simpanan" => [
                "pokok"    => (float)($simpananData["pokok"] ?? 0),
                "wajib"    => (float)($simpananData["wajib"] ?? 0),
                "manasuka" => (float)($simpananData["manasuka"] ?? 0),

            ],

            "kas" => [

                "saldo_cakupan" => "akumulatif",
                "arus_cakupan" => "tahun_berjalan",
                "saldo"       => $kasData["saldo"],
                "tahun"       => $kasTahun["tahun"],
                "inflow"      => $kasTahun["inflow"],
                "outflow"     => $kasTahun["outflow"],
                "pinjaman"    => $kasTahun["pinjaman"],
                "pengeluaran" => $kasTahun["pengeluaran"],
                "penarikan"   => $kasTahun["penarikan"],
                "inflow_akumulatif" => $kasData["inflow"],
                "outflow_akumulatif" => $kasData["outflow"],
                "pengeluaran_akumulatif" => $kasData["expense"],

            ],

            "piutang" => [
                "tahun" => $piutangData["tahun"],
                "cakupan" => "pinjaman_disetujui_tahun_berjalan",
                "total_pinjaman" => (float)$piutangData["total_pinjaman"],
                "terbayar"       => (float)$piutangData["total_terbayar"],
                "sisa"           => (float)$piutangData["sisa_piutang"],

            ],

            "kas_akuntansi" => [

                "saldo_kas"      => $kasAkuntansi["saldo_kas"],
                "saldo_kas_akumulatif" => $kasAkuntansi["saldo_kas"],
                // Legacy dashboard fields used for the SHU panel are current-year values.
                "tahun_shu"      => $shuData["tahun"],
                "pendapatan_shu" => $shuData["pendapatan_shu"],
                "pendapatan_shu_anggota" => $shuData["pendapatan_shu"],
                "pengeluaran"    => $shuData["pengeluaran"],
                // Keep lifetime cash totals available under explicit names.
                "pendapatan_shu_akumulatif" => $kasAkuntansi["pendapatan_shu"],
                "pengeluaran_akumulatif" => $kasAkuntansi["pengeluaran"],
                "penarikan"      => $kasTahun["penarikan"],
                "arus_bersih_tahun_ini" => $kasTahun["arus_bersih"],
                "saldo_bersih"   => $kasAkuntansi["saldo_bersih"],
                "saldo_bersih_akumulatif" => $kasAkuntansi["saldo_bersih"],
                "sisa_shu"       => $shuData["sisa_shu"]

            ],

            "shu" => $shuData,
            "pendapatan_shu_tahun_ini" => $shuData["pendapatan_shu"],
            "pengeluaran_shu_tahun_ini" => $shuData["pengeluaran"],
            "sisa_shu" => $shuData["sisa_shu"],

            "status_saldo" => $statusSaldo

        ]);
    }

    public function grafikSisaPiutang(PiutangService $piutang)
    {
        return response()->json([
            'data' => $piutang->grafikSisaPiutangBulanan(12)
        ]);
    }

    public function tunggakan()
    {
        $start = Carbon::now()->startOfMonth();
        $end   = Carbon::now()->endOfMonth();

        // SIMPANAN WAJIB
        $tunggakanSimpanan = ModelUser::where('role', 'MEMBER')
            ->where('status', 'active')
            ->whereDoesntHave('savings', function ($q) use ($start) {
                $q->where('type', 'wajib')
                    ->whereDate('period', $start->toDateString())
                    ->whereNotNull('paid_at')
                    ->whereNotNull('approved_at');
            })
            ->get(['id', 'full_name'])
            ->map(fn($u) => [
                'anggota_id' => $u->id,
                'nama' => $u->full_name,
                'jenis' => 'SIMPANAN_WAJIB'
            ]);

        // CICILAN

        $tunggakanCicilan = ModelCicilan::whereNull('paid_at')
            ->whereDate('due_date', '<', Carbon::today())
            ->whereHas('loan', fn ($q) => $q->where('status', 'APPROVED')->whereHas('user'))
            ->with([
                'loan:id,user_id,loan_type,term_months,status',
                'loan.user:id,full_name'
            ])
            ->get()
            ->map(function ($c) {
                return [
                    'anggota_id' => $c->loan->user->id,
                    'nama'       => $c->loan->user->full_name,
                    'jenis'      => 'CICILAN_PINJAMAN',
                    'cicilan'    => [
                        'nominal'     => (float) $c->amount,
                        'jatuh_tempo' => $c->due_date->format('Y-m-d'),
                        'hari_telat'  => $c->due_date->diffInDays(now()), // ✅ SELALU POSITIF
                    ]
                ];
            });

        return response()->json([
            'periode' => $start->format('Y-m'),
            'summary' => [
                'simpanan_wajib' => $tunggakanSimpanan->count(),
                'cicilan' => $tunggakanCicilan->count(),
                'total' => $tunggakanSimpanan->count() + $tunggakanCicilan->count(),
            ],
            'total_nominal' => (float) $tunggakanCicilan->sum(fn ($row) => $row['cicilan']['nominal']),
            'data' => [
                'simpanan_wajib' => $tunggakanSimpanan,
                'cicilan' => $tunggakanCicilan,
            ]
        ]);
    }

    /**
     * ======================
     * SALDO SIMPANAN PER ANGGOTA
     * ======================
     */
    public function saldoSimpanan()
    {
        $data = ModelUser::where('role', 'MEMBER')
            ->with(['savings' => fn($q) => $q->whereNotNull('paid_at')->whereNotNull('approved_at')])
            ->get()
            ->map(function ($u) {

                $wajib = $u->savings->where('type', 'wajib')->sum('amount');
                $manasuka = $u->savings->where('type', 'manasuka')->sum('amount');
                $pokok = $u->savings->where('type', 'pokok')->sum('amount');

                return [
                    'anggota_id' => $u->id,
                    'nama' => $u->full_name,
                    'simpanan' => [
                        'wajib' => $wajib,
                        'manasuka' => $manasuka,
                        'pokok' => $pokok,
                        'total' => $wajib + $manasuka + $pokok,
                    ]
                ];
            });

        return response()->json([
            'total_anggota' => $data->count(),
            'data' => $data
        ]);
    }

    /**
     * ======================
     * GRAFIK KAS TAHUNAN
     * ======================
     */
    public function grafikKasTahunan(
        Request $request,
        KasKoperasiService $service
    ) {

        return response()->json(

            $service->grafikKasTahunan(

                $request->tahun ?? now()->year

            )

        );
    }

    public function grafikSisaPiutangPerAnggota(PiutangService $piutang)
    {
        return response()->json([
            'data' => $piutang->grafikSisaPiutangPerAnggota()
        ]);
    }

    public function proyeksiPiutang(Request $request, PiutangService $piutang)
    {
        $bulan = $request->get('bulan', 6); // default 6 bulan ke depan

        return response()->json([
            'data' => $piutang->proyeksiPiutangByDueDate($bulan)
        ]);
    }

    public function kasSummary(
        KasKoperasiService $kas
    ) {

        return response()->json([

            "success" => true,
            "data" => $kas->kasSummary()

        ]);
    }
}
