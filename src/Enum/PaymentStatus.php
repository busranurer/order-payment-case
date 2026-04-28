<?php

namespace App\Enum;

final class PaymentStatus
{
    public const PENDING = 'pending';
    public const SUCCEEDED = 'succeeded';
    public const FAILED = 'failed';
    public const TIMEOUT = 'timeout';

    private function __construct()
    {
    }
}