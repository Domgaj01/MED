<?php
require_once __DIR__ . "/parts/session.php";
require_once __DIR__ . "/parts/db.php";

confirm_logged_in();

$userId = (int) $_SESSION["user_id"];

$stmt = $conn->prepare(
    "SELECT user_id, username, email, role, is_active, created_at
     FROM users
     WHERE user_id = ?
     LIMIT 1"
);

$stmt->bind_param("i", $userId);
$stmt->execute();

$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user || (int) $user["is_active"] !== 1) {
    $_SESSION = [];
    session_destroy();
    redirect_to("login.php");
}

$username = (string) $user["username"];
$email = is_string($user["email"]) ? $user["email"] : "";
$memberSince = date("d M Y", strtotime($user["created_at"]));

$bookings = [];
$bookingsError = false;

$sql = "
    SELECT
        b.booking_id,
        b.booking_status,
        b.booking_date,
        b.total_amount,
        b.confirmed_at,
        b.cancelled_at,
        s.start_time,
        s.end_time,
        COALESCE(m.movie_title, 'Mystery Cinema') AS movie_title,
        h.hall_name,
        p.payment_status,
        p.payment_method,
        p.currency,
        p.paid_at,
        COUNT(bs.booking_seat_id) AS seat_count,
        GROUP_CONCAT(
            CONCAT(seat.row_number, seat.seat_number, ' (', tt.ticket_type_name, ')')
            ORDER BY seat.row_number, seat.seat_number
            SEPARATOR ', '
        ) AS booked_seats
    FROM bookings AS b
    INNER JOIN screenings AS s
        ON s.screening_id = b.screening_id
    LEFT JOIN MOVIES AS m
        ON m.movie_id = s.movie_id
    INNER JOIN halls AS h
        ON h.hall_id = s.hall_id
    LEFT JOIN booking_seats AS bs
        ON bs.booking_id = b.booking_id
       AND bs.screening_id = b.screening_id
    LEFT JOIN seats AS seat
        ON seat.seat_id = bs.seat_id
       AND seat.hall_id = bs.hall_id
    LEFT JOIN ticket_types AS tt
        ON tt.ticket_type_id = bs.ticket_type_id
    LEFT JOIN payments AS p
        ON p.payment_id = (
            SELECT MAX(p2.payment_id)
            FROM payments AS p2
            WHERE p2.booking_id = b.booking_id
        )
    WHERE b.customer_id = ?
    GROUP BY
        b.booking_id,
        b.booking_status,
        b.booking_date,
        b.total_amount,
        b.confirmed_at,
        b.cancelled_at,
        s.start_time,
        s.end_time,
        COALESCE(m.movie_title, 'Mystery Cinema'),
        h.hall_name,
        p.payment_status,
        p.payment_method,
        p.currency,
        p.paid_at
    ORDER BY b.booking_date DESC
";

$stmt = $conn->prepare($sql);

if ($stmt) {
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($booking = $result->fetch_assoc()) {
        $bookings[] = $booking;
    }

    $stmt->close();
} else {
    error_log("Profile bookings query failed: " . $conn->error);
    $bookingsError = true;
}
?>
<?php include __DIR__ . "/header.php"; ?>

