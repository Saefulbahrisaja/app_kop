<?php

namespace App\Http\Controllers;

use App\Models\ModelUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CloudDuesController extends Controller
{
    /** Current member's cloud dues and payment history. */
    public function mine(Request $request)
    {
        $user = $request->user();
        $period = now()->startOfMonth()->toDateString();
        $fee = (int) DB::table('cloud_dues_settings')->value('monthly_amount');
        $payment = DB::table('cloud_dues')
            ->where('user_id', $user->id)
            ->whereDate('period', $period)
            ->first();

        $status = match ($payment?->status) {
            'PENDING' => 'PENDING',
            'APPROVED' => 'PAID',
            'REJECTED' => 'REJECTED',
            default => 'UNPAID',
        };
        $tagihan = [[
            'type' => 'CLOUD',
            'sub_type' => 'IURAN CLOUD',
            'ref_id' => $payment?->id,
            'period' => now()->format('Y-m'),
            'due_date' => $period,
            'amount' => (float) ($payment?->amount ?? $fee),
            'editable' => false,
            'status' => $status,
            'late' => false,
            'selectable' => in_array($status, ['UNPAID', 'REJECTED'], true),
        ]];

        return response()->json([
            'monthly_amount' => $fee,
            'paid' => $status === 'PAID',
            'data' => $tagihan,
            'history' => DB::table('cloud_dues')->where('user_id', $user->id)
                ->orderByDesc('period')->get(),
        ]);
    }

    /** Member submits a cloud payment for treasurer verification. */
    public function submit(Request $request)
    {
        $data = $request->validate([
            'period' => 'required|date_format:Y-m',
            'amount' => 'nullable|integer|min:1',
            'note' => 'nullable|string|max:500',
        ]);

        $period = $data['period'] . '-01';
        $user = $request->user();

        $payment = DB::transaction(function () use ($data, $user, $period) {
            ModelUser::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $row = DB::table('cloud_dues')->where('user_id', $user->id)
                ->whereDate('period', $period)->lockForUpdate()->first();
            if ($row && $row->status !== 'REJECTED') abort(422, 'Pengajuan iuran cloud periode ini sudah ada.');

            $amount = $data['amount'] ?? (int) DB::table('cloud_dues_settings')->value('monthly_amount');
            if ($amount < 1) abort(422, 'Atur nominal iuran cloud terlebih dahulu.');
            $values = [
                'amount' => $amount,
                'status' => 'PENDING',
                'paid_at' => null,
                'approved_at' => null,
                'rejected_at' => null,
                'note' => $data['note'] ?? null,
                'updated_at' => now(),
            ];
            if ($row) {
                DB::table('cloud_dues')->where('id', $row->id)->update($values);
                return DB::table('cloud_dues')->where('id', $row->id)->first();
            }
            $id = DB::table('cloud_dues')->insertGetId($values + [
                'user_id' => $user->id, 'period' => $period, 'created_at' => now(),
            ]);
            return DB::table('cloud_dues')->where('id', $id)->first();
        });

        return response()->json(['message' => 'Pengajuan pembayaran iuran cloud menunggu verifikasi bendahara.', 'data' => $payment], 201);
    }

    /** Treasurer verifies a member's payment submission. */
    public function verify(Request $request, int $id)
    {
        $data = $request->validate([
            'status' => 'required|in:APPROVED,REJECTED',
            'note' => 'nullable|string|max:500',
        ]);

        $payment = DB::transaction(function () use ($id, $data) {
            $row = DB::table('cloud_dues')->where('id', $id)->lockForUpdate()->first();
            if (!$row) abort(404);
            if ($row->status !== 'PENDING') abort(422, 'Pengajuan ini sudah diverifikasi.');

            $now = now();
            DB::table('cloud_dues')->where('id', $id)->update([
                'status' => $data['status'],
                'paid_at' => $data['status'] === 'APPROVED' ? $now : null,
                'approved_at' => $data['status'] === 'APPROVED' ? $now : null,
                'rejected_at' => $data['status'] === 'REJECTED' ? $now : null,
                'note' => $data['note'] ?? $row->note,
                'updated_at' => $now,
            ]);

            return DB::table('cloud_dues')->where('id', $id)->first();
        });

        return response()->json([
            'message' => $data['status'] === 'APPROVED' ? 'Pembayaran iuran cloud disetujui.' : 'Pembayaran iuran cloud ditolak.',
            'data' => $payment,
        ]);
    }

    /** Treasurer and chair can read or update the independent cloud fee setting. */
    public function setting(Request $request)
    {
        if ($request->isMethod('put')) {
            $data = $request->validate(['monthly_amount' => 'required|integer|min:1']);
            DB::table('cloud_dues_settings')->updateOrInsert(['id' => 1], [
                'monthly_amount' => $data['monthly_amount'], 'updated_at' => now(),
            ]);
        }

        return response()->json(['monthly_amount' => (int) DB::table('cloud_dues_settings')->value('monthly_amount')]);
    }

    /** Treasurer overview, optionally filtered by month (YYYY-MM). */
    public function index(Request $request)
    {
        $data = $request->validate(['period' => 'nullable|date_format:Y-m']);
        $period = ($data['period'] ?? now()->format('Y-m')) . '-01';
        $rows = DB::table('user as u')->leftJoin('cloud_dues as d', function ($join) use ($period) {
                $join->on('d.user_id', '=', 'u.id')->whereDate('d.period', $period);
            })->where('u.role', 'MEMBER')->where('u.status', 'active')
            ->select('u.id as user_id', 'u.full_name', 'u.no_anggota', 'd.id as payment_id', 'd.amount', 'd.status', 'd.paid_at', 'd.note')
            ->orderBy('u.full_name')->get();

        return response()->json(['period' => substr($period, 0, 7), 'monthly_amount' => (int) DB::table('cloud_dues_settings')->value('monthly_amount'), 'data' => $rows]);
    }
}
