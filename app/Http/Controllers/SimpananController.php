<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Carbon\Carbon;
use App\Models\ModelSimpanan;
use App\Models\Modeljenissimpanan as SavingType;
use App\Models\Modeltariksimpanan as SavingWithdrawal;
use Illuminate\Support\Facades\DB;
use App\Models\ModelUser;
use App\Services\SimpananAutoService;

class SimpananController extends Controller
{
    /** Record a mandatory saving deposit received directly by the treasurer. */
    public function storeManualWajib(Request $request)
    {
        $data = $request->validate([
            'user_id' => 'required|integer|exists:user,id',
            'period' => 'required|date_format:Y-m',
            'amount' => 'required|integer|min:1',
            'paid_at' => 'nullable|date',
            'note' => 'nullable|string|max:500',
        ]);

        $paidAt = isset($data['paid_at']) ? Carbon::parse($data['paid_at']) : now();
        $period = Carbon::createFromFormat('Y-m', $data['period'])->startOfMonth();

        $saving = DB::transaction(function () use ($data, $paidAt, $period) {
            ModelUser::whereKey($data['user_id'])->lockForUpdate()->firstOrFail();

            $saving = ModelSimpanan::where('user_id', $data['user_id'])
                ->where('type', 'wajib')
                ->whereDate('period', $period->toDateString())
                ->lockForUpdate()
                ->first();

            if ($saving && $saving->paid_at) {
                abort(422, 'Setoran wajib untuk periode ini sudah tercatat.');
            }

            if (!$saving) {
                $saving = new ModelSimpanan([
                    'user_id' => $data['user_id'],
                    'type' => 'wajib',
                    'period' => $period->toDateString(),
                ]);
            }

            $saving->fill([
                'amount' => $data['amount'],
                'paid_at' => $paidAt,
                'approved_at' => $paidAt,
            ])->save();

            return $saving->fresh('user:id,full_name,no_anggota');
        });

        return response()->json([
            'success' => true,
            'message' => 'Setoran wajib berhasil dicatat.',
            'data' => [
                'simpanan_id' => $saving->id,
                'user_id' => $saving->user_id,
                'anggota' => $saving->user?->full_name,
                'type' => $saving->type,
                'period' => Carbon::parse($saving->period)->format('Y-m'),
                'amount' => (float) $saving->amount,
                'paid_at' => Carbon::parse($saving->paid_at)->toDateTimeString(),
            ],
        ], 201);
    }

    /** Generate mandatory savings for the target calendar year. */
    public function generateWajibPeriods(SimpananAutoService $service)
    {
        $created = 0;
        ModelUser::where('role', 'MEMBER')
            ->where('status', 'active')
            ->select('id')
            ->orderBy('id')
            ->chunkById(200, function ($users) use ($service, &$created) {
                foreach ($users as $user) {
                    $created += $service->ensureWajibPeriods((int) $user->id);
                }
            });

        return response()->json([
            'message' => 'Periode simpanan wajib Januari sampai Desember tahun target telah dipastikan tersedia.',
            'created' => $created,
            'from' => (now()->month === 12 ? now()->addYear() : now())->startOfYear()->toDateString(),
            'through' => (now()->month === 12 ? now()->addYear() : now())->endOfYear()->startOfMonth()->toDateString(),
        ]);
    }

    /**
     * LIST SIMPANAN YANG MUNCUL DI APLIKASI
     */
    public function index(Request $r)
{
    $user = $r->user();
    $simpanan = $user->savings()
        ->whereNotNull('paid_at')
        ->whereNotNull('approved_at')          // only confirmed deposits
        ->orderBy('paid_at', 'desc')
        ->get()
        ->map(function ($s) {

            $jenis = SavingType::where('code', strtoupper($s->type))->first();

            return [
                'code'       => $jenis?->code,
                'type'       => $s->type,
                'name'       => $jenis?->name,
                'amount'     => (float) $s->amount,      // ✅ amount real
                'paid_at'    => $s->paid_at
                                    ? Carbon::parse($s->period)->format('Y-m-d')
                                    : null,
                'period'     => $s->period
                                    ? Carbon::parse($s->period)->format('Y-m')
                                    : null,
                'mandatory'  => (bool) ($jenis?->mandatory ?? false),
            ];
        });

    return response()->json([
        'data' => $simpanan
    ]);
}

    public function store(Request $r)
    {
        $r->validate([
            'type'   => 'required|in:pokok,wajib,manasuka',
            'amount' => 'required_if:type,manasuka|integer|min:1000'
        ]);

        $typeMaster = SavingType::where('code', strtoupper($r->type))->firstOrFail();

        $amount = $r->type === 'manasuka'
            ? $r->amount
            : $typeMaster->amount;

        $period = null;

        if ($r->type === 'pokok') {
            if ($r->user()->savings()->where('type','pokok')->exists()) {
                return response()->json([
                    'message' => 'Simpanan pokok sudah dibayar'
                ], 422);
            }
        }

        if ($r->type === 'wajib') {
            $period = now()->startOfMonth();

            if ($r->user()->savings()
                ->where('type','wajib')
                ->where('period',$period)
                ->exists()) {

                return response()->json([
                    'message' => 'Simpanan wajib bulan ini sudah dibayar'
                ], 422);
            }
        }

        $saving = $r->user()->savings()->create([
            'type'   => $r->type,
            'amount' => $amount,
            'period' => $period
        ]);

        return response()->json([
            'message' => 'Setoran simpanan berhasil',
            'data' => $saving
        ]);
    }


