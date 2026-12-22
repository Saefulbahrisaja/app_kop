<?php

namespace App\Http\Controllers;

use App\Models\ModelPinjaman;
use App\Services\KasKoperasiService;
use App\Services\SimpananService;
use App\Services\PiutangService;
use App\Services\StatusSaldoService;
use App\Services\ShuService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnggotaDashboardController extends Controller
{
    public function show(
        Request $request,
        KasKoperasiService $kas,
        SimpananService $simpanan,
        PiutangService $piutang,
        StatusSaldoService $statusSaldoService,
        ShuService $shuService
    )
    {
        $user = $request->user();
        $kasData = $kas->kasSummary();
        $kasTahun = $kas->kasSummaryTahunIni();
        $kasAkuntansi = $kas->kasSummaryAkuntansi();
        $simpananData = $simpanan->summary();
        $piutangData = $piutang->summary();
        $statusSaldo = $statusSaldoService->hitung($kasAkuntansi['saldo_bersih'], $piutangData['sisa_piutang']);
        $shuData = $shuService->ringkasan();
        $latestLoan = ModelPinjaman::where('user_id', $user->id)
            ->latest('created_at')
            ->first();

        $ratBase = DB::table('rat_informasi')->where('is_published', true);
        $ratTerakhir = (clone $ratBase)->whereDate('tanggal_rat', '<=', today())
            ->orderByDesc('tanggal_rat')->first();
        $ratBerikutnya = (clone $ratBase)->whereDate('tanggal_rat', '>', today())
            ->orderBy('tanggal_rat')->first();

        return response()->json([
            'success' => true,
            'saldo_koperasi' => [
                'saldo' => (float) $kas->saldoAkhir(),
                'diperbarui_pada' => now()->toIso8601String(),
            ],
            'pengajuan_terbaru' => $latestLoan ? [
                'id' => $latestLoan->id,
                'jenis' => $latestLoan->loan_type,
                'jumlah' => (float) $latestLoan->amount,
                'tenor_bulan' => (int) $latestLoan->term_months,
                'status' => $latestLoan->status,
                'catatan' => $latestLoan->note,
                'diajukan_pada' => $latestLoan->created_at?->toIso8601String(),
            ] : null,
            'rat' => [
                'terakhir' => $ratTerakhir,
                'berikutnya' => $ratBerikutnya,
            ],
            'shu' => $shuData,
            'pendapatan_shu_tahun_ini' => $shuData['pendapatan_shu'],
            'pengeluaran_shu_tahun_ini' => $shuData['pengeluaran'],
            'sisa_shu' => $shuData['sisa_shu'],
            // Retain the existing dashboard summary fields consumed by clients.
            'simpanan' => [
                'pokok' => (float) ($simpananData['pokok'] ?? 0),
                'wajib' => (float) ($simpananData['wajib'] ?? 0),
                'manasuka' => (float) ($simpananData['manasuka'] ?? 0),
            ],
            'kas' => [
                'saldo_cakupan' => 'akumulatif',
                'arus_cakupan' => 'tahun_berjalan',
                'saldo' => $kasData['saldo'],
                'tahun' => $kasTahun['tahun'],
                'inflow' => $kasTahun['inflow'],
                'outflow' => $kasTahun['outflow'],
                'pinjaman' => $kasTahun['pinjaman'],
                'pengeluaran' => $kasTahun['pengeluaran'],
                'penarikan' => $kasTahun['penarikan'],
                'inflow_akumulatif' => $kasData['inflow'],
                'outflow_akumulatif' => $kasData['outflow'],
                'pengeluaran_akumulatif' => $kasData['expense'],
            ],
            'piutang' => [
                'tahun' => $piutangData['tahun'],
                'cakupan' => 'pinjaman_disetujui_tahun_berjalan',
                'total_pinjaman' => (float) $piutangData['total_pinjaman'],
                'terbayar' => (float) $piutangData['total_terbayar'],
                'sisa' => (float) $piutangData['sisa_piutang'],
            ],
            'kas_akuntansi' => [
                'saldo_kas' => $kasAkuntansi['saldo_kas'],
                'saldo_kas_akumulatif' => $kasAkuntansi['saldo_kas'],
                'tahun_shu' => $shuData['tahun'],
                'pendapatan_shu' => $shuData['pendapatan_shu'],
                'pendapatan_shu_anggota' => $shuData['pendapatan_shu'],
                'pengeluaran' => $shuData['pengeluaran'],
                'pendapatan_shu_akumulatif' => $kasAkuntansi['pendapatan_shu'],
                'pengeluaran_akumulatif' => $kasAkuntansi['pengeluaran'],
                'penarikan' => $kasTahun['penarikan'],
                'saldo_bersih' => $kasAkuntansi['saldo_bersih'],
                'saldo_bersih_akumulatif' => $kasAkuntansi['saldo_bersih'],
                'arus_bersih_tahun_ini' => $kasTahun['arus_bersih'],
                'sisa_shu' => $shuData['sisa_shu'],
            ],
            'status_saldo' => $statusSaldo,
        ]);
    }
}
