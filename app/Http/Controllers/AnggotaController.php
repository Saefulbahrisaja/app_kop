<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\ModelUser as User;
use App\Models\ModelSimpanan;
use App\Models\ModelPinjaman;

class AnggotaController extends Controller
{
    public function index(Request $r)
    {
        $user = $r->user();

        /*
        |--------------------------------------------------------------------------
        | HANYA PENGURUS
        |--------------------------------------------------------------------------
        */
        if (!in_array($user->role, ['BENDAHARA', 'KETUA'])) {

            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 403);
        }

        /*
        |--------------------------------------------------------------------------
        | DATA ANGGOTA
        |--------------------------------------------------------------------------
        */
       $anggota = User::select(
        'id',
        'username',
        'full_name',
        'alamat',
        'tanggal_lahir',
        'agama',
        'tanggal_gabung',
        'no_hp',
        'email',
        'no_anggota',
        'role',
        'status',
        'created_at'
    )
    ->whereNotIn('role', ['BENDAHARA', 'KETUA']) // ✅ FIX
    ->orderByDesc('created_at')
    ->get();

        return response()->json([
            'success' => true,
            'total'   => $anggota->count(),
            'data'    => $anggota
        ]);
    }

    public function show(Request $r, $id)
    {
        if (!in_array($r->user()->role, ['BENDAHARA', 'KETUA'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $anggota = User::where('role', 'MEMBER')->findOrFail($id);
        $simpanan = ModelSimpanan::where('user_id', $anggota->id)
            ->whereNotNull('paid_at')
            ->whereNotNull('approved_at')->get();
        $pinjaman = ModelPinjaman::where('user_id', $anggota->id)
            ->with('installments')->latest()->get();

        return response()->json([
            'success' => true,
            'data' => [
                'anggota' => $anggota->only([
                    'id', 'username', 'full_name', 'alamat', 'tanggal_lahir',
                    'agama', 'tanggal_gabung', 'no_hp', 'email', 'no_anggota', 'status'
                ]),
                'simpanan' => [
                    'pokok' => (float) $simpanan->where('type', 'pokok')->sum('amount'),
                    'wajib' => (float) $simpanan->where('type', 'wajib')->sum('amount'),
                    'manasuka' => (float) $simpanan->where('type', 'manasuka')->sum('amount'),
                    'total' => (float) $simpanan->sum('amount'),
                ],
                'pinjaman' => $pinjaman->map(fn ($loan) => [
                    'id' => $loan->id,
                    'jenis' => $loan->loan_type,
                    'amount' => (float) $loan->amount,
                    'status' => $loan->status,
                    'tenor' => $loan->term_months,
                    'sisa_cicilan' => $loan->installments->whereNull('paid_at')->count(),
                    'created_at' => $loan->created_at,
                ])->values(),
            ],
        ]);
    }

    public function updateStatus(Request $r, $id)
{
    $user = $r->user();

    /*
    |--------------------------------------------------------------------------
    | HANYA PENGURUS
    |--------------------------------------------------------------------------
    */
    if (!in_array($user->role, ['BENDAHARA', 'KETUA'])) {

        return response()->json([
            'success' => false,
            'message' => 'Unauthorized'
        ], 403);
    }

    $r->validate([
        'status' => 'required|in:active,rejected,pending'
    ]);

    $anggota = User::findOrFail($id);

    /*
    |--------------------------------------------------------------------------
    | TIDAK BOLEH NONAKTIFKAN PENGURUS
    |--------------------------------------------------------------------------
    */
    if ($anggota->role !== 'MEMBER') {

        return response()->json([
            'success' => false,
            'message' => 'Pengurus tidak bisa diubah'
        ], 400);
    }

    $anggota->update([
        'status' => $r->status
    ]);

    return response()->json([
        'success' => true,
        'message' => 'Status anggota berhasil diperbarui',
        'data' => $anggota
    ]);
}
}
