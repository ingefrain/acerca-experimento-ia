<?php

namespace App\Billing;

interface BillingGateway
{
    public function createPlan(array $data, string $idempotencyKey): array;

    public function getPlan(string $id): array;

    public function createSubscription(array $data, string $idempotencyKey): array;

    public function getSubscription(string $id): array;

    public function updateSubscription(string $id, array $data, string $idempotencyKey): array;

    public function createCheckoutOrder(array $data, string $idempotencyKey): array;

    public function getCheckoutOrder(string $id): array;

    public function getAuthorizedPayment(string $id): array;

    public function getPayment(string $id): array;

    public function findInvoiceByPayment(string $paymentId): array;

    public function getAccount(): array;
}
