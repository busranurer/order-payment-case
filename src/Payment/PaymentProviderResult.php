<?php

namespace App\Payment;

class PaymentProviderResult
{
    private $status;
    private $transactionId;
    private $failureReason;

    public function __construct(string $status, ?string $transactionId = null, ?string $failureReason = null)
    {
        $this->status = $status;
        $this->transactionId = $transactionId;
        $this->failureReason = $failureReason;
    }

    public static function success(string $transactionId): self
    {
        return new self('success', $transactionId);
    }

    public static function failed(string $reason): self
    {
        return new self('failed', null, $reason);
    }

    public static function timeout(): self
    {
        return new self('timeout', null, 'Provider timeout');
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getTransactionId(): ?string
    {
        return $this->transactionId;
    }

    public function getFailureReason(): ?string
    {
        return $this->failureReason;
    }
}