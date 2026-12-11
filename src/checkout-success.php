<?php
require_once __DIR__ . "/parts/session.php";
require_once __DIR__ . "/parts/db.php";
require_once __DIR__ . "/classes/BookingPaymentManager.php";
require_once __DIR__ . "/classes/StripeCheckoutClient.php";

$escape = static function (string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
};

$checkoutContext = $_SESSION["stripe_checkout"] ?? null;
$sessionIdInput = $_GET["session_id"] ?? null;
$booking = null;
$seats = [];
$pageError = "";
$stripeSecretKey = getenv("STRIPE_SECRET_KEY");
$stripeStatusCheckAvailable = is_string($stripeSecretKey)
    && (strpos($stripeSecretKey, "sk_test_") === 0 || strpos($stripeSecretKey, "rk_test_") === 0);
$autoCheckAttempt = filter_var($_GET["check"] ?? "0", FILTER_VALIDATE_INT);
if ($autoCheckAttempt === false || $autoCheckAttempt < 0) {
    $autoCheckAttempt = 0;
}
$autoCheckAttempt = min($autoCheckAttempt, 12);

// Set in checkout.php when the payment was started from Mystery Cinema.
$isMystery = is_array($checkoutContext)
    && ($checkoutContext["is_mystery"] ?? false) === true;
$backToScreeningsUrl = $isMystery ? "mystery.php" : "book-tickets.php";

if (
    !is_array($checkoutContext)
    || !is_string($checkoutContext["session_id"] ?? null)
    || !is_string($sessionIdInput)
    || !hash_equals($checkoutContext["session_id"], $sessionIdInput)
    || !is_int($checkoutContext["booking_id"] ?? null)
) {
    $pageError = "We couldn't find this checkout in your current session.";
} else {
    $bookingId = $checkoutContext["booking_id"];
    $statement = $conn->prepare(
        "SELECT booking.booking_id, booking.booking_status, booking.total_amount,
                booking.guest_name, screening.start_time, movie.movie_title, hall.hall_name
         FROM bookings AS booking
         INNER JOIN screenings AS screening ON screening.screening_id = booking.screening_id
         INNER JOIN MOVIES AS movie ON movie.movie_id = screening.movie_id
         INNER JOIN halls AS hall ON hall.hall_id = screening.hall_id
         WHERE booking.booking_id = ?
           AND booking.stripe_checkout_session_id = ?
         LIMIT 1"
    );
    $statement->bind_param("is", $bookingId, $sessionIdInput);
    $statement->execute();
    $booking = $statement->get_result()->fetch_assoc() ?: null;
    $statement->close();

    if ($booking) {
        if ($booking["booking_status"] === "pending") {
            if ($stripeStatusCheckAvailable) {
                try {
                    $stripe = new StripeCheckoutClient($stripeSecretKey);
                    $stripeSession = $stripe->retrieveCheckoutSession($sessionIdInput);
                    if (($stripeSession["id"] ?? null) !== $sessionIdInput) {
                        throw new UnexpectedValueException("The retrieved Stripe session does not match this checkout.");
                    }

                    if (($stripeSession["status"] ?? null) === "complete") {
                        (new BookingPaymentManager($conn))->processCheckoutEvent(
                            $stripeSession,
                            "checkout.session.completed"
                        );
                    } elseif (($stripeSession["status"] ?? null) === "expired") {
                        (new BookingPaymentManager($conn))->processCheckoutEvent(
                            $stripeSession,
                            "checkout.session.expired"
                        );
                    }

                    $statusStatement = $conn->prepare(
                        "SELECT booking_status FROM bookings WHERE booking_id = ? LIMIT 1"
                    );
                    $statusStatement->bind_param("i", $bookingId);
                    $statusStatement->execute();
                    $updatedBooking = $statusStatement->get_result()->fetch_assoc();
                    $statusStatement->close();
                    if ($updatedBooking) {
                        $booking["booking_status"] = (string) $updatedBooking["booking_status"];
                    }
                } catch (Throwable $exception) {
                    error_log("Stripe checkout status could not be reconciled: " . $exception->getMessage());
                }
            }
        }

        $seatStatement = $conn->prepare(
            "SELECT seat.`row_number`, seat.seat_number
             FROM booking_seats AS booked_seat
             INNER JOIN seats AS seat ON seat.seat_id = booked_seat.seat_id
             WHERE booked_seat.booking_id = ?
             ORDER BY seat.`row_number`, seat.seat_number"
        );
        $seatStatement->bind_param("i", $bookingId);
        $seatStatement->execute();
        $seats = $seatStatement->get_result()->fetch_all(MYSQLI_ASSOC);
        $seatStatement->close();
    } else {
        $pageError = "We couldn't find the booking for this checkout session.";
    }
}

