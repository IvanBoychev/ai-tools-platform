<?php

namespace App\Enums;

enum ToolStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    /**
     * May the owner move a tool from this status to `$target` (D4)? Pending is never a target of
     * a review (only an edit by a non-owner sends a tool back), and a same-state move is refused.
     */
    public function canBeReviewedTo(self $target): bool
    {
        return $target !== self::Pending && $target !== $this;
    }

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