    /**
     * RIWAYAT SIMPANAN
     */
    public function history(Request $r)
    {
        return response()->json([
            'data' => $r->user()->savings()
                ->whereNotNull('paid_at')
                ->whereNotNull('approved_at')
                ->orderBy('created_at','desc')
                ->get()
        ]);
    }

public function totalByType(Request $r)
{
    $user = $r->user(); // ambil user login

    $data = $user->savings()
        ->whereNotNull('paid_at')
        ->whereNotNull('approved_at')
        ->selectRaw('type, COALESCE(SUM(amount),0) as total')
        ->groupBy('type')
        ->get();

    if ($data->isEmpty()) {
        return response()->json([
            'success'    => false,
            'message'    => 'Data saldo belum tersedia',
            'no_anggota' => $user->no_anggota,
            'data'       => []
        ], 200);
    }

    // ===============================
    // TOTAL SELURUH SIMPANAN
    // ===============================
    $grandTotal = $data->sum('total');

    $dataWithTotal = collect([
        [
            'type'  => 'TOTAL SIMPANAN',
            'total' => $grandTotal
        ]
    ])->merge($data);

    return response()->json([
        'success'    => true,
        'message'    => 'Data berhasil diambil',
        'no_anggota' => $user->no_anggota, // ⬅️ TAMBAHAN
        'data'       => $dataWithTotal->values()
    ]);
}





    public function mutations(Request $r)
    {
        $mutations = $r->user()->savings()
            ->whereNotNull('paid_at')
            ->whereNotNull('approved_at')
            ->orderBy('paid_at')                      // ✅ urut berdasarkan tanggal bayar
            ->get();
        $saldo = 0;
        $data = $mutations->map(function ($row) use (&$saldo) {
            $saldo += (float) $row->amount;
            return [
                'date'   => Carbon::parse($row->paid_at)->format('Y-m-d'),
                'type'   => $row->type,                // pokok / wajib / manasuka
                'amount' => (float) $row->amount,
                'saldo'  => $saldo
            ];
        });

        return response()->json([
            'data' => $data
        ]);
    }

    public function withdraw(Request $r)
    {
        $r->validate([
            'type'   => 'required|in:manasuka,pokok,wajib',
            'amount' => 'required_if:type,manasuka|integer|min:1000'
        ]);

        $user = $r->user();

        /** BLOK POKOK & WAJIB (KECUALI KELUAR) */
        if (in_array($r->type, ['pokok','wajib']) && $user->status !== 'KELUAR') {
            return response()->json([
                'message' => 'Penarikan simpanan pokok dan wajib hanya saat anggota keluar'
            ], 403);
        }

        $withdrawal = DB::transaction(function () use ($r, $user) {
            ModelUser::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $open = SavingWithdrawal::where('user_id', $user->id)
                ->where('type', $r->type)
                ->whereIn('status', ['PENDING', 'APPROVED_BENDAHARA', 'APPROVED_KETUA'])
                ->exists();
            if ($open) {
                abort(422, 'Masih ada pengajuan penarikan yang belum selesai.');
            }

            $saldo = $user->savings()
                ->whereNotNull('paid_at')->whereNotNull('approved_at')
                ->where('type', $r->type)->sum('amount');
            if ($saldo <= 0) abort(422, 'Saldo simpanan tidak tersedia.');
            if ($r->type === 'manasuka' && $saldo < $r->amount) {
                abort(422, 'Saldo simpanan manasuka tidak mencukupi.');
            }

            return SavingWithdrawal::create([
                'user_id' => $user->id,
                'type' => $r->type,
                'amount' => $r->type === 'manasuka' ? $r->amount : $saldo,
                'status' => 'PENDING',
            ]);
        });

        return response()->json([
            'message' => 'Pengajuan penarikan berhasil, menunggu persetujuan',
            'data'    => $withdrawal
        ]);
    }


    
     public function approveWithdrawal(SavingWithdrawal $withdrawal)
        {
            if ($withdrawal->status != 'PENDING') {
                return response()->json([
                    'message' => 'Pengajuan sudah diproses'
                ],422);
            }

            $withdrawal->update([
                'status' => 'APPROVED_BENDAHARA'
            ]);

            return response()->json([
                'success'=>true,
                'message'=>'Pengajuan diteruskan ke Ketua'
            ]);
        }

