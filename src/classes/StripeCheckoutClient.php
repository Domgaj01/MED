<?php

require_once dirname(__DIR__, 2) . "/vendor/autoload.php";

class StripeCheckoutClient
{
    private \Stripe\StripeClient $client;

    public function __construct(string $secretKey)
    {
        if (
            strpos($secretKey, "sk_test_") !== 0
            && strpos($secretKey, "rk_test_") !== 0
        ) {
            throw new InvalidArgumentException("Only Stripe test-mode secret keys are accepted.");
        }

        $this->client = new \Stripe\StripeClient([
            "api_key" => $secretKey,
            "stripe_version" => "2026-11-18.endive",
        ]);
    }

    public function createCheckoutSession(array $parameters, string $idempotencyKey): array
    {
        try {
            $session = $this->client->checkout->sessions->create(
                $parameters,
                ["idempotency_key" => $idempotencyKey]
            );
        } catch (\Stripe\Exception\ApiErrorException $exception) {
            error_log("Stripe Checkout request failed: " . $exception->getMessage());
            throw new RuntimeException(
                "Stripe could not start the payment. Check the test-mode configuration and try again.",
                0,
                $exception
            );
        }

        $response = $session->toArray();

        if (
            !is_string($response["id"] ?? null)
            || !is_string($response["url"] ?? null)
            || strpos($response["url"], "https://checkout.stripe.com/") !== 0
            || !is_int($response["expires_at"] ?? null)
        ) {
            throw new RuntimeException("Stripe returned an invalid checkout session.");
        }

        return $response;
    }

    public function retrieveCheckoutSession(string $sessionId): array
    {
        if (strpos($sessionId, "cs_test_") !== 0) {
            throw new InvalidArgumentException("Only Stripe test-mode checkout sessions are accepted.");
        }

        try {
            $session = $this->client->checkout->sessions->retrieve($sessionId);
        } catch (\Stripe\Exception\ApiErrorException $exception) {
            error_log("Stripe Checkout session lookup failed: " . $exception->getMessage());
            throw new RuntimeException(
                "Stripe could not verify the checkout session. Please try again.",
                0,
                $exception
            );
        }

        return $session->toArray();
    }

    public function retrieveCheckoutSessionForRefund(string $sessionId): array
    {
        if (strpos($sessionId, "cs_test_") !== 0) {
            throw new InvalidArgumentException("Only Stripe test-mode checkout sessions are accepted.");
        }

        try {
            $session = $this->client->checkout->sessions->retrieve(
                $sessionId,
                ["expand" => ["payment_intent"]]
            );
        } catch (\Stripe\Exception\ApiErrorException $exception) {
            error_log("Stripe refund session lookup failed: " . $exception->getMessage());
            throw new RuntimeException(
                "Stripe could not verify the payment for refund.",
                0,
                $exception
            );
        }

        return $session->toArray();
    }

    public function createFullRefund(string $paymentIntentId, string $idempotencyKey): array
    {
        if (strpos($paymentIntentId, "pi_") !== 0) {
            throw new InvalidArgumentException("Invalid Stripe PaymentIntent ID.");
        }

        try {
            $refund = $this->client->refunds->create(
                ["payment_intent" => $paymentIntentId],
                ["idempotency_key" => $idempotencyKey]
            );
        } catch (\Stripe\Exception\ApiErrorException $exception) {
            error_log("Stripe refund request failed: " . $exception->getMessage());
            throw new RuntimeException(
                "Stripe could not process the refund. The booking has not been cancelled.",
                0,
                $exception
            );
        }

        return $refund->toArray();
    }
}
