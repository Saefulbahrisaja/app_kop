<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\ModelPendapatan;
use App\Models\ModelPinjaman;
use App\Models\ModelPayment;
use Illuminate\Support\Facades\DB;

class PendapatanController extends Controller
{
    // ==========================================
    // CEK APAKAH SHU MUNCUL (UNTUK UI)
    // ==========================================
    public function canInput(Request $r)
{
    $userId = $r->user()->id;

    // ambil pinjaman terakhir user (baik masih jalan atau sudah lunas)
    $loan = ModelPinjaman::where('user_id', $userId)
        ->whereIn('status', ['APPROVED', 'LUNAS'])
        ->orderByDesc('created_at')
        ->first();

    if (!$loan) {
        return response()->json([
            'can_input' => false
        ]);
    }

    // cek apakah SHU sudah dibayar (APPROVED)
    $shuPendingOrPaid = ModelPayment::where('loan_id', $loan->id)
        ->whereNull('installment_id')
        ->whereNull('simpanan_id')
        ->where('note', 'like', '%SHU%')
        ->whereIn('status', ['PENDING', 'APPROVED'])
        ->exists();
    $manualPendingOrPaid = ModelPendapatan::where('loan_id', $loan->id)
        ->where('type', 'SHU')
        ->whereIn('status', ['PENDING', 'APPROVED'])
        ->exists();

    return response()->json([
        'can_input' => !($shuPendingOrPaid || $manualPendingOrPaid),
        'loan_id'   => $loan->id
    ]);
}


    public function store(Request $r)
{
    $r->validate([
        'loan_id' => 'required|exists:pinjaman,id',
        'amount'  => 'required|numeric|min:1',
    ]);

    $user = $r->user();

    // ================= VALIDASI PINJAMAN =================
    $loan = ModelPinjaman::where('id', $r->loan_id)
        ->where('user_id', $user->id)
        ->whereIn('status', ['APPROVED', 'LUNAS'])
        ->first();

    if (!$loan) {
        return response()->json([
            'error' => 'Pinjaman sudah lunas atau tidak valid.'
        ], 400);
    }

    // ================= CEGAH DOUBLE SHU =================
    $exists = ModelPendapatan::where('loan_id', $loan->id)
        ->where('type', 'SHU')
        ->whereIn('status', ['PENDING', 'APPROVED'])
        ->exists();
    $paymentExists = ModelPayment::where('loan_id', $loan->id)
        ->whereNull('installment_id')->whereNull('simpanan_id')
        ->whereIn('status', ['PENDING', 'APPROVED'])->exists();

    if ($exists || $paymentExists) {
        return response()->json([
            'error' => 'Input SHU untuk pinjaman ini sudah ada dan sedang diproses atau sudah disetujui.'
        ], 400);
    }

    // ================= NOTE & PERIODE OTOMATIS =================
    $note = sprintf(
        'SHU %s dari pinjaman %s',
        $user->full_name ?? $user->username,
        strtoupper($loan->loan_type)
    );

    $periode = now()->toDateString();

    // ================= SIMPAN =================
    $data = ModelPendapatan::create([
        'user_id' => $user->id,
        'loan_id' => $loan->id,
        'amount'  => $r->amount,
        'type'    => 'SHU',
        'periode' => $periode,
        'note'    => $note,
        'status' => 'PENDING',
        'approved_at' => null,
    ]);

    return response()->json([
        'success' => true,
        'message' => 'Input SHU menunggu persetujuan bendahara.',
        'data'    => $data
    ]);
}

    public function approve(Request $request, int $id)
    {
        $income = DB::transaction(function () use ($id) {
            $income = ModelPendapatan::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($income->status !== 'PENDING') {
                abort(422, 'Input SHU sudah diproses.');
            }

            $income->update([
                'status' => 'APPROVED',
                'approved_at' => now(),
                'periode' => now()->toDateString(),
            ]);

            return $income->fresh();
        });

        return response()->json(['success' => true, 'data' => $income]);
    }

    public function reject(Request $request, int $id)
    {
        $income = DB::transaction(function () use ($id) {
            $income = ModelPendapatan::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($income->status !== 'PENDING') {
                abort(422, 'Input SHU sudah diproses.');
            }
            $income->update(['status' => 'REJECTED']);
            return $income->fresh();
        });

        return response()->json(['success' => true, 'data' => $income]);
    }


}
