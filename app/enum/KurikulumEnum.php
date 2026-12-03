<?php

namespace App\enum;

enum KurikulumEnum : string
{
    case K13 = 'K13';
    case KTSP = 'KTSP';
    case INTERNASIONAL = 'INTERNASIONAL';
    case MERDEKA = 'merdeka';
    case OTHER = 'other';

    public function label(): string
    {
        return match ($this) {
            self::KTSP => 'KTSP',
            self::K13 => 'Kurikulum 2013',
            self::MERDEKA => 'Kurikulum Merdeka',
            self::INTERNASIONAL => 'Internasional',
            self::OTHER => 'Lainnya',
        };
    }
}