// After a confirmed mystery booking, reset the whole Mystery Cinema flow
// so the customer has to pick genres, films and create a new match again.
// (The Stripe session data is kept, so refreshing this page still works.)
if ($booking && $isMystery && $booking["booking_status"] === "confirmed") {
    unset(
        $_SESSION["mystery_genre_ids"],
        $_SESSION["mystery_genre_names"],
        $_SESSION["mystery_movie_ids"],
        $_SESSION["mystery_match_movie_id"]
    );
}

// Mystery bookings never show the real title.
if ($booking) {
    $displayMovieTitle = $isMystery
        ? "Mystery Movie"
        : (string) $booking["movie_title"];
}
?>
<?php include __DIR__ . "/header.php"; ?>

<main class="mx-auto min-h-[650px] w-[min(100%-2rem,760px)] py-12 sm:w-[min(100%-3rem,760px)] sm:py-16">
    <?php if ($pageError !== ""): ?>
        <section class="rounded-2xl border border-red-400/20 bg-red-950/30 p-6 sm:p-8" role="alert">
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-red-200">Checkout</p>
            <h1 class="mt-3 text-2xl font-extrabold">We couldn't verify this payment</h1>
            <p class="mt-3 text-sm leading-6 text-red-100/80"><?= $escape($pageError) ?></p>
            <a class="mt-6 inline-flex min-h-11 items-center rounded-xl bg-accent px-5 text-sm font-bold text-white" href="<?= $escape($backToScreeningsUrl) ?>"><?= $isMystery ? "Back to Mystery Cinema" : "Back to screenings" ?></a>
        </section>
    <?php elseif ($booking["booking_status"] === "confirmed"): ?>
        <section class="rounded-2xl border border-emerald-400/20 bg-[#191919] p-6 sm:p-8">
            <span class="grid size-12 place-items-center rounded-full bg-emerald-400/10 text-2xl text-emerald-300" aria-hidden="true">✓</span>
            <p class="mt-6 text-xs font-bold uppercase tracking-[0.16em] text-emerald-300">Payment confirmed</p>
            <h1 class="mt-2 text-3xl font-extrabold">You're going to the movies.</h1>
            <p class="mt-3 text-sm leading-6 text-[#aaa]">
                Thanks<?= $booking["guest_name"] !== null ? ", " . $escape((string) $booking["guest_name"]) : "" ?>.
                Your booking is confirmed. Your booking number is <strong class="text-white">#<?= (int) $booking["booking_id"] ?></strong>.
            </p>
            <div class="mt-7 rounded-xl border border-white/10 bg-white/[0.03] p-5">
                <?php if ($isMystery): ?>
                    <div class="flex items-center gap-4">
                        <div class="flex aspect-[2/3] w-14 shrink-0 items-center justify-center rounded-lg border border-[#292929] bg-[#222]">
                            <span class="text-2xl font-bold text-red-800" aria-hidden="true">?</span>
                        </div>
                        <div>
                            <h2 class="text-lg font-bold"><?= $escape($displayMovieTitle) ?></h2>
                            <p class="mt-1 text-sm text-[#aaa]">Revealed at screening</p>
                        </div>
                    </div>
                <?php else: ?>
                    <h2 class="text-lg font-bold"><?= $escape($displayMovieTitle) ?></h2>
                <?php endif; ?>
                <p class="mt-2 text-sm text-[#aaa]">
                    <?= $escape(date("l, j F Y · H:i", strtotime($booking["start_time"]))) ?>
                    <span class="px-1 text-white/30">·</span>
                    <?= $escape((string) $booking["hall_name"]) ?>
                </p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <?php foreach ($seats as $seat): ?>
                        <span class="rounded-lg border border-white/10 px-3 py-1.5 text-sm font-semibold">
                            <?= $escape((string) $seat["row_number"] . (int) $seat["seat_number"]) ?>
                        </span>
                    <?php endforeach; ?>
                </div>
                <p class="mt-5 border-t border-white/10 pt-4 text-sm">
                    Total paid <strong class="float-right"><?= number_format((float) $booking["total_amount"], 2, ",", ".") ?> DKK</strong>
                </p>
            </div>
            <a class="mt-7 inline-flex min-h-12 items-center rounded-xl bg-accent px-5 text-sm font-bold text-white transition hover:bg-accent-dark" href="index.php">Back to home</a>
        </section>
    <?php elseif ($booking["booking_status"] === "pending"): ?>
        <section class="rounded-2xl border border-white/10 bg-[#191919] p-6 sm:p-8" role="status" aria-live="polite">
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#ef5552]">Payment processing</p>
            <h1 class="mt-3 text-2xl font-extrabold">We're confirming your booking.</h1>
            <p class="mt-3 text-sm leading-6 text-[#aaa]">We haven't confirmed the payment yet. Do not pay again.</p>
            <?php if ($stripeStatusCheckAvailable && $autoCheckAttempt < 12): ?>
                <p class="mt-2 text-sm leading-6 text-[#aaa]">Keep this page open; we'll check again automatically every 10 seconds for up to 2 minutes.</p>
                <script>
                    window.setTimeout(() => {
                        const nextCheck = new URL(window.location.href);
                        nextCheck.searchParams.set("check", "<?= $autoCheckAttempt + 1 ?>");
                        window.location.replace(nextCheck.href);
                    }, 10000);
                </script>
            <?php else: ?>
                <p class="mt-2 text-sm leading-6 text-[#aaa]">We still couldn't confirm the payment. Contact the cinema with booking number #<?= (int) $booking["booking_id"] ?> before trying to book again.</p>
                <a class="mt-5 inline-flex min-h-11 items-center rounded-xl bg-accent px-5 text-sm font-bold text-white" href="about.php#contact">Contact the cinema</a>
            <?php endif; ?>
            <a class="mt-6 inline-flex min-h-11 items-center rounded-xl border border-white/15 px-5 text-sm font-bold text-white" href="<?= $escape("checkout-success.php?session_id=" . rawurlencode($sessionIdInput)) ?>">Check status now</a>
        </section>
    <?php else: ?>
        <section class="rounded-2xl border border-white/10 bg-[#191919] p-6 sm:p-8">
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#ef5552]">Payment not completed</p>
            <h1 class="mt-3 text-2xl font-extrabold">This booking was not confirmed.</h1>
            <p class="mt-3 text-sm leading-6 text-[#aaa]">No tickets were issued. You can return to the screenings and try again.</p>
            <a class="mt-6 inline-flex min-h-11 items-center rounded-xl bg-accent px-5 text-sm font-bold text-white" href="<?= $escape($backToScreeningsUrl) ?>"><?= $isMystery ? "Back to Mystery Cinema" : "Back to screenings" ?></a>
        </section>
    <?php endif; ?>
</main>

<?php include __DIR__ . "/footer.php"; ?>