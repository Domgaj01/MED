<?php
require_once __DIR__ . "/parts/session.php";
require_once __DIR__ . "/parts/db.php";
require_once __DIR__ . "/classes/BookingScheduleManager.php";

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
$pageError = "";
$statusMessage = "";
$order = null;
$customerName = "";
$customerEmail = "";
$postedName = "";
$postedEmail = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $submittedToken = $_POST["csrf_token"] ?? null;
    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        $pageError = "Your checkout session has expired. Return to seat selection and try again.";
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && $pageError === "" && ($_POST["action"] ?? "") === "select") {
    unset($_SESSION["checkout_selection"], $_SESSION["checkout_customer"]);

    $movieId = $positiveInteger($_POST["movie_id"] ?? null);
    $screeningId = $positiveInteger($_POST["screening_id"] ?? null);
    $date = $_POST["date"] ?? null;
    $ticketQuantities = $decodeJsonArray($_POST["ticket_quantities"] ?? null);
    $seatIds = $decodeJsonArray($_POST["seat_ids"] ?? null);

    if (
        $movieId === null
        || $screeningId === null
        || !$validDate($date)
        || $ticketQuantities === null
        || $seatIds === null
        || $ticketQuantities === []
        || $seatIds === []
        || count($seatIds) > 12
    ) {
        $pageError = "Your selection could not be checked. Return to seat selection and try again.";
    } else {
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
                $screening = $schedule->findScreening($screeningId, $movieId, $date);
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
if (is_array($savedCustomer)) {
    $customerName = is_string($savedCustomer["name"] ?? null) ? $savedCustomer["name"] : "";
    $customerEmail = is_string($savedCustomer["email"] ?? null) ? $savedCustomer["email"] : "";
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
            $screening = $schedule->findScreening($screeningId, $movieId, $date);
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
                        if ((int) $seat["is_occupied"] === 1) {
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
                        "movie_title" => (string) $screening["movie_title"],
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

if ($_SERVER["REQUEST_METHOD"] === "POST" && $pageError === "" && ($_POST["action"] ?? "") === "save-details") {
    $nameInput = $_POST["customer_name"] ?? null;
    $emailInput = $_POST["customer_email"] ?? null;
    $postedName = is_string($nameInput) ? trim($nameInput) : "";
    $postedEmail = is_string($emailInput) ? trim($emailInput) : "";

    if ($order === null) {
        $pageError = "Your order is no longer available. Return to seat selection and try again.";
    } elseif ($postedName === "" || mb_strlen($postedName, "UTF-8") > 100) {
        $pageError = "Enter your name using 1 to 100 characters.";
    } elseif (
        strlen($postedEmail) > 254
        || filter_var($postedEmail, FILTER_VALIDATE_EMAIL) === false
    ) {
        $pageError = "Enter a valid email address.";
    } else {
        $_SESSION["checkout_customer"] = [
            "name" => $postedName,
            "email" => $postedEmail,
        ];
        $customerName = $postedName;
        $customerEmail = $postedEmail;
        $statusMessage = "Your contact details are saved for this checkout preview. No booking or payment has been submitted.";
    }
}
?>
<?php include __DIR__ . "/header.php"; ?>

<main class="mx-auto min-h-[650px] w-[min(100%-2rem,1120px)] py-10 sm:w-[min(100%-3rem,1120px)] sm:py-14">
    <div class="mb-9">
        <a class="text-sm font-semibold text-[#c5c5c5] transition hover:text-white" href="javascript:history.back()">&larr; Back to seat selection</a>
        <p class="mt-7 text-xs font-bold uppercase tracking-[0.18em] text-[#ef5552]">Mystery Cinema · Checkout</p>
        <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.04em] sm:text-4xl">Review your order</h1>
        <p class="mt-2 text-sm text-[#a6a6a6] sm:text-base">Check your seats and add your contact details before payment.</p>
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
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#ef5552]">Your movie</p>
                        <h2 class="mt-2 text-2xl font-bold" id="order-summary-title"><?= $escape($order["movie_title"]) ?></h2>
                        <p class="mt-2 text-sm text-[#aaa]">
                            <?= $escape(date("l, j F Y · H:i", strtotime($order["start_time"]))) ?>
                            <span class="px-1 text-white/30">·</span>
                            <?= $escape($order["hall_name"]) ?>
                        </p>
                    </div>
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-[#b90504]/15 text-lg text-[#ff7774]" aria-hidden="true">▶</span>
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
                <p class="mt-3 text-xs leading-5 text-[#888]">Prices and seat availability are checked again when this page loads. Seats are not reserved in this checkout preview.</p>
            </section>

            <div class="grid gap-5">
                <section class="rounded-2xl border border-white/[0.07] bg-[#191919] p-5 sm:p-7" aria-labelledby="customer-details-title">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#ef5552]">Guest checkout</p>
                    <h2 class="mt-2 text-xl font-bold" id="customer-details-title">Your contact details</h2>
                    <p class="mt-2 text-sm leading-6 text-[#999]">Add a name and email address for your order.</p>

                    <form class="mt-6 space-y-4" action="checkout.php" method="post">
                        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                        <input type="hidden" name="action" value="save-details">
                        <label class="block text-sm font-medium text-[#ddd]" for="customer-name">
                            Full name
                            <input class="mt-2 h-12 w-full rounded-xl border border-white/10 bg-[#242424] px-4 text-sm text-white outline-none transition placeholder:text-white/30 focus:border-red-400/60" id="customer-name" name="customer_name" type="text" maxlength="100" autocomplete="name" value="<?= $escape($postedName !== "" ? $postedName : $customerName) ?>" required>
                        </label>
                        <label class="block text-sm font-medium text-[#ddd]" for="customer-email">
                            Email address
                            <input class="mt-2 h-12 w-full rounded-xl border border-white/10 bg-[#242424] px-4 text-sm text-white outline-none transition placeholder:text-white/30 focus:border-red-400/60" id="customer-email" name="customer_email" type="email" maxlength="254" autocomplete="email" value="<?= $escape($postedEmail !== "" ? $postedEmail : $customerEmail) ?>" required>
                        </label>
                        <button class="min-h-12 w-full rounded-xl bg-accent px-5 text-sm font-extrabold text-white transition hover:bg-accent-dark focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-red-300" type="submit">
                            <?= $customerName !== "" ? "Update details" : "Save contact details" ?>
                        </button>
                    </form>
                </section>

                <section class="rounded-2xl border border-white/[0.07] bg-[#191919] p-5 sm:p-6" aria-labelledby="payment-title">
                    <div class="flex items-center gap-3">
                        <span class="grid size-10 place-items-center rounded-xl bg-white/[0.05] text-[#bbb]" aria-hidden="true">⌑</span>
                        <div>
                            <h2 class="text-sm font-bold" id="payment-title">Payment</h2>
                            <p class="mt-1 text-xs text-[#999]">Secure payment setup coming next</p>
                        </div>
                    </div>
                    <p class="mt-4 text-sm leading-6 text-[#999]">Stripe test payments are not connected yet. This preview does not collect card details, reserve seats, or charge you.</p>
                </section>
            </div>
        </div>
    <?php else: ?>
        <a class="inline-flex min-h-12 items-center rounded-xl bg-accent px-5 text-sm font-bold text-white transition hover:bg-accent-dark" href="book-tickets.php">Return to seat selection</a>
    <?php endif; ?>
</main>

<?php include __DIR__ . "/footer.php"; ?>
