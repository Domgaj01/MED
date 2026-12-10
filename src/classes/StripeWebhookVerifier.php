<?php

class StripeWebhookVerifier
{
    public static function isValid(string $payload, ?string $signatureHeader, string $signingSecret): bool
    {
        if ($signatureHeader === null || $signatureHeader === "" || $signingSecret === "") {
            return false;
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(",", $signatureHeader) as $component) {
            $parts = explode("=", trim($component), 2);
            if (count($parts) !== 2) {
                continue;
            }
            if ($parts[0] === "t" && ctype_digit($parts[1])) {
                $timestamp = (int) $parts[1];
            } elseif ($parts[0] === "v1") {
                $signatures[] = $parts[1];
            }
        }

        if ($timestamp === null || abs(time() - $timestamp) > 300 || $signatures === []) {
            return false;
        }

        $expectedSignature = hash_hmac("sha256", $timestamp . "." . $payload, $signingSecret);
        foreach ($signatures as $signature) {
            if (hash_equals($expectedSignature, $signature)) {
                return true;
            }
        }

        return false;
    }
}
