<?php

namespace App\Enum;

final class StockReservationStatus
{
    public const RESERVED = 'reserved';
    public const RELEASED = 'released';

    private function __construct()
    {
    }
}