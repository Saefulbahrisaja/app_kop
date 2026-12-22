<?php

namespace App\Console\Commands;

use App\Models\ModelUser;
use App\Services\SimpananAutoService;
use Illuminate\Console\Command;

class EnsureWajibSavings extends Command
{
    protected $signature = 'app:ensure-wajib-savings';
    protected $description = 'Buat tagihan simpanan wajib untuk tahun berjalan bagi seluruh anggota aktif';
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

        $this->info("{$created} tagihan simpanan wajib dibuat untuk Januari sampai Desember tahun target.");

        return self::SUCCESS;
    }
}
