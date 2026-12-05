<?php

namespace App\Enums;

enum ToolStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    /**
     * Human-readable name shown in the UI and returned by the API.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Чака одобрение',
            self::Approved => 'Одобрен',
            self::Rejected => 'Отказан',
        };
    }
}
