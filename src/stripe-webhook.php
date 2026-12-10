<?php
require_once __DIR__ . "/parts/db.php";
require_once __DIR__ . "/classes/BookingPaymentManager.php";
require_once __DIR__ . "/classes/StripeWebhookVerifier.php";

header("Content-Type: text/plain; charset=utf-8");

if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
    http_response_code(405);
    echo "Method not allowed";
    exit;
}

$webhookSecret = getenv("STRIPE_WEBHOOK_SECRET");
if (!is_string($webhookSecret) || strpos($webhookSecret, "whsec_") !== 0) {
    error_log("Stripe webhook secret is not configured.");
    http_response_code(500);
    echo "Webhook configuration error";
    exit;
}

$payload = file_get_contents("php://input");
$signature = $_SERVER["HTTP_STRIPE_SIGNATURE"] ?? null;
if (!is_string($payload) || strlen($payload) > 1048576) {
    http_response_code(400);
    echo "Invalid request body";
    exit;
}

if (!StripeWebhookVerifier::isValid($payload, is_string($signature) ? $signature : null, $webhookSecret)) {
    http_response_code(400);
    echo "Invalid signature";
    exit;
}

$event = json_decode($payload, true);
if (
    json_last_error() !== JSON_ERROR_NONE
    || !is_array($event)
    || !is_string($event["type"] ?? null)
    || !is_array($event["data"]["object"] ?? null)
) {
    http_response_code(400);
    echo "Invalid event";
    exit;
}

$supportedEvents = [
    "checkout.session.completed",
    "checkout.session.async_payment_succeeded",
    "checkout.session.expired",
    "checkout.session.async_payment_failed",
];
if (!in_array($event["type"], $supportedEvents, true)) {
    http_response_code(200);
    echo "Event ignored";
    exit;
}

try {
    $paymentManager = new BookingPaymentManager($conn);
    $paymentManager->processCheckoutEvent($event["data"]["object"], $event["type"]);
    http_response_code(200);
    echo "Event processed";
} catch (Throwable $exception) {
    error_log("Stripe webhook processing failed: " . $exception->getMessage());
    http_response_code(500);
    echo "Event processing failed";
}
