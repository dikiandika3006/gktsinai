<?php

namespace App\Keuangan\Enums;

enum CashAccountType: string
{
    case Cash = 'cash';
    case Bank = 'bank';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Kas Tunai',
            self::Bank => 'Rekening Bank',
        };
    }
}
