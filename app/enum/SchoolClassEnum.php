<?php

namespace App\enum;

enum SchoolClassEnum : string
{
    case SD = 'SD';
    case SMP = 'SMP';
    case SMA = 'SMA';
    case D1 = 'D1';
    case D2 = 'D2';
    case D3 = 'D3';
    case D4 = 'D4';
    case S1 = 'S1';
    case S2 = 'S2';
    case S3 = 'S3';

    public function label(): string
    {
        return match ($this) {
            self::SD => 'SD (Sekolah Dasar)',
            self::SMP => 'SMP (Sekolah Menengah Pertama)',
            self::SMA => 'SMA (Sekolah Menengah Atas)',
            self::D1 => 'D1 (Diploma 1)',
            self::D2 => 'D2 (Diploma 2)',
            self::D3 => 'D3 (Diploma 3)',
            self::D4 => 'D4 (Diploma 4)',
            self::S1 => 'S1 (Sarjana)',
            self::S2 => 'S2 (Magister)',
            self::S3 => 'S3 (Doktor)',
        };
    }
}
