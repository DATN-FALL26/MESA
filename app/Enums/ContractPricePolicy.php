<?php

declare(strict_types=1);

namespace App\Enums;

enum ContractPricePolicy: string
{
    use HasEnumHelper;

    case FIXED = 'fixed';
    case TOLERANCE = 'tolerance';
    case CEILING = 'ceiling';

    public function label(): string
    {
        return match ($this) {
            self::FIXED => 'Giá cố định (Khóa giá)',
            self::TOLERANCE => 'Biên độ dao động (%)',
            self::CEILING => 'Giá trần tối đa',
        };
    }
}
