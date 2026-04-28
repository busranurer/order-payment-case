<?php

namespace App\Enum;

final class OrderStatus
{
    public const CREATED = 'created';
    public const STOCK_RESERVED = 'stock_reserved';
    public const PAYMENT_PENDING = 'payment_pending';
    public const PAYMENT_FAILED = 'payment_failed';
    public const CANCELLED = 'cancelled';
    public const READY_FOR_PROCESSING = 'ready_for_processing';

    private function __construct()
    {
    }
}