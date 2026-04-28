<?php

namespace App\Service;

use App\Entity\Order;
use App\Entity\StockReservation;
use App\Enum\OrderStatus;
use App\Enum\StockReservationStatus;
use Doctrine\ORM\EntityManagerInterface;

class OrderService
{
    private $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    public function createOrder(string $customerId, int $totalAmount): Order
    {
        $now = new \DateTimeImmutable();

        $order = new Order();
        $order->setCustomerId($customerId);
        $order->setTotalAmount($totalAmount);
        $order->setStatus(OrderStatus::STOCK_RESERVED);
        $order->setCreatedAt($now);
        $order->setUpdatedAt($now);

        $stockReservation = new StockReservation();
        $stockReservation->setRelatedOrder($order);
        $stockReservation->setStatus(StockReservationStatus::RESERVED);
        $stockReservation->setCreatedAt($now);
        $stockReservation->setExpiresAt($now->modify('+15 minutes'));

        $order->setStockReservation($stockReservation);

        $this->entityManager->beginTransaction();

        try {
            $this->entityManager->persist($order);
            $this->entityManager->persist($stockReservation);
            $this->entityManager->flush();
            $this->entityManager->commit();

            return $order;
        } catch (\Throwable $exception) {
            $this->entityManager->rollback();

            throw $exception;
        }
    }

    public function cancelOrder(Order $order): Order
    {
        if ($order->getStatus() === OrderStatus::READY_FOR_PROCESSING) {
            throw new \DomainException('Ready for processing orders cannot be cancelled');
        }

        if ($order->getStatus() === OrderStatus::CANCELLED) {
            return $order;
        }

        $now = new \DateTimeImmutable();

        $this->entityManager->beginTransaction();

        try {
            $order->setStatus(OrderStatus::CANCELLED);
            $order->setUpdatedAt($now);

            if ($order->getStockReservation()) {
                $order->getStockReservation()->setStatus(StockReservationStatus::RELEASED);
            }

            if ($order->getPayment() && $order->getPayment()->getStatus() === 'pending') {
                $order->getPayment()->setStatus('failed');
                $order->getPayment()->setFailureReason('Order cancelled by customer');
                $order->getPayment()->setUpdatedAt($now);
            }

            $this->entityManager->flush();
            $this->entityManager->commit();

            return $order;
        } catch (\Throwable $exception) {
            $this->entityManager->rollback();

            throw $exception;
        }
    }
}