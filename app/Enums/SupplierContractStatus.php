<?php

declare(strict_types=1);

namespace App\Enums;

enum SupplierContractStatus: string
{
    use HasEnumHelper;

    case DRAFT = 'draft';
    case ACTIVE = 'active';
    case SUSPENDED = 'suspended';
    case EXPIRED = 'expired';
    case TERMINATED = 'terminated';

    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Bản nháp',
            self::ACTIVE => 'Đang hiệu lực',
            self::SUSPENDED => 'Tạm ngưng',
            self::EXPIRED => 'Hết hạn',
            self::TERMINATED => 'Đã thanh lý / Hủy',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::DRAFT => 'bg-slate-100 text-slate-700 border-slate-200',
            self::ACTIVE => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            self::SUSPENDED => 'bg-amber-50 text-amber-700 border-amber-200',
            self::EXPIRED => 'bg-rose-50 text-rose-700 border-rose-200',
            self::TERMINATED => 'bg-zinc-100 text-zinc-600 border-zinc-200',
        };
    }
}
