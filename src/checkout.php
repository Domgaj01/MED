<?php
require_once __DIR__ . "/parts/session.php";
require_once __DIR__ . "/parts/db.php";
require_once __DIR__ . "/classes/BookingScheduleManager.php";
require_once __DIR__ . "/classes/BookingPaymentManager.php";
require_once __DIR__ . "/classes/StripeCheckoutClient.php";

$escape = static function (string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
};

$positiveInteger = static function ($value): ?int {
    if (!is_string($value) && !is_int($value)) {
        return null;
    }

    $integer = filter_var($value, FILTER_VALIDATE_INT);
    return $integer !== false && $integer > 0 ? $integer : null;
};

$validDate = static function ($value): bool {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }

    [$year, $month, $day] = array_map("intval", explode("-", $value));
    return checkdate($month, $day, $year);
};

$decodeJsonArray = static function ($value): ?array {
    if (!is_string($value)) {
        return null;
    }

    $decoded = json_decode($value, true);
    return json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : null;
};

if (!isset($_SESSION["checkout_csrf_token"]) || !is_string($_SESSION["checkout_csrf_token"])) {
    $_SESSION["checkout_csrf_token"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["checkout_csrf_token"];
$schedule = new BookingScheduleManager($conn);
$paymentManager = new BookingPaymentManager($conn);
$stripeSecretKey = getenv("STRIPE_SECRET_KEY");
$stripeWebhookSecret = getenv("STRIPE_WEBHOOK_SECRET");
$appBaseUrl = rtrim((string) getenv("APP_BASE_URL"), "/");
$stripeKeyIsTest = is_string($stripeSecretKey)
    && (
        strpos($stripeSecretKey, "sk_test_") === 0
        || strpos($stripeSecretKey, "rk_test_") === 0
    );
$appBaseParts = parse_url($appBaseUrl);
$appBaseIsValid = is_array($appBaseParts)
    && isset($appBaseParts["scheme"], $appBaseParts["host"])
    && !isset($appBaseParts["query"], $appBaseParts["fragment"], $appBaseParts["user"], $appBaseParts["pass"])
    && (
        $appBaseParts["scheme"] === "https"
        || (
            $appBaseParts["scheme"] === "http"
            && in_array(strtolower($appBaseParts["host"]), ["localhost", "127.0.0.1", "::1"], true)
        )
    );
$stripeConfigured = $stripeKeyIsTest
    && is_string($stripeWebhookSecret)
    && strpos($stripeWebhookSecret, "whsec_") === 0
    && $appBaseIsValid;
$pageError = "";
$statusMessage = "";
$order = null;
$pendingCheckoutUrl = null;
$pendingStatusUrl = null;
$confirmedBookingUrl = null;
$customerName = "";
$customerEmail = "";
$postedName = "";
$postedEmail = "";
$accountEmail = null;
$accountUsername = "";
$currentUserId = null;

if (logged_in()) {
    $currentUserId = (int) $_SESSION["user_id"];
    $accountStatement = $conn->prepare(
        "SELECT username, email, is_active
         FROM users
         WHERE user_id = ?
         LIMIT 1"
    );
    $accountStatement->bind_param("i", $currentUserId);
    $accountStatement->execute();
    $account = $accountStatement->get_result()->fetch_assoc();
    $accountStatement->close();

    if (!$account || (int) $account["is_active"] !== 1) {
        $_SESSION = [];
        session_destroy();
        redirect_to("login.php?return_to=checkout.php");
    }

    $accountUsername = (string) $account["username"];
    $accountEmail = is_string($account["email"]) && $account["email"] !== ""
        ? (string) $account["email"]
        : null;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $submittedToken = $_POST["csrf_token"] ?? null;
    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        $pageError = "Your checkout session has expired. Return to seat selection and try again.";
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && $pageError === "" && ($_POST["action"] ?? "") === "select") {
    $existingPayment = $_SESSION["stripe_checkout"] ?? null;
    if (is_array($existingPayment) && is_int($existingPayment["booking_id"] ?? null)) {
        try {
            $existingStatus = $paymentManager->getBookingStatus($existingPayment["booking_id"]);
            if ($existingStatus === "pending") {
                $pageError = "Finish your current Stripe checkout before starting another selection.";
            } else {
                unset($_SESSION["stripe_checkout"]);
            }
        } catch (mysqli_sql_exception $exception) {
            error_log("Existing checkout status could not be checked: " . $exception->getMessage());
            $pageError = "We couldn't check your existing checkout. Please try again.";
        }
    }

    if ($pageError === "") {
        unset($_SESSION["checkout_selection"], $_SESSION["checkout_customer"]);
    }

    // Mystery booking: the film is taken from the server session,
    // never from the browser.
    $isMysterySelection = ($_POST["mystery"] ?? "") === "1";
    $movieId = $isMysterySelection
        ? $positiveInteger($_SESSION["mystery_match_movie_id"] ?? null)
        : $positiveInteger($_POST["movie_id"] ?? null);
    $screeningId = $positiveInteger($_POST["screening_id"] ?? null);
    $date = $_POST["date"] ?? null;
    $ticketQuantities = $decodeJsonArray($_POST["ticket_quantities"] ?? null);
    $seatIds = $decodeJsonArray($_POST["seat_ids"] ?? null);

    if (
        $pageError === ""
        && (
            $movieId === null
            || $screeningId === null
            || !$validDate($date)
            || $ticketQuantities === null
            || $seatIds === null
            || $ticketQuantities === []
            || $seatIds === []
            || count($seatIds) > 12
        )
    ) {
        $pageError = "Your selection could not be checked. Return to seat selection and try again.";
    } elseif ($pageError === "") {
        $normalizedQuantities = [];
        $ticketCount = 0;
        foreach ($ticketQuantities as $ticketTypeId => $quantityValue) {
            $ticketTypeId = $positiveInteger((string) $ticketTypeId);
            $quantity = $positiveInteger($quantityValue);
            if ($ticketTypeId === null || $quantity === null || $quantity > 12) {
                $pageError = "Your ticket selection is invalid. Return to seat selection and try again.";
                break;
            }
            $normalizedQuantities[$ticketTypeId] = $quantity;
            $ticketCount += $quantity;
        }

        $normalizedSeatIds = [];
        foreach ($seatIds as $seatIdValue) {
            $seatId = $positiveInteger($seatIdValue);
            if ($seatId === null || in_array($seatId, $normalizedSeatIds, true)) {
                $pageError = "Your seat selection is invalid. Return to seat selection and try again.";
                break;
            }
            $normalizedSeatIds[] = $seatId;
        }

        if ($pageError === "" && ($ticketCount !== count($normalizedSeatIds) || $ticketCount > 12)) {
            $pageError = "Choose one seat for each ticket before continuing.";
        }

        if ($pageError === "") {
            try {
                $screening = $schedule->findScreening($screeningId, $movieId, $date, $isMysterySelection);
                if ($screening === null) {
                    $pageError = "That showtime is no longer available. Return to seat selection.";
                } else {
                    $ticketPrices = $schedule->getTicketPrices($screeningId);
                    $priceIds = array_map(
                        static fn(array $ticket): int => (int) $ticket["ticket_type_id"],
                        $ticketPrices
                    );
                    foreach (array_keys($normalizedQuantities) as $ticketTypeId) {
                        if (!in_array($ticketTypeId, $priceIds, true)) {
                            $pageError = "A selected ticket type is no longer available. Return to seat selection.";
                            break;
                        }
                    }

                    $availableSeats = $schedule->getSeats($screeningId, (int) $screening["hall_id"]);
                    $availableSeatIds = [];
                    foreach ($availableSeats as $seat) {
                        if ((int) $seat["is_occupied"] === 0) {
                            $availableSeatIds[] = (int) $seat["seat_id"];
                        }
                    }
                    foreach ($normalizedSeatIds as $seatId) {
                        if (!in_array($seatId, $availableSeatIds, true)) {
                            $pageError = "One or more selected seats are no longer available. Return to seat selection.";
                            break;
                        }
                    }
                }

                if ($pageError === "") {
                    $_SESSION["checkout_selection"] = [
                        "movie_id" => $movieId,
                        "date" => $date,
                        "screening_id" => $screeningId,
                        "ticket_quantities" => $normalizedQuantities,
                        "seat_ids" => $normalizedSeatIds,
                        "is_mystery" => $isMysterySelection,
                    ];
                    redirect_to("checkout.php");
                }
            } catch (mysqli_sql_exception $exception) {
                error_log("Checkout selection could not be validated: " . $exception->getMessage());
                $pageError = "We couldn't check your selection right now. Please try again.";
            }
        }
    }
}

$selection = $_SESSION["checkout_selection"] ?? null;
$savedCustomer = $_SESSION["checkout_customer"] ?? null;
$paymentContext = $_SESSION["stripe_checkout"] ?? null;

// Is this checkout for a mystery movie? (used to hide the film everywhere)
$isMystery = ($_POST["mystery"] ?? "") === "1"
    || (is_array($selection) && ($selection["is_mystery"] ?? false) === true);
$returnToSeatsUrl = $isMystery ? "mystery-book-tickets.php" : "book-tickets.php";

$activePaymentSeatLookup = [];
if (
    is_array($selection)
    && is_array($paymentContext)
    && is_int($paymentContext["booking_id"] ?? null)
    && is_string($paymentContext["selection_fingerprint"] ?? null)
    && hash_equals($paymentContext["selection_fingerprint"], hash("sha256", serialize($selection)))
) {
    try {
        $paymentStatus = $paymentManager->getBookingStatus($paymentContext["booking_id"]);
        if ($paymentStatus === "pending" || $paymentStatus === "confirmed") {
            $activePaymentSeatLookup = array_fill_keys(
                $paymentManager->getBookingSeatIds($paymentContext["booking_id"]),
                true
            );
        }
    } catch (mysqli_sql_exception $exception) {
        error_log("Checkout reservation could not be loaded: " . $exception->getMessage());
        $pageError = "We couldn't load your seat reservation. Please refresh the page.";
    }
}
if (is_array($savedCustomer)) {
    $customerName = is_string($savedCustomer["name"] ?? null) ? $savedCustomer["name"] : "";
    $customerEmail = is_string($savedCustomer["email"] ?? null) ? $savedCustomer["email"] : "";
}
if ($currentUserId !== null) {
    $customerName = $accountUsername;
    $customerEmail = $accountEmail ?? "";
}

if (!is_array($selection) && $pageError === "") {
    $pageError = "Your checkout selection is missing. Return to seat selection to start again.";
}

if (is_array($selection)) {
    $movieId = $positiveInteger($selection["movie_id"] ?? null);
    $screeningId = $positiveInteger($selection["screening_id"] ?? null);
    $date = $selection["date"] ?? null;
    $ticketQuantities = $selection["ticket_quantities"] ?? null;
    $seatIds = $selection["seat_ids"] ?? null;

    if (
        $movieId === null
        || $screeningId === null
        || !$validDate($date)
        || !is_array($ticketQuantities)
        || !is_array($seatIds)
    ) {
        unset($_SESSION["checkout_selection"], $_SESSION["checkout_customer"]);
        $pageError = "Your checkout selection is invalid. Return to seat selection and try again.";
    } else {
        try {
            $screening = $schedule->findScreening($screeningId, $movieId, $date, $isMystery);
            if ($screening === null) {
                $pageError = "That showtime is no longer available. Return to seat selection.";
            } else {
                $ticketPrices = $schedule->getTicketPrices($screeningId);
                $seats = $schedule->getSeats($screeningId, (int) $screening["hall_id"]);
                $ticketPriceById = [];
                foreach ($ticketPrices as $ticket) {
                    $ticketPriceById[(int) $ticket["ticket_type_id"]] = $ticket;
                }

                $selectedSeatLookup = [];
                foreach ($seatIds as $seatId) {
                    $seatId = $positiveInteger($seatId);
                    if ($seatId !== null) {
                        $selectedSeatLookup[$seatId] = true;
                    }
                }
                $selectedSeatRows = [];
                foreach ($seats as $seat) {
                    $seatId = (int) $seat["seat_id"];
                    if (isset($selectedSeatLookup[$seatId])) {
                        if (
                            (int) $seat["is_occupied"] === 1
                            && !isset($activePaymentSeatLookup[$seatId])
                        ) {
                            $pageError = "One or more selected seats are no longer available. Return to seat selection.";
                            break;
                        }
                        $selectedSeatRows[] = $seat;
                        unset($selectedSeatLookup[$seatId]);
                    }
                }

                $lineItems = [];
                $totalAmount = 0.0;
                $ticketCount = 0;
                foreach ($ticketQuantities as $ticketTypeId => $quantityValue) {
                    $ticketTypeId = $positiveInteger((string) $ticketTypeId);
                    $quantity = $positiveInteger($quantityValue);
                    if (
                        $ticketTypeId === null
                        || $quantity === null
                        || !isset($ticketPriceById[$ticketTypeId])
                    ) {
                        $pageError = "A selected ticket type is no longer available. Return to seat selection.";
                        break;
                    }
                    $ticket = $ticketPriceById[$ticketTypeId];
                    $unitPrice = (float) $ticket["ticket_price"];
                    $subtotal = $unitPrice * $quantity;
                    $lineItems[] = [
                        "name" => (string) $ticket["ticket_type_name"],
                        "quantity" => $quantity,
                        "unit_price" => $unitPrice,
                        "subtotal" => $subtotal,
                    ];
                    $ticketCount += $quantity;
                    $totalAmount += $subtotal;
                }

                if (
                    $pageError === ""
                    && ($selectedSeatLookup !== [] || count($selectedSeatRows) !== $ticketCount || $ticketCount === 0)
                ) {
                    $pageError = "Your seat and ticket selections don't match. Return to seat selection.";
                }

                if ($pageError === "") {
                    $order = [
                        // For mystery bookings the real title never leaves the server.
                        "movie_title" => $isMystery
                            ? "Mystery Movie"
                            : (string) $screening["movie_title"],
                        "is_mystery" => $isMystery,
                        "hall_name" => (string) $screening["hall_name"],
                        "start_time" => (string) $screening["start_time"],
                        "line_items" => $lineItems,
                        "seats" => $selectedSeatRows,
                        "ticket_count" => $ticketCount,
                        "total" => $totalAmount,
                    ];
                } else {
                    unset($_SESSION["checkout_selection"], $_SESSION["checkout_customer"]);
                }
            }
        } catch (mysqli_sql_exception $exception) {
            error_log("Checkout order could not be loaded: " . $exception->getMessage());
            $pageError = "We couldn't load your order right now. Please return to seat selection and try again.";
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && $pageError === "" && ($_POST["action"] ?? "") === "create-payment") {
    $nameInput = $_POST["customer_name"] ?? null;
    $emailInput = $_POST["customer_email"] ?? null;
    $postedName = is_string($nameInput) ? trim($nameInput) : "";
    $postedEmail = is_string($emailInput) ? strtolower(trim($emailInput)) : "";

    if ($currentUserId === null) {
        $pageError = "Sign in or create an account before paying.";
    } elseif ($order === null) {
        $pageError = "Your order is no longer available. Return to seat selection and try again.";
    } elseif ($postedName === "" || mb_strlen($postedName, "UTF-8") > 60) {
        $pageError = "Enter your name using 1 to 60 characters.";
    } elseif (
        strlen($postedEmail) > 250
        || filter_var($postedEmail, FILTER_VALIDATE_EMAIL) === false
    ) {
        $pageError = "Enter a valid email address.";
    } elseif ($accountEmail !== null && strcasecmp($accountEmail, $postedEmail) !== 0) {
        $pageError = "Use the email address saved on your account. You can change it in your profile.";
    } elseif (!$stripeConfigured) {
        $pageError = "Stripe test mode is not configured. Set the test secret key, webhook secret, and app base URL.";
    } else {
        if ($accountEmail === null) {
            try {
                $emailStatement = $conn->prepare(
                    "UPDATE users
                     SET email = ?
                     WHERE user_id = ?
                       AND (email IS NULL OR email = '')"
                );
                $emailStatement->bind_param("si", $postedEmail, $currentUserId);
                $emailStatement->execute();
                $emailSaved = $emailStatement->affected_rows === 1;
                $emailStatement->close();

                if (!$emailSaved) {
                    $pageError = "Your account email changed. Refresh checkout and try again.";
                } else {
                    $accountEmail = $postedEmail;
                }
            } catch (mysqli_sql_exception $exception) {
                if ($exception->getCode() === 1062) {
                    $pageError = "That email address is already connected to another account.";
                } else {
                    error_log("Checkout account email could not be saved: " . $exception->getMessage());
                    $pageError = "We couldn't save your account email. Please try again.";
                }
            }
        }

        if ($pageError !== "") {
            $customerName = $postedName;
            $customerEmail = $postedEmail;
        } else {
        $_SESSION["checkout_customer"] = [
            "name" => $postedName,
            "email" => $postedEmail,
        ];
        $customerName = $postedName;
        $customerEmail = $postedEmail;

        $selectionFingerprint = hash("sha256", serialize($selection));
        $existingPayment = $_SESSION["stripe_checkout"] ?? null;
        if (is_array($existingPayment) && is_int($existingPayment["booking_id"] ?? null)) {
            try {
                $existingStatus = $paymentManager->getBookingStatus($existingPayment["booking_id"]);
                if ($existingStatus === "pending") {
                    if (
                        ($existingPayment["selection_fingerprint"] ?? null) === $selectionFingerprint
                        && is_string($existingPayment["session_id"] ?? null)
                        && is_string($existingPayment["url"] ?? null)
                        && strpos($existingPayment["url"], "https://checkout.stripe.com/") === 0
                    ) {
                        $bookingAttached = $paymentManager->attachPendingBookingToCustomer(
                            $existingPayment["booking_id"],
                            $existingPayment["session_id"],
                            $currentUserId,
                            $postedName,
                            $postedEmail
                        );
                        if ($bookingAttached) {
                            redirect_to($existingPayment["url"]);
                        }
                        $pageError = "This pending checkout could not be attached to your account. Please return to seat selection and start again.";
                    } else {
                        $pageError = "Finish your existing Stripe checkout before creating another payment.";
                    }
                } elseif ($existingStatus === "confirmed") {
                    if (
                        ($existingPayment["selection_fingerprint"] ?? null) === $selectionFingerprint
                        && is_string($existingPayment["session_id"] ?? null)
                    ) {
                        redirect_to(
                            "checkout-success.php?session_id=" . rawurlencode($existingPayment["session_id"])
                        );
                    }
                    unset($_SESSION["stripe_checkout"]);
                } else {
                    unset($_SESSION["stripe_checkout"]);
                }
            } catch (mysqli_sql_exception $exception) {
                error_log("Existing checkout status could not be checked: " . $exception->getMessage());
                $pageError = "We couldn't check your existing checkout. Please try again.";
            }
        }

        if ($pageError === "") {
            $pendingBookingId = null;
            try {
                $paymentOrder = $paymentManager->createPendingBooking(
                    (int) $selection["screening_id"],
                    (int) $screening["hall_id"],
                    $selection["ticket_quantities"],
                    $selection["seat_ids"],
                    $postedName,
                    $postedEmail,
                    $order["movie_title"],
                    (int) $currentUserId
                );
                $pendingBookingId = $paymentOrder["booking_id"];

                $seatLabels = array_map(
                    static fn(array $seat): string => (string) $seat["row_number"] . (int) $seat["seat_number"],
                    $order["seats"]
                );
                $lineItems = [];
                foreach ($paymentOrder["line_items"] as $lineItem) {
                    $lineItems[] = [
                        "price_data" => [
                            "currency" => "dkk",
                            "product_data" => [
                                "name" => $lineItem["name"],
                                "description" => sprintf(
                                    "%s at %s · seats %s",
                                    date("j M Y H:i", strtotime($order["start_time"])),
                                    $order["hall_name"],
                                    implode(", ", $seatLabels)
                                ),
                            ],
                            "unit_amount" => $lineItem["unit_amount"],
                        ],
                        "quantity" => $lineItem["quantity"],
                    ];
                }

                $integrationIdentifierSuffix = "";
                for ($index = 0; $index < 8; $index++) {
                    $integrationIdentifierSuffix .= chr(random_int(97, 122));
                }

                $stripe = new StripeCheckoutClient($stripeSecretKey);
                $stripeSession = $stripe->createCheckoutSession([
                    "mode" => "payment",
                    "customer_email" => $postedEmail,
                    "client_reference_id" => (string) $pendingBookingId,
                    "line_items" => $lineItems,
                    "integration_identifier" => "med-checkout-" . $integrationIdentifierSuffix,
                    "expires_at" => time() + 1800,
                    "success_url" => $appBaseUrl
                        . "/checkout-success.php?session_id={CHECKOUT_SESSION_ID}",
                    "cancel_url" => $appBaseUrl . "/checkout.php?payment=cancelled",
                    "metadata" => [
                        "booking_id" => (string) $pendingBookingId,
                        "screening_id" => (string) $selection["screening_id"],
                    ],
                    "payment_intent_data" => [
                        "metadata" => [
                            "booking_id" => (string) $pendingBookingId,
                        ],
                    ],
                ], "booking-" . $pendingBookingId);

                $paymentManager->attachStripeSession(
                    $pendingBookingId,
                    $stripeSession["id"],
                    $stripeSession["expires_at"]
                );
                $_SESSION["stripe_checkout"] = [
                    "booking_id" => $pendingBookingId,
                    "session_id" => $stripeSession["id"],
                    "url" => $stripeSession["url"],
                    "selection_fingerprint" => $selectionFingerprint,
                    "is_mystery" => $isMystery,
                ];
                redirect_to($stripeSession["url"]);
            } catch (BookingSeatUnavailableException $exception) {
                $pageError = $exception->getMessage();
            } catch (Throwable $exception) {
                if ($pendingBookingId !== null) {
                    try {
                        $paymentManager->cancelPendingBooking($pendingBookingId);
                    } catch (Throwable $cleanupException) {
                        error_log("Failed to release checkout booking {$pendingBookingId}: " . $cleanupException->getMessage());
                    }
                }
                error_log("Stripe checkout could not be started: " . $exception->getMessage());
                $pageError = "We couldn't start the payment. Please try again.";
            }
        }
        }
    }
}

$paymentContext = $_SESSION["stripe_checkout"] ?? null;
if (
    is_array($paymentContext)
    && is_int($paymentContext["booking_id"] ?? null)
    && is_string($paymentContext["session_id"] ?? null)
    && is_string($paymentContext["url"] ?? null)
    && strpos($paymentContext["url"], "https://checkout.stripe.com/") === 0
) {
    try {
        $paymentStatus = $paymentManager->getBookingStatus($paymentContext["booking_id"]);
        if ($paymentStatus === "pending") {
            if ($currentUserId !== null && $accountEmail !== null) {
                $bookingAttached = $paymentManager->attachPendingBookingToCustomer(
                    $paymentContext["booking_id"],
                    $paymentContext["session_id"],
                    $currentUserId,
                    $customerName,
                    $accountEmail
                );
                if ($bookingAttached) {
                    $pendingCheckoutUrl = $paymentContext["url"];
                    $pendingStatusUrl = "checkout-success.php?session_id="
                        . rawurlencode($paymentContext["session_id"]);
                } else {
                    $pageError = "This pending checkout belongs to a different account. Please start a new booking.";
                }
            }
        } elseif ($paymentStatus === "confirmed") {
            $confirmedBookingUrl = "checkout-success.php?session_id="
                . rawurlencode($paymentContext["session_id"]);
        }
    } catch (mysqli_sql_exception $exception) {
        error_log("Checkout payment status could not be loaded: " . $exception->getMessage());
        if ($pageError === "") {
            $pageError = "We couldn't load your payment status. Please refresh the page.";
        }
    }
}
if (
    ($_GET["payment"] ?? null) === "cancelled"
    && $pendingCheckoutUrl !== null
) {
    $statusMessage = "Payment wasn't completed. Your seats are held temporarily; resume checkout below or return to seats after the hold expires.";
}
?>
<?php include __DIR__ . "/header.php"; ?>

<main class="mx-auto min-h-[650px] w-[min(100%-2rem,1120px)] py-10 sm:w-[min(100%-3rem,1120px)] sm:py-14">
    <div class="mb-9">
        <a class="text-sm font-semibold text-[#c5c5c5] transition hover:text-white" href="javascript:history.back()">&larr; Back to seat selection</a>
        <p class="mt-7 text-xs font-bold uppercase tracking-[0.18em] text-[#ef5552]">Mystery Cinema · Checkout</p>
        <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.04em] sm:text-4xl">Review your order</h1>
        <p class="mt-2 text-sm text-[#a6a6a6] sm:text-base">Check your seats, sign in or create an account, and confirm payer details before payment.</p>
    </div>

    <?php if ($pageError !== ""): ?>
        <p class="mb-6 rounded-xl border border-red-400/20 bg-red-950/30 p-4 text-sm text-red-100" role="alert"><?= $escape($pageError) ?></p>
    <?php endif; ?>
    <?php if ($statusMessage !== ""): ?>
        <p class="mb-6 rounded-xl border border-emerald-400/20 bg-emerald-950/30 p-4 text-sm text-emerald-100" role="status"><?= $escape($statusMessage) ?></p>
    <?php endif; ?>

    <?php if ($order !== null): ?>
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1.1fr)_minmax(19rem,0.9fr)]">
            <section class="rounded-2xl border border-white/[0.07] bg-[#191919] p-5 sm:p-7" aria-labelledby="order-summary-title">
                <div class="flex items-start justify-between gap-4 border-b border-white/10 pb-5">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#ef5552]"><?= $order["is_mystery"] ? "Your mystery movie" : "Your movie" ?></p>
                        <h2 class="mt-2 text-2xl font-bold" id="order-summary-title"><?= $escape($order["movie_title"]) ?></h2>
                        <?php if ($order["is_mystery"]): ?>
                            <p class="mt-1 text-sm text-[#aaa]">Revealed at screening</p>
                        <?php endif; ?>
                        <p class="mt-2 text-sm text-[#aaa]">
                            <?= $escape(date("l, j F Y · H:i", strtotime($order["start_time"]))) ?>
                            <span class="px-1 text-white/30">·</span>
                            <?= $escape($order["hall_name"]) ?>
                        </p>
                    </div>
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-[#b90504]/15 text-lg text-[#ff7774]" aria-hidden="true"><?= $order["is_mystery"] ? "?" : "▶" ?></span>
                </div>

                <div class="border-b border-white/10 py-5">
                    <h3 class="text-sm font-bold">Seats <span class="font-normal text-[#999]">(<?= $order["ticket_count"] ?>)</span></h3>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <?php foreach ($order["seats"] as $seat): ?>
                            <span class="rounded-lg border border-white/10 bg-white/[0.04] px-3 py-1.5 text-sm font-semibold">
                                <?= $escape((string) $seat["row_number"] . (int) $seat["seat_number"]) ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="space-y-4 py-5">
                    <?php foreach ($order["line_items"] as $lineItem): ?>
                        <div class="flex items-center justify-between gap-4 text-sm">
                            <span class="text-[#c5c5c5]"><?= $escape($lineItem["name"]) ?> × <?= $lineItem["quantity"] ?></span>
                            <span class="font-semibold"><?= number_format($lineItem["subtotal"], 2, ",", ".") ?> DKK</span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="flex items-center justify-between gap-4 border-t border-white/10 pt-5">
                    <span class="font-bold">Total</span>
                    <strong class="text-2xl"><?= number_format($order["total"], 2, ",", ".") ?> <span class="text-sm font-semibold text-[#aaa]">DKK</span></strong>
                </div>
                <p class="mt-3 text-xs leading-5 text-[#888]">Availability is checked again before payment. Seats are held for up to 45 minutes after you continue to Stripe Checkout.</p>
            </section>

            <div class="grid gap-5">
                <?php if (!logged_in()): ?>
                    <section class="rounded-2xl border border-white/[0.07] bg-[#191919] p-5 sm:p-7" aria-labelledby="customer-details-title">
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#ef5552]">Account required</p>
                        <h2 class="mt-2 text-xl font-bold" id="customer-details-title">Sign in to continue</h2>
                        <p class="mt-2 text-sm leading-6 text-[#999]">Your seat selection is saved. Sign in or create an account before paying so this booking is attached to your profile.</p>
                        <a class="mt-6 flex min-h-12 items-center justify-center rounded-xl bg-accent px-5 text-sm font-extrabold text-white transition hover:bg-accent-dark" href="login.php?return_to=checkout.php">Sign in</a>
                        <a class="mt-3 flex min-h-11 items-center justify-center rounded-xl border border-white/15 px-5 text-sm font-bold text-white transition hover:bg-white/5" href="create_user.php?return_to=checkout.php">Create an account</a>
                    </section>
                <?php elseif ($pendingCheckoutUrl !== null): ?>
                    <section class="rounded-2xl border border-white/[0.07] bg-[#191919] p-5 sm:p-7" aria-labelledby="customer-details-title">
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#ef5552]">Signed-in checkout</p>
                        <h2 class="mt-2 text-xl font-bold" id="customer-details-title">Your payment is waiting</h2>
                        <p class="mt-2 text-sm leading-6 text-[#999]">Your seats are temporarily held. Resume the Stripe Checkout session to finish paying, or check its status if you already paid.</p>
                        <a class="mt-6 flex min-h-12 items-center justify-center rounded-xl bg-accent px-5 text-sm font-extrabold text-white transition hover:bg-accent-dark" href="<?= $escape($pendingCheckoutUrl) ?>">Resume secure payment</a>
                        <a class="mt-3 flex min-h-11 items-center justify-center rounded-xl border border-white/15 px-5 text-sm font-bold text-white transition hover:bg-white/5" href="<?= $escape($pendingStatusUrl) ?>">Check payment status</a>
                    </section>
                <?php elseif ($confirmedBookingUrl !== null): ?>
                    <section class="rounded-2xl border border-emerald-400/20 bg-[#191919] p-5 sm:p-7" aria-labelledby="customer-details-title">
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-emerald-300">Payment confirmed</p>
                        <h2 class="mt-2 text-xl font-bold" id="customer-details-title">Your booking is confirmed</h2>
                        <a class="mt-6 flex min-h-12 items-center justify-center rounded-xl bg-accent px-5 text-sm font-extrabold text-white transition hover:bg-accent-dark" href="<?= $escape($confirmedBookingUrl) ?>">View booking</a>
                    </section>
                <?php else: ?>
                    <section class="rounded-2xl border border-white/[0.07] bg-[#191919] p-5 sm:p-7" aria-labelledby="customer-details-title">
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#ef5552]">Signed-in checkout</p>
                        <h2 class="mt-2 text-xl font-bold" id="customer-details-title">Payer details</h2>
                        <p class="mt-2 text-sm leading-6 text-[#999]">This booking will be saved to your account.</p>

                        <form class="mt-6 space-y-4" action="checkout.php" method="post">
                            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                            <input type="hidden" name="action" value="create-payment">
                            <label class="block text-sm font-medium text-[#ddd]" for="customer-name">
                                Full name
                                <input class="mt-2 h-12 w-full rounded-xl border border-white/10 bg-[#242424] px-4 text-sm text-white outline-none transition placeholder:text-white/30 focus:border-red-400/60" id="customer-name" name="customer_name" type="text" maxlength="60" autocomplete="name" value="<?= $escape($postedName !== "" ? $postedName : $customerName) ?>" required>
                            </label>
                            <label class="block text-sm font-medium text-[#ddd]" for="customer-email">
                                Email address
                                <input class="mt-2 h-12 w-full rounded-xl border border-white/10 bg-[#242424] px-4 text-sm text-white outline-none transition placeholder:text-white/30 focus:border-red-400/60" id="customer-email" name="customer_email" type="email" maxlength="250" autocomplete="email" value="<?= $escape($accountEmail ?? ($postedEmail !== "" ? $postedEmail : $customerEmail)) ?>" <?= $accountEmail !== null ? "readonly" : "" ?> required>
                            </label>
                            <?php if ($accountEmail === null): ?>
                                <p class="text-xs leading-5 text-[#888]">This email will be saved to your account and booking. You can update it later in your profile.</p>
                            <?php endif; ?>
                            <button class="min-h-12 w-full rounded-xl bg-accent px-5 text-sm font-extrabold text-white transition hover:bg-accent-dark focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-red-300 disabled:cursor-not-allowed disabled:opacity-50" type="submit" <?= $stripeConfigured ? "" : "disabled" ?>>
                                Pay securely with Stripe
                            </button>
                        </form>
                    </section>
                <?php endif; ?>

                <section class="rounded-2xl border border-white/[0.07] bg-[#191919] p-5 sm:p-6" aria-labelledby="payment-title">
                    <div class="flex items-center gap-3">
                        <span class="grid size-10 place-items-center rounded-xl bg-white/[0.05] text-[#bbb]" aria-hidden="true">⌑</span>
                        <div>
                            <h2 class="text-sm font-bold" id="payment-title">Payment</h2>
                            <p class="mt-1 text-xs text-[#999]"><?= $stripeConfigured ? "Stripe test mode" : "Stripe setup required" ?></p>
                        </div>
                    </div>
                    <?php if ($stripeConfigured): ?>
                        <p class="mt-4 text-sm leading-6 text-[#999]">Card details are entered securely on Stripe. This site stores the booking and seat hold, but never receives or stores card numbers.</p>
                    <?php else: ?>
                        <p class="mt-4 text-sm leading-6 text-[#999]">Set Stripe test credentials and the local app URL in the server environment to enable payment.</p>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    <?php else: ?>
        <?php if ($pendingCheckoutUrl !== null && logged_in()): ?>
            <section class="mb-6 rounded-2xl border border-white/[0.07] bg-[#191919] p-5 sm:p-7" aria-labelledby="pending-checkout-title">
                <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#ef5552]">Existing checkout</p>
                <h2 class="mt-2 text-xl font-bold" id="pending-checkout-title">Finish or verify your current payment</h2>
                <p class="mt-2 text-sm leading-6 text-[#999]">If you already paid, check the payment status below. Do not pay again if Stripe says it is complete.</p>
                <a class="mt-6 inline-flex min-h-12 items-center justify-center rounded-xl border border-white/15 px-5 text-sm font-bold text-white transition hover:bg-white/5" href="<?= $escape($pendingStatusUrl) ?>">Check payment status</a>
                <a class="mt-6 inline-flex min-h-12 items-center justify-center rounded-xl bg-accent px-5 text-sm font-extrabold text-white transition hover:bg-accent-dark" href="<?= $escape($pendingCheckoutUrl) ?>">Resume current checkout</a>
        <?php elseif (!logged_in()): ?>
            <section class="mb-6 rounded-2xl border border-white/[0.07] bg-[#191919] p-5 sm:p-7">
                <h2 class="text-xl font-bold">Sign in to continue</h2>
                <p class="mt-2 text-sm leading-6 text-[#999]">Sign in or create an account before paying so your booking is saved to your profile.</p>
                <div class="mt-5 flex flex-wrap gap-3">
                    <a class="inline-flex min-h-12 items-center justify-center rounded-xl bg-accent px-5 text-sm font-extrabold text-white transition hover:bg-accent-dark" href="login.php?return_to=checkout.php">Sign in</a>
                    <a class="inline-flex min-h-12 items-center justify-center rounded-xl border border-white/15 px-5 text-sm font-bold text-white transition hover:bg-white/5" href="create_user.php?return_to=checkout.php">Create an account</a>
                </div>
            </section>
        <?php endif; ?>
        <a class="inline-flex min-h-12 items-center rounded-xl border border-white/15 px-5 text-sm font-bold text-white transition hover:bg-white/5" href="<?= $escape($returnToSeatsUrl) ?>">Return to seat selection</a>
    <?php endif; ?>
</main>

<?php include __DIR__ . "/footer.php"; ?>