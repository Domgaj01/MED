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

// Read and clean submitted values.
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

// Validate submitted information.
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

// Save the message to the database first.
try {
    $stmt = $conn->prepare(
        "INSERT INTO contact_messages (name, email, subject, message)
         VALUES (?, ?, ?, ?)"
    );

    $stmt->bind_param("ssss", $name, $email, $subject, $message);
    $stmt->execute();
    $stmt->close();

} catch (Throwable $exception) {
    error_log("Contact form database error: " . $exception->getMessage());

    $_SESSION["contact_error"] =
        "Sorry, your message could not be saved. Please try again.";

    redirect_to("about.php#contact");
}


// Send the message to the cinema and a confirmation to the customer.
try {
    require_once __DIR__ . "/../vendor/autoload.php";

    $mailConfig = require __DIR__ . "/parts/mail_config.local.php";

    if (!is_array($mailConfig)) {
        throw new RuntimeException("Invalid email configuration.");
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

    $mail->isSMTP();
    $mail->Host = $mailConfig["smtp_host"];
    $mail->SMTPAuth = true;
    $mail->Username = $mailConfig["smtp_username"];
    $mail->Password = $mailConfig["smtp_password"];
    $mail->SMTPSecure =
        \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int) $mailConfig["smtp_port"];

    $mail->CharSet = "UTF-8";

    $mail->setFrom(
        $mailConfig["from_email"],
        $mailConfig["from_name"]
    );

    // Prepare safe content for the email.
    $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
    $safeEmail = htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
    $safeSubject = htmlspecialchars($subject, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
    $safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"));

    // 1. Send the user's message to Mystery Cinema.
    $mail->addAddress("mysterycinema.team@gmail.com");
    $mail->addReplyTo($email, $name);

    $mail->isHTML(true);
    $mail->Subject = "New contact form message: " . $subject;

    $mail->Body = "
        <h2>New contact form message</h2>
        <p><strong>Name:</strong> {$safeName}</p>
        <p><strong>Email:</strong> {$safeEmail}</p>
        <p><strong>Subject:</strong> {$safeSubject}</p>
        <p><strong>Message:</strong><br>{$safeMessage}</p>
    ";

    $mail->AltBody =
        "New contact form message\n\n" .
        "Name: {$name}\n" .
        "Email: {$email}\n" .
        "Subject: {$subject}\n\n" .
        "Message:\n{$message}";

    $mail->send();

    // 2. Send a confirmation email to the customer.
    $mail->clearAddresses();
    $mail->clearReplyTos();
    $mail->addAddress($email, $name);

    $mail->Subject = "Thank you for contacting Mystery Cinema";

    $mail->Body = "
        <div style='font-family: Arial, sans-serif; line-height: 1.6;'>
            <h2>Thank you for contacting Mystery Cinema!</h2>
            <p>Hello {$safeName},</p>
            <p>
                Thank you for your message. We have received it
                and our team will get back to you as soon as possible.
            </p>
            <p>Best regards,<br>Mystery Cinema Team</p>
        </div>
    ";

    $mail->AltBody =
        "Hello {$name},\n\n" .
        "Thank you for contacting Mystery Cinema. " .
        "We have received your message and our team will get back " .
        "to you as soon as possible.\n\n" .
        "Best regards,\nMystery Cinema Team";

    $mail->send();

    $_SESSION["contact_success"] =
        "Thank you! Your message has been received and a confirmation email has been sent to you.";

} catch (Throwable $exception) {
    error_log("Contact email failed: " . $exception->getMessage());

    $_SESSION["contact_success"] =
        "Your message has been received, but we could not send all emails.";
}