<main class="mx-auto min-h-[650px] max-w-6xl px-6 py-12">
    <div class="mb-10">
        <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#ef5555]">
            Your account
        </p>
        <h1 class="mt-3 text-3xl font-bold sm:text-4xl">My Profile</h1>
        <p class="mt-3 text-sm text-white/50">
            Manage your Mystery Cinema account.
        </p>
    </div>

    <section class="rounded-2xl border border-white/10 bg-white/[0.03] p-6">
        <div class="flex items-center gap-4">
            <div class="flex h-14 w-14 items-center justify-center rounded-full bg-[#b90504]/20 text-xl font-bold text-red-200">
                <?= htmlspecialchars(strtoupper(mb_substr($username, 0, 1, "UTF-8")), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>
            </div>

            <div>
                <h2 class="text-xl font-bold"><?= htmlspecialchars($username, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></h2>
                <p class="text-sm text-white/50">Customer account</p>
            </div>
        </div>

        <div class="mt-8 grid gap-5 border-t border-white/10 pt-6 sm:grid-cols-2">
            <div>
                <p class="text-xs uppercase tracking-wide text-white/40">
                    Username
                </p>
                <p class="mt-2 font-medium"><?= htmlspecialchars($username, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></p>
            </div>

            <div>
                <p class="text-xs uppercase tracking-wide text-white/40">
                    Member since
                </p>
                <p class="mt-2 font-medium">
                    <?= htmlspecialchars($memberSince, ENT_QUOTES, "UTF-8") ?>
                </p>
            </div>

            <div>
                <p class="text-xs uppercase tracking-wide text-white/40">
                    Email address
                </p>
                <p class="mt-2 font-medium">
                    <?= htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>
                </p>
            </div>

            <div>
                <p class="text-xs uppercase tracking-wide text-white/40">
                    Account status
                </p>
                <p class="mt-2 font-medium text-emerald-300">Active</p>
            </div>
        </div>
    </section>

    <div class="mt-6 flex flex-wrap gap-4">
    <a href="edit_profile.php"
       class="inline-flex items-center rounded-xl bg-[#b90504] px-6 py-3 text-sm font-bold text-white transition hover:bg-[#d20b09]">
        Edit My Profile
    </a>

    <a href="delete_profile.php"
       class="inline-flex items-center rounded-xl border border-red-500/40 px-6 py-3 text-sm font-bold text-red-300 transition hover:bg-red-500/10">
        Delete My Profile
    </a>
</div>

    <section id="bookings" class="mt-10">
    <h2 class="text-xl font-bold">My Bookings</h2>

    <?php if ($bookingsError): ?>
        <p class="mt-3 text-sm text-red-300">
            Bookings are temporarily unavailable. Please try again later.
        </p>

    <?php elseif (empty($bookings)): ?>
        <div class="mt-4 rounded-2xl border border-white/10 bg-white/[0.03] p-6">
            <p class="font-medium">You don't have any bookings yet.</p>
            <p class="mt-2 text-sm text-white/50">
                Your cinema bookings will appear here after you make a reservation.
            </p>
            <a href="book-tickets.php"
               class="mt-4 inline-flex rounded-xl bg-[#b90504] px-5 py-3 text-sm font-bold text-white hover:bg-[#d20b09]">
                Browse screenings
            </a>
        </div>

    <?php else: ?>
        <div class="mt-4 space-y-4">
            <?php foreach ($bookings as $booking): ?>
                <article class="rounded-2xl border border-white/10 bg-white/[0.03] p-6">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="text-lg font-bold">
                                <?= htmlspecialchars($booking["movie_title"] ?? "Movie", ENT_QUOTES, "UTF-8") ?>
                            </h3>
                            <p class="mt-1 text-sm text-white/50">
                                Booking #<?= (int) $booking["booking_id"] ?>
                            </p>
                        </div>

                        <span class="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold">
                            <?= htmlspecialchars(ucfirst($booking["booking_status"]), ENT_QUOTES, "UTF-8") ?>
                        </span>
                    </div>

                    <div class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <p class="text-white/40">Cinema hall</p>
                            <p class="mt-1 font-medium">
                                <?= htmlspecialchars($booking["hall_name"], ENT_QUOTES, "UTF-8") ?>
                            </p>
                        </div>

                        <div>
                            <p class="text-white/40">Screening date</p>
                            <p class="mt-1 font-medium">
                                <?= htmlspecialchars(date("d M Y, H:i", strtotime($booking["start_time"])), ENT_QUOTES, "UTF-8") ?>
                            </p>
                        </div>

                        <div>
                            <p class="text-white/40">Seats</p>
                            <p class="mt-1 font-medium">
                                <?= htmlspecialchars($booking["booked_seats"] ?: "Not available", ENT_QUOTES, "UTF-8") ?>
                            </p>
                        </div>

                        <div>
                            <p class="text-white/40">Total amount</p>
                            <p class="mt-1 font-medium">
                            <?= number_format((float) $booking["total_amount"], 2, ",", " ") ?>
                            <?= htmlspecialchars($booking["currency"] ?? "DKK", ENT_QUOTES, "UTF-8") ?>
                            </p>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section id="payments" class="mt-8">
    <h2 class="text-xl font-bold">My Payments</h2>

    <p class="mt-2 text-sm text-white/50">
        Payment information is displayed based on the status of your bookings.
    </p>

    <?php if ($bookingsError): ?>
        <p class="mt-3 text-sm text-red-300">
            Payment information is temporarily unavailable.
        </p>

    <?php elseif (empty($bookings)): ?>
        <div class="mt-4 rounded-2xl border border-white/10 bg-white/[0.03] p-6">
            <p class="font-medium">No payment records yet.</p>
            <p class="mt-2 text-sm text-white/50">
                Your booking amounts and payment statuses will appear here.
            </p>
        </div>

    <?php else: ?>
        <div class="mt-4 space-y-3">
            <?php foreach ($bookings as $booking): ?>
                <?php
                    $paymentStatus = match ($booking["payment_status"] ?? null) {
                        "paid" => "Paid",
                        "pending" => "Pending",
                        "failed" => "Failed",
                        "refunded" => "Refunded",
                        default => "No payment record"
                    };
                ?>

                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-white/10 bg-white/[0.03] p-5">
                    <div>
                        <p class="font-semibold">
                            Booking #<?= (int) $booking["booking_id"] ?>
                        </p>
                        <p class="mt-1 text-sm text-white/50">
                            <?= htmlspecialchars($booking["movie_title"], ENT_QUOTES, "UTF-8") ?>
                        </p>
                        <p class="mt-1 text-sm text-white/50">
                            <?= htmlspecialchars(date("d M Y", strtotime($booking["booking_date"])), ENT_QUOTES, "UTF-8") ?>
                        </p>
                    </div>

                    <div class="text-right">
                        <p class="font-semibold">
                        <?= number_format((float) $booking["total_amount"], 2, ",", " ") ?>
                        <?= htmlspecialchars($booking["currency"] ?? "DKK", ENT_QUOTES, "UTF-8") ?>
                        </p>
                        <p class="mt-1 text-sm text-white/60">
    <?= htmlspecialchars($paymentStatus, ENT_QUOTES, "UTF-8") ?>
</p>

<?php if (($booking["payment_status"] ?? null) === "paid"): ?>
    <a href="invoice.php?booking_id=<?= (int) $booking["booking_id"] ?>"
       class="mt-3 inline-flex rounded-lg bg-[#b90504] px-4 py-2 text-sm font-bold text-white hover:bg-[#d20b09]">
        View Invoice
    </a>
<?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
</main>

<?php include __DIR__ . "/footer.php"; ?>
