<?php
require_once __DIR__ . "/parts/admin_auth.php";
require_once __DIR__ . "/parts/db.php";
require_once __DIR__ . "/classes/AdminPageController.php";
require_once __DIR__ . "/classes/BookingsAdminController.php";

$page = new BookingsAdminController($conn);
$error = $page->error;
$bookings = $page->bookings;
?>
<?php include __DIR__ . "/header.php"; ?>

<main class="mx-auto min-h-[650px] max-w-6xl px-6 py-12">
    <h1 class="text-3xl font-bold">Booking overview</h1>
    <p class="mt-2 text-sm text-white/60">Review customer bookings, screenings, seats, and payment status.</p>

    <?php if ($error !== ""): ?>
        <p class="mt-6 rounded-xl border border-red-400/20 bg-red-400/10 p-4 text-sm text-red-100" role="alert">
            <?= AdminPageController::escape($error) ?>
        </p>
    <?php endif; ?>

    <section class="mt-8" aria-labelledby="bookings-list-title">
        <h2 class="text-xl font-bold" id="bookings-list-title">Recent bookings</h2>
        <?php if ($error === "" && $bookings === []): ?>
            <p class="mt-4 rounded-xl border border-white/10 p-5 text-sm text-white/60">No bookings are in the database yet.</p>
        <?php elseif ($bookings !== []): ?>
            <div class="mt-4 overflow-x-auto rounded-xl border border-white/10">
                <table class="w-full min-w-[1100px] text-left text-sm">
                    <thead class="bg-white/[0.04] text-xs uppercase tracking-wide text-white/60">
                        <tr>
                            <th class="px-4 py-3 font-semibold" scope="col">Booking</th>
                            <th class="px-4 py-3 font-semibold" scope="col">Customer</th>
                            <th class="px-4 py-3 font-semibold" scope="col">Movie and showtime</th>
                            <th class="px-4 py-3 font-semibold" scope="col">Hall</th>
                            <th class="px-4 py-3 font-semibold" scope="col">Seats and tickets</th>
                            <th class="px-4 py-3 font-semibold" scope="col">Total</th>
                            <th class="px-4 py-3 font-semibold" scope="col">Status</th>
                            <th class="px-4 py-3 font-semibold" scope="col">Booked at</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/10">
                        <?php foreach ($bookings as $booking): ?>
                            <?php
                            $status = (string) $booking["booking_status"];
                            $statusClass = in_array($status, ["confirmed", "completed"], true)
                                ? "bg-emerald-400/10 text-emerald-200"
                                : ($status === "pending" ? "bg-amber-400/10 text-amber-200" : "bg-white/10 text-white/70");
                            ?>
                            <tr>
                                <td class="whitespace-nowrap px-4 py-4 font-medium">#<?= (int) $booking["booking_id"] ?></td>
                                <td class="px-4 py-4">
                                    <div class="font-medium"><?= AdminPageController::escape((string) $booking["customer_name"]) ?></div>
                                    <?php if (!empty($booking["guest_email"])): ?>
                                        <div class="mt-1 text-xs text-white/55"><?= AdminPageController::escape((string) $booking["guest_email"]) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-4">
                                    <div class="font-medium"><?= AdminPageController::escape((string) ($booking["movie_title"] ?? "Movie unavailable")) ?></div>
                                    <div class="mt-1 whitespace-nowrap text-xs text-white/55">
                                        <?= AdminPageController::escape(date("d M Y, H:i", strtotime((string) $booking["start_time"]))) ?>
                                        – <?= AdminPageController::escape(date("H:i", strtotime((string) $booking["end_time"]))) ?>
                                    </div>
                                </td>
                                <td class="px-4 py-4"><?= AdminPageController::escape((string) $booking["hall_name"]) ?></td>
                                <td class="px-4 py-4">
                                    <div><?= AdminPageController::escape((string) ($booking["booked_seats"] ?? "No seats")) ?></div>
                                    <div class="mt-1 text-xs text-white/55"><?= (int) $booking["seat_count"] ?> seat(s)</div>
                                </td>
                                <td class="whitespace-nowrap px-4 py-4"><?= AdminPageController::escape(number_format((float) $booking["total_amount"], 2)) ?></td>
                                <td class="px-4 py-4">
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold <?= $statusClass ?>">
                                        <?= AdminPageController::escape(ucfirst($status)) ?>
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-4 text-white/70">
                                    <?= AdminPageController::escape(date("d M Y, H:i", strtotime((string) $booking["booking_date"]))) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-white/50">Showing the latest 100 bookings.</p>
        <?php endif; ?>
    </section>
</main>

<?php include __DIR__ . "/footer.php"; ?>
