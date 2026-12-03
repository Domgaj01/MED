<?php

require_once __DIR__ . "/parts/session.php";
require_once __DIR__ . "/parts/db.php";
require_once __DIR__ . "/classes/AdminCsrfToken.php";

// Only accept form submissions using POST.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    redirect_to("about.php#contact");
}

// Check the CSRF security token.
if (!AdminCsrfToken::isValid($_POST["csrf_token"] ?? null)) {
    $_SESSION["contact_error"] = "Your form session expired. Please try again.";
    redirect_to("about.php#contact");
}

// Read and clean the submitted values.
$name = isset($_POST["name"]) && is_string($_POST["name"])
    ? trim($_POST["name"])
    : "";

$email = isset($_POST["email"]) && is_string($_POST["email"])
    ? trim($_POST["email"])
    : "";

$subject = isset($_POST["subject"]) && is_string($_POST["subject"])
    ? trim($_POST["subject"])
    : "";

$message = isset($_POST["message"]) && is_string($_POST["message"])
    ? trim($_POST["message"])
    : "";

// Count characters safely, including UTF-8 characters.
$characterLength = function (string $value): int {
    return function_exists("mb_strlen")
        ? mb_strlen($value, "UTF-8")
        : strlen($value);
};

// Validate all submitted information.
if (
    $name === "" ||
    $characterLength($name) > 100 ||
    $email === "" ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    $characterLength($email) > 255 ||
    $subject === "" ||
    $characterLength($subject) > 150 ||
    $message === "" ||
    $characterLength($message) > 10000
) {
    $_SESSION["contact_error"] = "Please check your details and try again.";
    redirect_to("about.php#contact");
}

// Save the message using a prepared statement.
try {
    $stmt = $conn->prepare(
        "INSERT INTO contact_messages (name, email, subject, message)
         VALUES (?, ?, ?, ?)"
    );

    $stmt->bind_param("ssss", $name, $email, $subject, $message);
    $stmt->execute();
    $stmt->close();

    $_SESSION["contact_success"] = "Thank you! Your message has been sent successfully.";

} catch (Throwable $exception) {

    // Keep technical database errors out of the public page.
    error_log("Contact form submission failed: " . $exception->getMessage());

    $_SESSION["contact_error"] = "Sorry, your message could not be sent. Please try again.";
}

// Redirect to prevent duplicate submissions on refresh.
redirect_to("about.php#contact");
