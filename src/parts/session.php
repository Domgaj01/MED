<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    $isHttps = isset($_SERVER["HTTPS"])
        && strtolower((string) $_SERVER["HTTPS"]) === "on";
    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "secure" => $isHttps,
        "httponly" => true,
        "samesite" => "Lax",
    ]);
    session_start();
}

function redirect_to(string $location): void
{
    header("Location: " . $location);
    exit;
}

function logged_in(): bool
{
    return isset($_SESSION["user_id"]);
}

function confirm_logged_in(): void
{
    if (!logged_in()) {
        redirect_to("login.php");
    }
}