        public function approveWithdrawalKetua(SavingWithdrawal $withdrawal)
        {
            if ($withdrawal->status != 'APPROVED_BENDAHARA') {
                return response()->json([
                    'message'=>'Belum diverifikasi Bendahara'
                ],422);
            }

            $withdrawal->update([
                'status'=>'APPROVED_KETUA'
            ]);

            return response()->json([
                'success'=>true,
                'message'=>'Disetujui Ketua, siap dicairkan Bendahara'
            ]);
        }

        public function disburseWithdrawal(SavingWithdrawal $withdrawal)
        {
            if ($withdrawal->status != 'APPROVED_KETUA') {
                return response()->json([
                    'message'=>'Belum mendapat persetujuan Ketua'
                ],422);
            }

            DB::transaction(function () use ($withdrawal){
                $withdrawal = SavingWithdrawal::whereKey($withdrawal->id)->lockForUpdate()->firstOrFail();
                if ($withdrawal->status !== 'APPROVED_KETUA') {
                    throw new \Exception('Pengajuan penarikan sudah diproses.');
                }
                $user = ModelUser::whereKey($withdrawal->user_id)->lockForUpdate()->firstOrFail();

                $saldo = $user->savings()
                    ->whereNotNull('paid_at')->whereNotNull('approved_at')
                    ->where('type',$withdrawal->type)
                    ->sum('amount');

                if($saldo < $withdrawal->amount){
                    throw new \Exception("Saldo tidak mencukupi");
                }

                $currentBalance = $user->savings()
                    ->whereNotNull('paid_at')->whereNotNull('approved_at')
                    ->sum('amount');

                $user->savings()->create([
                    'type'=>$withdrawal->type,
                    'amount'=>-$withdrawal->amount,
                    'period'=>null,
                    'paid_at'=>now(),
                    'approved_at'=>now(),
                    'balance_after'=>$currentBalance-$withdrawal->amount
                ]);

                $withdrawal->update([
                    'status'=>'PAID',
                    'paid_at'=>now()
                ]);
            });

            return response()->json([
                'success'=>true,
                'message'=>'Dana berhasil dicairkan'
            ]);
        }

            public function rejectWithdrawal(SavingWithdrawal $withdrawal)
        {
            if(in_array($withdrawal->status,['PAID','REJECTED'])){
                return response()->json([
                    'message'=>'Pengajuan sudah selesai diproses'
                ],422);
            }

            $withdrawal->update([
                'status'=>'REJECTED'
            ]);

            return response()->json([
                'success'=>true,
                'message'=>'Penarikan ditolak'
            ]);
        }

public function withdrawalRequests(Request $r)
{
    $user = $r->user();

    $query = SavingWithdrawal::with(
        'user:id,full_name,no_anggota'
    );

    if($user->role == 'BENDAHARA'){

        $query->whereIn('status',[
            'PENDING',
            'APPROVED_KETUA'
        ]);

    }elseif($user->role == 'KETUA'){

        $query->where('status','APPROVED_BENDAHARA');

    }

    $data = $query->latest()->get()->map(function($w){

        return [

            'id'=>$w->id,

            'anggota'=>[
                'nama'=>$w->user->full_name,
                'no_anggota'=>$w->user->no_anggota
            ],

            'type'=>$w->type,

            'amount'=>(float)$w->amount,

            'status'=>$w->status,

            'tanggal'=>$w->created_at->format('d M Y H:i')
        ];

    });

    return response()->json([
        'success'=>true,
        'data'=>$data
    ]);
}
    public function withdrawalHistory(Request $r)
{
    $now = now();

    $data = SavingWithdrawal::where('user_id', $r->user()->id)
        ->whereYear('created_at', $now->year)
        ->whereMonth('created_at', $now->month)
        ->latest()
        ->get()
        ->map(function ($w) {
            return [
                'id' => $w->id,
                'type' => strtoupper($w->type),
                'amount' => (float) $w->amount,
                'status' => $w->status,

                'status_text' => match ($w->status) {
                    'PENDING' => 'Menunggu Bendahara',
                    'APPROVED_BENDAHARA' => 'Menunggu Ketua',
                    'APPROVED_KETUA' => 'Menunggu Pencairan',
                    'PAID' => 'Dana Dicairkan',
                    'REJECTED' => 'Ditolak',
                    default => $w->status,
                },

                'status_color' => match ($w->status) {
                    'PENDING' => '#F59E0B',
                    'APPROVED_BENDAHARA' => '#F59E0B',
                    'APPROVED_KETUA' => '#F59E0B',
                    'PAID' => '#10B981',
                    'REJECTED' => '#EF4444',
                    default => '#64748B',
                },

                'created_at' => $w->created_at->format('d M Y H:i'),

                'approved_at' => $w->updated_at
                    ? $w->updated_at->format('d M Y H:i')
                    : null,
            ];
        });

    return response()->json([
        'success' => true,
        'total' => $data->count(),
        'data' => $data,
    ]);
}
    



}
