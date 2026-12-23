<?php

namespace App\Console\Commands;

use App\Models\ModelUser;
use App\Services\SimpananAutoService;
use Illuminate\Console\Command;

class EnsureWajibSavings extends Command
{
    protected $signature = 'app:ensure-wajib-savings';
    protected $description = 'Buat tagihan simpanan wajib sesuai periode yang dikonfigurasi bagi anggota aktif';
    public function handle(SimpananAutoService $service): int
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

        $this->info("{$created} tagihan simpanan wajib dibuat sesuai periode konfigurasi sampai tahun berjalan.");

        return self::SUCCESS;
    }
}
