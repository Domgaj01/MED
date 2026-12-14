
<?php
require_once __DIR__ . "/parts/session.php";
require_once __DIR__ . "/parts/db.php";
require_once __DIR__ . "/parts/admin_access.php";

confirm_logged_in();

$userId = (int) $_SESSION["user_id"];
$isAdmin = current_user_is_admin($conn);

$bookingId = filter_input(INPUT_GET, "booking_id", FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId < 1) {
    http_response_code(400);
    exit("Invalid booking ID.");
}


$sql = "
    SELECT
        b.booking_id,
        b.booking_date,
        b.total_amount,
        b.booking_status,
        b.confirmed_at,
        u.username,
        p.payment_id,
        p.amount,
        p.currency,
        p.payment_method,
        p.payment_status,
        p.transaction_reference,
        p.created_at,
        p.paid_at,
        s.start_time,
        s.end_time,
        m.movie_title,
        h.hall_name
    FROM bookings AS b
    INNER JOIN users AS u
        ON u.user_id = b.customer_id
    INNER JOIN screenings AS s
        ON s.screening_id = b.screening_id
    LEFT JOIN MOVIES AS m
        ON m.movie_id = s.movie_id
    INNER JOIN halls AS h
        ON h.hall_id = s.hall_id
    INNER JOIN payments AS p
        ON p.booking_id = b.booking_id
    WHERE b.booking_id = ?
    AND (? = 1 OR b.customer_id = ?)
    AND b.booking_status = 'confirmed'
      AND p.payment_status = 'paid'
    ORDER BY p.paid_at DESC, p.payment_id DESC
    LIMIT 1
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    error_log("Invoice query failed: " . $conn->error);
    http_response_code(500);
    exit("Invoice is temporarily unavailable.");
}

$stmt->bind_param("iii", $bookingId, $isAdmin, $userId);
$stmt->execute();

$invoice = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$invoice) {
    http_response_code(404);
    exit("No paid booking was found for this invoice.");
}

$currency = $invoice["currency"] ?: "DKK";
$invoiceNumber = "MC-" . str_pad((string) $invoice["booking_id"], 6, "0", STR_PAD_LEFT);

function invoice_escape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}
?>

<?php include __DIR__ . "/header.php"; ?>

<main class="mx-auto min-h-[650px] max-w-4xl px-6 py-12">

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4 print:hidden">
        <a href="<?= $isAdmin ? 'manage_bookings.php' : 'profile.php#payments' ?>"
        class="text-sm text-white/60 hover:text-white">
        &larr; <?= $isAdmin ? 'Back to Booking Overview' : 'Back to My Payments' ?>
            </a>

        <button onclick="window.print()"
                class="rounded-xl bg-[#b90504] px-6 py-3 text-sm font-bold text-white hover:bg-[#d20b09]">
            Print / Save as PDF
        </button>
    </div>

    <article class="rounded-2xl border border-white/10 bg-white p-8 text-gray-900 shadow-xl sm:p-12">

        <div class="flex flex-wrap justify-between gap-6 border-b border-gray-200 pb-8">
            <div>
                <h1 class="text-3xl font-bold">INVOICE</h1>
                <p class="mt-2 text-sm text-gray-500">
                    Mystery Cinema
                </p>
            </div>

            <div class="text-right">
                <p class="font-bold"><?= invoice_escape($invoiceNumber) ?></p>
                <p class="mt-2 text-sm text-gray-500">
                    <?= invoice_escape(date("d M Y", strtotime($invoice["paid_at"]))) ?>
                </p>
            </div>
        </div>

        <div class="grid gap-8 border-b border-gray-200 py-8 sm:grid-cols-2">
            <div>
                <p class="mb-2 text-xs font-bold uppercase tracking-wider text-gray-400">
                    Billed to
                </p>
                <p class="font-semibold">
                    <?= invoice_escape($invoice["username"]) ?>
                </p>
            </div>

            <div>
                <p class="mb-2 text-xs font-bold uppercase tracking-wider text-gray-400">
                    Payment details
                </p>
                <p>Booking #<?= (int) $invoice["booking_id"] ?></p>
                <p>Method: <?= invoice_escape($invoice["payment_method"]) ?></p>
                <p>Reference: <?= invoice_escape($invoice["transaction_reference"] ?: "N/A") ?></p>
            </div>
        </div>

        <div class="py-8">
            <h2 class="mb-4 text-lg font-bold">Booking details</h2>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-gray-500">
                        <tr>
                            <th class="py-3">Description</th>
                            <th class="py-3 text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="border-b border-gray-100">
                            <td class="py-4">
                                <p class="font-semibold">
                                    <?= invoice_escape($invoice["movie_title"] ?: "Mystery Cinema screening") ?>
                                </p>
                                <p class="mt-1 text-gray-500">
                                    <?= invoice_escape($invoice["hall_name"]) ?>
                                </p>
                                <p class="mt-1 text-gray-500">
                                    <?= invoice_escape(date("d M Y, H:i", strtotime($invoice["start_time"]))) ?>
                                </p>
                            </td>
                            <td class="py-4 text-right font-medium">
                                <?= number_format((float) $invoice["amount"], 2, ",", " ") ?>
                                <?= invoice_escape($currency) ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="ml-auto max-w-xs border-t border-gray-200 pt-5">
            <div class="flex justify-between text-lg font-bold">
                <span>Total paid</span>
                <span>
                    <?= number_format((float) $invoice["amount"], 2, ",", " ") ?>
                    <?= invoice_escape($currency) ?>
                </span>
            </div>

            <p class="mt-3 text-right text-sm font-semibold text-green-700">
                Payment status: PAID
            </p>
        </div>

        <div class="mt-12 border-t border-gray-200 pt-6 text-center text-xs text-gray-400">
            Thank you for choosing Mystery Cinema.
        </div>

    </article>
</main>

<style>
@media print {
    body {
        background: white !important;
    }

    header, footer {
        display: none !important;
    }

    main {
        max-width: none !important;
        padding: 0 !important;
    }

    article {
        border: none !important;
        box-shadow: none !important;
    }
}
</style>

<?php include __DIR__ . "/footer.php"; ?>