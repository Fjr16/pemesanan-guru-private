<?php

namespace App\Services;

use App\Models\OrderDetail;
use App\Models\PresensiTutor;

class PresensiTutorService
{
    public function fotoSama(string $firstHash, string $secondHash): bool
    {
        return hash_equals($firstHash, $secondHash);
    }

    public function jarakMeter(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $latDelta = deg2rad($lat2 - $lat1);
        $lngDelta = deg2rad($lng2 - $lng1);
        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lngDelta / 2) ** 2;

        return 6371000 * 2 * asin(sqrt(min(1, $a)));
    }

    public function durasiMemenuhiSyarat(OrderDetail $detail, int $durasiMenit): bool
    {
        $durasiMinimum = (int) ceil(
            $detail->durasiMenit() * (float) config('presensi.durasi_min_persen')
        );

        return $durasiMenit >= $durasiMinimum;
    }

    public function fotoBelumPernahDipakai(string $hash, int $presensiId): bool
    {
        return ! PresensiTutor::query()
            ->where('foto_hash', $hash)
            ->where('id', '!=', $presensiId)
            ->exists();
    }
}
