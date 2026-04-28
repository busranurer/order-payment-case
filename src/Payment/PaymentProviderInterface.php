<?php

namespace App\Payment;

interface PaymentProviderInterface
{
    public function charge(int $orderId, int $amount, ?string $scenario = null): PaymentProviderResult;
}