<?php

namespace App\Service;

use App\Entity\Order;
use App\Entity\Payment;
use App\Enum\OrderStatus;
use App\Enum\PaymentStatus;
use App\Enum\StockReservationStatus;
use App\Payment\PaymentProviderInterface;
use Doctrine\ORM\EntityManagerInterface;

class PaymentService
{
    private $entityManager;
    private $paymentProvider;

    public function __construct(
        EntityManagerInterface $entityManager,
        PaymentProviderInterface $paymentProvider
    ) {
        $this->entityManager = $entityManager;
        $this->paymentProvider = $paymentProvider;
    }

    public function pay(Order $order, ?string $scenario = null): Payment
    {
        if ($order->getStatus() === OrderStatus::CANCELLED) {
            throw new \DomainException('Cancelled orders cannot be paid');
        }

        if ($order->getPayment()) {
            return $order->getPayment();
        }

        $payment = $this->createPendingPayment($order);

        $providerResult = $this->paymentProvider->charge(
            $order->getId(),
            $order->getTotalAmount(),
            $scenario
        );

        $this->entityManager->beginTransaction();

        try {
            if ($providerResult->getStatus() === 'success') {
                $payment->setStatus(PaymentStatus::SUCCEEDED);
                $payment->setProviderTransactionId($providerResult->getTransactionId());

                $order->setStatus(OrderStatus::READY_FOR_PROCESSING);
            }

            if ($providerResult->getStatus() === 'failed') {
                $payment->setStatus(PaymentStatus::FAILED);
                $payment->setFailureReason($providerResult->getFailureReason());

                $order->setStatus(OrderStatus::PAYMENT_FAILED);

                if ($order->getStockReservation()) {
                    $order->getStockReservation()->setStatus(StockReservationStatus::RELEASED);
                }
            }

            if ($providerResult->getStatus() === 'timeout') {
                $payment->setStatus(PaymentStatus::TIMEOUT);
                $payment->setFailureReason($providerResult->getFailureReason());

                $order->setStatus(OrderStatus::PAYMENT_PENDING);
            }

            $now = new \DateTimeImmutable();

            $payment->setUpdatedAt($now);
            $order->setUpdatedAt($now);

            $this->entityManager->flush();
            $this->entityManager->commit();

            return $payment;
        } catch (\Throwable $exception) {
            $this->entityManager->rollback();

            throw $exception;
        }
    }

    private function createPendingPayment(Order $order): Payment
    {
        $now = new \DateTimeImmutable();

        $payment = new Payment();
        $payment->setRelatedOrder($order);
        $order->setPayment($payment);
        $payment->setStatus(PaymentStatus::PENDING);
        $payment->setAmount($order->getTotalAmount());
        $payment->setIdempotencyKey(uniqid('idem_', true));
        $payment->setCreatedAt($now);
        $payment->setUpdatedAt($now);

        $order->setStatus(OrderStatus::PAYMENT_PENDING);
        $order->setUpdatedAt($now);

        $this->entityManager->beginTransaction();

        try {
            $this->entityManager->persist($payment);
            $this->entityManager->flush();
            $this->entityManager->commit();

            return $payment;
        } catch (\Throwable $exception) {
            $this->entityManager->rollback();

            throw $exception;
        }
    }
}