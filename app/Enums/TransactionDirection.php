<?php

namespace App\Enums;

enum TransactionDirection: string
{
    case Credit = 'credit';
    case Debit = 'debit';

    /**
     * Used exclusively by stake transactions.
     *
     * A stake does not move ownership of the asset — the units still
     * belong to the user — so it must never enter the credit or debit
     * sums in BalanceService::for(). Those queries filter explicitly
     * on DIRECTION_CREDIT / DIRECTION_DEBIT, so a "neutral" row is
     * structurally excluded rather than merely conventionally ignored.
     */
    case Neutral = 'neutral';
}
