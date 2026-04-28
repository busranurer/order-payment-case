<?php

namespace App\Controller;

use App\Entity\Order;
use App\Service\OrderService;
use App\Service\PaymentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

class OrderController extends AbstractController
{
    /**
     * @Route("/api/orders", name="create_order", methods={"POST"})
     */
    public function create(Request $request, OrderService $orderService): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);

        if (!is_array($payload)) {
            return $this->json([
                'error' => 'Invalid JSON body',
            ], 400);
        }

        if (empty($payload['customerId']) || empty($payload['totalAmount'])) {
            return $this->json([
                'error' => 'customerId and totalAmount are required',
            ], 400);
        }

        $order = $orderService->createOrder(
            $payload['customerId'],
            (int) $payload['totalAmount']
        );

        return $this->json($this->serializeOrder($order), 201);
    }

    /**
     * @Route("/api/orders/{id}", name="get_order", methods={"GET"})
     */
    public function show(Order $order): JsonResponse
    {
        return $this->json($this->serializeOrder($order));
    }

    /**
     * @Route("/api/orders/{id}/pay", name="pay_order", methods={"POST"})
     */
    public function pay(Order $order, Request $request, PaymentService $paymentService): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);

        if (!is_array($payload)) {
            $payload = [];
        }

        try {
            $payment = $paymentService->pay($order, $payload['scenario'] ?? null);
        } catch (\DomainException $exception) {
            return $this->json([
                'error' => $exception->getMessage(),
            ], 409);
        }

        return $this->json([
            'orderId' => $order->getId(),
            'orderStatus' => $order->getStatus(),
            'payment' => $this->serializePayment($payment),
            'stockReservation' => $this->serializeStockReservation($order),
        ]);
    }

    /**
     * @Route("/api/orders/{id}/cancel", name="cancel_order", methods={"POST"})
     */
    public function cancel(Order $order, OrderService $orderService): JsonResponse
    {
        $wasAlreadyCancelled = $order->getStatus() === 'cancelled';

        try {
            $order = $orderService->cancelOrder($order);
        } catch (\DomainException $exception) {
            return $this->json([
                'error' => $exception->getMessage(),
            ], 409);
        }

        if ($wasAlreadyCancelled) {
            return $this->json([
                'message' => 'Order is already cancelled',
                'orderId' => $order->getId(),
                'orderStatus' => $order->getStatus(),
            ]);
        }

        return $this->json([
            'orderId' => $order->getId(),
            'orderStatus' => $order->getStatus(),
            'payment' => $order->getPayment() ? $this->serializePayment($order->getPayment()) : null,
            'stockReservation' => $this->serializeStockReservation($order),
        ]);
    }

    private function serializeOrder(Order $order): array
    {
        return [
            'id' => $order->getId(),
            'customerId' => $order->getCustomerId(),
            'status' => $order->getStatus(),
            'totalAmount' => $order->getTotalAmount(),
            'payment' => $order->getPayment() ? $this->serializePayment($order->getPayment()) : null,
            'stockReservation' => $this->serializeStockReservation($order),
        ];
    }

    private function serializePayment($payment): array
    {
        return [
            'status' => $payment->getStatus(),
            'amount' => $payment->getAmount(),
            'providerTransactionId' => $payment->getProviderTransactionId(),
            'failureReason' => $payment->getFailureReason(),
        ];
    }

    private function serializeStockReservation(Order $order): ?array
    {
        if (!$order->getStockReservation()) {
            return null;
        }

        return [
            'status' => $order->getStockReservation()->getStatus(),
            'expiresAt' => $order->getStockReservation()->getExpiresAt()
                ? $order->getStockReservation()->getExpiresAt()->format(DATE_ATOM)
                : null,
        ];
    }
}