<?php

namespace App\Payment;

class MockPaymentProvider implements PaymentProviderInterface
{
    public function charge(int $orderId, int $amount, ?string $scenario = null): PaymentProviderResult
    {
        if ($scenario === 'success') {
            return PaymentProviderResult::success('mock_tx_' . uniqid());
        }

        if ($scenario === 'failed') {
            return PaymentProviderResult::failed('Insufficient funds');
        }

        if ($scenario === 'timeout') {
            return PaymentProviderResult::timeout();
        }

        $randomScenario = random_int(1, 3);

        if ($randomScenario === 1) {
            return PaymentProviderResult::success('mock_tx_' . uniqid());
        }

        if ($randomScenario === 2) {
            return PaymentProviderResult::failed('Insufficient funds');
        }

        return PaymentProviderResult::timeout();
    }
}