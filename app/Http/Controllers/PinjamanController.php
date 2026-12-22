<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\ModelPinjaman;
use App\Models\ModelCicilan;
use App\Models\ModelPayment;
use App\Services\LoanLimitService;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\ModelUser;
use App\Notifications\LoanStatusChanged;
use App\Services\KasKoperasiService;
use App\Services\PiutangService;

class PinjamanController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | LIST PINJAMAN USER
    |--------------------------------------------------------------------------
    */
    public function index(Request $r)
    {
        $loans = $r->user()
            ->loans()
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['loans' => $loans]);
    }

    /*
    |--------------------------------------------------------------------------
    | LIST PENGAJUAN (BENDAHARA / KETUA)
    |--------------------------------------------------------------------------
    */
    public function listPengajuan(Request $request)
    {
        $user = $request->user();

        if (!in_array($user->role, ['BENDAHARA', 'KETUA'])) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        $query = ModelPinjaman::with('user:id,full_name')
            ->orderBy('created_at', 'desc');

        // Filter berdasarkan role
        if ($user->role === 'BENDAHARA') {
            $query->whereIn('status', ['PENDING', 'APPROVED_BENDAHARA']);
        }

        if ($user->role === 'KETUA') {
            $query->whereIn('status', ['APPROVED_BENDAHARA']);
        }

        // Filter opsional
        if ($request->filled('loan_type')) {
            $query->where('loan_type', $request->loan_type);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        $loans = $query->paginate(10)->withQueryString();

        // Keep the response safe when historical/imported loans have no linked
        // member row. A single incomplete relation must not break the whole list.
        $items = $loans->getCollection()->map(function ($loan) use ($user) {

                $canApprove =
                    ($user->role === 'BENDAHARA' && $loan->status === 'PENDING') ||
                    ($user->role === 'KETUA' && $loan->status === 'APPROVED_BENDAHARA');

                return [
                    'pinjaman_id' => $loan->id,
                    'anggota' => [
                        'id'   => $loan->user?->id,
                        'nama' => $loan->user?->full_name ?? '-',
                    ],
                    'loan_type'         => $loan->loan_type,
                    'amount'            => (float) $loan->amount,
                    'term_months'       => (int) $loan->term_months,
                    'status'            => $loan->status,
                    'can_approve'       => $canApprove,
                    'can_reject'        => $canApprove,
                    'note'              => $loan->note,
                    'tanggal_pengajuan' => $loan->created_at?->format('Y-m-d H:i'),
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'role'    => $user->role,
            'total'   => $loans->total(),
            'data'    => $items,
            'pagination' => [
                'current_page' => $loans->currentPage(),
                'last_page'    => $loans->lastPage(),
                'per_page'     => $loans->perPage(),
                'from'         => $loans->firstItem(),
                'to'           => $loans->lastItem(),
            ],
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | AJUKAN PINJAMAN
    |--------------------------------------------------------------------------
    */
    public function store(Request $r,KasKoperasiService $kas,
    PiutangService $piutang)
    {
        $r->validate([
            'amount'      => 'required|numeric|min:50000',
            'term_months' => 'required|integer|min:1',
            'loan_type'   => 'required|in:REGULER,TALANGAN',
            'note'        => 'nullable|string|max:255',
        ],
        [
            'amount.min' => 'Minimal pengajuan pinjaman adalah Rp 50.000',
        ]);

       

        $userId   = $r->user()->id;
        $loanType = $r->loan_type;

        // ================= AMBIL PINJAMAN AKTIF =================
        $activeLoans = ModelPinjaman::where('user_id', $userId)
            ->whereIn('status', ['PENDING', 'APPROVED', 'APPROVED_BENDAHARA'])
            ->with(['installments'])
            ->get();

        // ================= RULE 1: TALANGAN AKTIF BLOK SEMUA =================
        if (
            $activeLoans->where('loan_type', 'TALANGAN')->isNotEmpty()
        ) {
            return response()->json([
                'error' => 'Masih ada pinjaman talangan aktif.'
            ], 400);
        }

        // ================= RULE 2: REGULER MASIH PENDING =================
        if (
            $activeLoans
                ->where('loan_type', 'REGULER')
                ->where('status', 'PENDING')
                ->isNotEmpty()
        ) {
            return response()->json([
                'error' => 'Masih ada pengajuan pinjaman reguler yang belum diproses.'
            ], 400);
        }

        // ================= RULE BARU: REGULER SEBELUMNYA HARUS LUNAS =================
        if ($loanType === 'REGULER') {

            $regulerBelumLunas = $activeLoans
                ->where('loan_type', 'REGULER')
                ->whereIn('status', ['APPROVED', 'APPROVED_BENDAHARA'])
                ->filter(function ($loan) {
                    // masih ada cicilan yang belum dibayar
                    return $loan->installments
                        ->whereNull('paid_at')
                        ->isNotEmpty();
                });

            if ($regulerBelumLunas->isNotEmpty()) {
                return response()->json([
                    'error' => 'Pinjaman reguler sebelumnya belum lunas.'
                ], 400);
            }
        }


        // ================= RULE 3 & 4: KHUSUS TALANGAN =================
       if ($loanType === 'TALANGAN') {

    // 🔍 Ambil semua pinjaman user
    $allLoans = $activeLoans;

    // 1️⃣ CEK TALANGAN AKTIF
    $hasActiveTalangan = $allLoans->contains(function ($loan) {
        return $loan->loan_type === 'TALANGAN'
            && $loan->status !== 'LUNAS';
    });

    if ($hasActiveTalangan) {
        return response()->json([
            'error' => 'Talangan sebelumnya belum lunas.'
        ], 400);
    }

    // 2️⃣ AMBIL REGULER AKTIF
    $activeReguler = $allLoans->filter(function ($loan) {
        return $loan->loan_type === 'REGULER'
            && in_array($loan->status, ['APPROVED', 'APPROVED_BENDAHARA']);
    });

    // 3️⃣ JIKA ADA REGULER BELUM LUNAS → WAJIB 1x CICILAN
    if ($activeReguler->isNotEmpty()) {

        $hasPaidAtLeastOneInstallment = $activeReguler->contains(function ($loan) {
            return $loan->installments
                ->whereNotNull('paid_at')
                ->count() >= 1;
        });

        if (!$hasPaidAtLeastOneInstallment) {
            return response()->json([
                'error' => 'Talangan hanya bisa diajukan setelah membayar minimal 1x cicilan reguler.'
            ], 400);
        }
    }

    // 4️⃣ Talangan selalu 1x cicilan
    $r->merge([
        'term_months' => 1
    ]);
}


        // Enforce the same tenure-based limits returned to the member app.
        $joinedAt = $r->user()->tanggal_gabung
            ? Carbon::parse($r->user()->tanggal_gabung)->startOfDay()
            : null;
        $yearsAsMember = $joinedAt && $joinedAt->lte(Carbon::today())
            ? (int) $joinedAt->diffInYears(Carbon::today())
            : 0;
        $memberLimit = app(LoanLimitService::class)->getLimitByYears($yearsAsMember);

        if ($memberLimit['max_nominal'] <= 0 || $memberLimit['max_tenor'] <= 0) {
            return response()->json([
                'error' => 'Batas pinjaman untuk masa keanggotaan Anda belum diatur.',
            ], 422);
        }

        if ((float) $r->amount > $memberLimit['max_nominal'] || (int) $r->term_months > $memberLimit['max_tenor']) {
            return response()->json([
                'error' => 'Nominal atau tenor pengajuan melebihi batas sesuai masa keanggotaan.',
                'maks_nominal' => $memberLimit['max_nominal'],
                'maks_tenor_bulan' => $memberLimit['max_tenor'],
                'masa_keanggotaan_tahun' => $yearsAsMember,
            ], 422);
        }


        // ================= RULE BARU: CEK SALDO KOPERASI =================

        // ambil data kas & piutang (sama seperti dashboard)
        $kasData     = $kas->kasSummary();
        $piutangData = $piutang->summary();

        $saldoKas = (float) ($kasData['saldo'] ?? 0);

        
        $SAFE_RATIO = 0.8;
        $saldoMaksPinjaman = $saldoKas * $SAFE_RATIO;

        if ($r->amount > $saldoMaksPinjaman) {
            return response()->json([
                'error' => 'Saldo koperasi tidak mencukupi. saldo koperasi saat ini. Rp '.$saldoMaksPinjaman,
                'saldo_koperasi'        => $saldoKas,
                'maks_pinjaman_diizinkan'=> $saldoMaksPinjaman,
                'jumlah_diajukan'       => (float) $r->amount,
            ], 400);
        }

        // ================= RULE BARU: BLOK JIKA SHU BELUM DIBAYAR =================
        // ambil pinjaman terakhir user yang sudah pernah APPROVED
        $lastApprovedLoan = ModelPinjaman::where('user_id', $userId)
            ->whereIn('status', ['APPROVED', 'APPROVED_BENDAHARA', 'LUNAS'])
            ->orderByDesc('created_at')
            ->first();

        if ($lastApprovedLoan) {

            // cek apakah SHU sudah pernah dibayarkan (APPROVED)
            $shuPaid = ModelPayment::where('loan_id', $lastApprovedLoan->id)
                ->whereNull('installment_id')
                ->whereNull('simpanan_id')
                ->where('note', 'like', '%SHU%')
                ->where('status', 'APPROVED')
                ->exists();

            // cek apakah ada SHU PENDING
            $shuPending = ModelPayment::where('loan_id', $lastApprovedLoan->id)
                ->whereNull('installment_id')
                ->whereNull('simpanan_id')
                ->where('note', 'like', '%SHU%')
                ->where('status', 'PENDING')
                ->exists();

            $manualShuPaid = \App\Models\ModelPendapatan::where('loan_id', $lastApprovedLoan->id)
                ->where('type', 'SHU')->where('status', 'APPROVED')->exists();
            $manualShuPending = \App\Models\ModelPendapatan::where('loan_id', $lastApprovedLoan->id)
                ->where('type', 'SHU')->where('status', 'PENDING')->exists();

            if ((!$shuPaid && !$manualShuPaid) || $shuPending || $manualShuPending) {
                return response()->json([
                    'error' => 'Pengajuan ditolak. SHU dari pinjaman sebelumnya belum diselesaikan.',
                    'reason'=> 'SHU_UNPAID'
                ], 400);
            }
        }

        // ================= CREATE LOAN =================
        $loan = ModelPinjaman::create([
            'user_id'     => $userId,
            'amount'      => $r->amount,
            'term_months' => $r->term_months,
            'status'      => 'PENDING',
            'note'        => $r->note,
            'loan_type'   => $loanType,
        ]);

        return response()->json([
            'success' => true,
            'loan'    => $loan
        ], 201);
    }



    /*
    |--------------------------------------------------------------------------
    | LIMIT PINJAMAN
    |--------------------------------------------------------------------------
    */
    public function loanLimit(Request $r, LoanLimitService $service)
    {
        $user = $r->user();

        $yearsAsMember = Carbon::parse($user->tanggal_gabung)
            ->diffInYears(now());

        $limit = $service->getLimitByYears($yearsAsMember);

        return response()->json([
            'years_as_member' => $yearsAsMember,
            'max_amount'      => $limit['max_nominal'],
            'max_months'      => $limit['max_tenor'],
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | APPROVE / REJECT (2 TAHAP)
    |--------------------------------------------------------------------------
    */
    public function approveLoan(Request $r, $id)
    {
        $user = $r->user();

        $r->validate([
            'status' => 'required|in:APPROVED,REJECTED',
            'note'   => 'nullable|string|max:255',
        ]);

        DB::beginTransaction();

        try {
            $loan      = ModelPinjaman::findOrFail($id);
            $oldStatus = $loan->status;

            // ================= BENDAHARA =================
            if ($user->role === 'BENDAHARA') {

                if ($loan->status !== 'PENDING') {
                    throw new \Exception('Pinjaman sudah diproses.');
                }

                if ($r->status === 'REJECTED') {
                    $loan->update([
                        'status' => 'REJECTED',
                        'note'   => $r->note,
                    ]);
                    $loan->installments()->delete();
                } else {
                    $loan->update([
                        'status' => 'APPROVED_BENDAHARA',
                        'note'   => $r->note,
                        'approved_by_bendahara_at' => now(),
                    ]);
                }
            }

            // ================= KETUA =================
            elseif ($user->role === 'KETUA') {

                if ($loan->status !== 'APPROVED_BENDAHARA') {
                    throw new \Exception('Belum disetujui Bendahara.');
                }

                if ($r->status === 'REJECTED') {
                    $loan->update([
                        'status' => 'REJECTED',
                        'note'   => $r->note,
                    ]);
                    $loan->installments()->delete();
                } else {
                    $loan->update([
                        'status' => 'APPROVED',
                        'note'   => $r->note ?: 'Pinjaman disetujui oleh Ketua.',
                        'approved_at' => now(),
                        'approved_by_ketua_at' => now(),
                    ]);

                    // ================= GENERATE CICILAN =================
                    $base  = floor($loan->amount / $loan->term_months / 10000) * 10000;
                    $total = 0;

                    for ($i = 1; $i <= $loan->term_months; $i++) {
                        $amount = ($i === $loan->term_months)
                            ? $loan->amount - $total
                            : $base;

                        $loan->installments()->create([
                            'amount'   => $amount,
                            'due_date' => now()->addMonths($i)
                        ]);

                        $total += $amount;
                    }

                }
            } else {
                throw new \Exception('Unauthorized');
            }

            /*
            |--------------------------------------------------------------------------
            | NOTIFIKASI (ANTI DOBEL)
            |--------------------------------------------------------------------------
            */
            $notified = false;

            if ($oldStatus !== $loan->status) {

                // ke Ketua (setelah Bendahara approve)
                if (!$notified && $loan->status === 'APPROVED_BENDAHARA') {
                    ModelUser::where('role', 'KETUA')->each(function ($ketua) use ($loan, $oldStatus) {
                        $ketua->notify(
                            new LoanStatusChanged($loan, $oldStatus, $loan->status)
                        );
                    });
                    $notified = true;
                }

                if ($loan->status === 'APPROVED_BENDAHARA') {
                    $loan->user->notify(
                        new LoanStatusChanged($loan, $oldStatus, $loan->status)
                    );
                }

               // ke Anggota (final)
                if (
                    !$notified &&
                    in_array($loan->status, ['APPROVED', 'REJECTED'])
                ) {
                    $loan->user->notify(
                        new LoanStatusChanged($loan, $oldStatus, $loan->status)
                    );
                    $notified = true;
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Status pinjaman diperbarui.',
                'status'  => $loan->status
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }
    }

    public function pendingCount(Request $r)
    {
        $user = $r->user();

        if ($user->role === 'BENDAHARA') {
            $count = ModelPinjaman::where('status', 'PENDING')->count();
        } 
        elseif ($user->role === 'KETUA') {
            $count = ModelPinjaman::where('status', 'APPROVED_BENDAHARA')->count();
        } 
        else {
            $count = 0;
        }

        return response()->json([
            'success' => true,
            'role'    => $user->role,
            'count'   => $count
        ]);
    }

}
