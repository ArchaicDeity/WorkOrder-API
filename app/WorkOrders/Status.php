<?php

namespace App\WorkOrders;

enum Status: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Cancelled = 'cancelled';

    public function isTerminal(): bool
    {
        return $this === self::Resolved || $this === self::Cancelled;
    }
}
