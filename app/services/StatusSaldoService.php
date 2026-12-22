<?php

namespace App\Services;

class StatusSaldoService
{
    /**
     * Hitung status saldo koperasi
     *
     * @param float $saldo
     * @param float $sisaPiutang
     * @return array
     */
    public function hitung(float $saldo, float $sisaPiutang): array
    {
        $status = 'AMAN';
        $color  = 'GREEN';

        if ($saldo < 0) {
            $status = 'BAHAYA';
            $color  = 'RED';
        } elseif ($sisaPiutang > 0) {
            if ($saldo < ($sisaPiutang * 0.5)) {
                $status = 'BAHAYA';
                $color  = 'RED';
            } elseif ($saldo < $sisaPiutang) {
                $status = 'WASPADA';
                $color  = 'ORANGE';
            }
        }

        return [
            'saldo'  => round($saldo, 2),
            'status' => $status,
            'color'  => $color,
        ];
    }
}
