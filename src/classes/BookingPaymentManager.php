<?php

class BookingSeatUnavailableException extends RuntimeException
{
}

class BookingPaymentManager
{
    private mysqli $connection;

    public function __construct(mysqli $connection)
    {
        $this->connection = $connection;
    }

    public function createPendingBooking(
        int $screeningId,
        int $hallId,
        array $ticketQuantities,
        array $seatIds,
        string $customerName,
        string $customerEmail,
        string $movieTitle,
        int $customerId
    ): array {
        if ($customerId < 1) {
            throw new InvalidArgumentException("A signed-in customer is required to create a booking.");
        }

        if ($ticketQuantities === [] || $seatIds === [] || count($seatIds) > 12) {
            throw new InvalidArgumentException("The checkout selection is empty or too large.");
        }

        $ticketTypes = [];
        $ticketAssignments = [];
        $totalCents = 0;
        foreach ($ticketQuantities as $ticketTypeId => $quantity) {
            $ticketTypeId = filter_var($ticketTypeId, FILTER_VALIDATE_INT);
            $quantity = filter_var($quantity, FILTER_VALIDATE_INT);
            if ($ticketTypeId === false || $ticketTypeId < 1 || $quantity === false || $quantity < 1 || $quantity > 12) {
                throw new InvalidArgumentException("The checkout ticket selection is invalid.");
            }

            $statement = $this->connection->prepare(
                "SELECT tt.ticket_type_name, stp.ticket_price
                 FROM screening_ticket_prices AS stp
                 INNER JOIN ticket_types AS tt ON tt.ticket_type_id = stp.ticket_type_id
                 WHERE stp.screening_id = ? AND stp.ticket_type_id = ?
                 LIMIT 1"
            );
            $statement->bind_param("ii", $screeningId, $ticketTypeId);
            $statement->execute();
            $ticketType = $statement->get_result()->fetch_assoc();
            $statement->close();
            if (!$ticketType) {
                throw new InvalidArgumentException("A selected ticket type is no longer available.");
            }

            $unitAmount = self::amountToCents((string) $ticketType["ticket_price"]);
            $ticketTypes[$ticketTypeId] = [
                "name" => (string) $ticketType["ticket_type_name"],
                "unit_amount" => $unitAmount,
                "quantity" => $quantity,
            ];
            $totalCents += $unitAmount * $quantity;
            for ($index = 0; $index < $quantity; $index++) {
                $ticketAssignments[] = $ticketTypeId;
            }
        }

        if ($totalCents < 1 || count($ticketAssignments) !== count($seatIds)) {
            throw new InvalidArgumentException("Choose one seat for each ticket.");
        }

        $normalizedSeatIds = [];
        foreach ($seatIds as $seatId) {
            $seatId = filter_var($seatId, FILTER_VALIDATE_INT);
            if ($seatId === false || $seatId < 1 || in_array($seatId, $normalizedSeatIds, true)) {
                throw new InvalidArgumentException("The checkout seat selection is invalid.");
            }
            $normalizedSeatIds[] = $seatId;
        }

        $amount = intdiv($totalCents, 100) . "." . str_pad((string) ($totalCents % 100), 2, "0", STR_PAD_LEFT);
        $this->connection->begin_transaction();
        try {
            $screeningStatement = $this->connection->prepare(
                "SELECT screening_id
                 FROM screenings
                 WHERE screening_id = ?
                   AND hall_id = ?
                   AND status = 'scheduled'
                   AND start_time >= CURRENT_TIMESTAMP
                 FOR UPDATE"
            );
            $screeningStatement->bind_param("ii", $screeningId, $hallId);
            $screeningStatement->execute();
            $screeningExists = $screeningStatement->get_result()->fetch_assoc() !== null;
            $screeningStatement->close();
            if (!$screeningExists) {
                throw new BookingSeatUnavailableException("That screening is no longer available.");
            }

            foreach ($normalizedSeatIds as $seatId) {
                $seatStatement = $this->connection->prepare(
                    "SELECT seat_id FROM seats
                     WHERE seat_id = ? AND hall_id = ? AND is_active = 1
                     FOR UPDATE"
                );
                $seatStatement->bind_param("ii", $seatId, $hallId);
                $seatStatement->execute();
                $seatExists = $seatStatement->get_result()->fetch_assoc() !== null;
                $seatStatement->close();
                if (!$seatExists) {
                    throw new BookingSeatUnavailableException("One or more selected seats are no longer available.");
                }

                $staleReservation = $this->connection->prepare(
                    "SELECT booking_id
                     FROM active_seat_reservations
                     WHERE screening_id = ?
                       AND seat_id = ?
                       AND expires_at IS NOT NULL
                       AND expires_at <= CURRENT_TIMESTAMP
                     FOR UPDATE"
                );
                $staleReservation->bind_param("ii", $screeningId, $seatId);
                $staleReservation->execute();
                $staleBooking = $staleReservation->get_result()->fetch_assoc();
                $staleReservation->close();
                if ($staleBooking) {
                    $staleBookingId = (int) $staleBooking["booking_id"];
                    $cancelStatement = $this->connection->prepare(
                        "UPDATE bookings SET booking_status = 'cancelled'
                         WHERE booking_id = ? AND booking_status = 'pending'"
                    );
                    $cancelStatement->bind_param("i", $staleBookingId);
                    $cancelStatement->execute();
                    $cancelStatement->close();

                    $deleteSeats = $this->connection->prepare("DELETE FROM booking_seats WHERE booking_id = ?");
                    $deleteSeats->bind_param("i", $staleBookingId);
                    $deleteSeats->execute();
                    $deleteSeats->close();

                    $deleteReservations = $this->connection->prepare(
                        "DELETE FROM active_seat_reservations WHERE booking_id = ?"
                    );
                    $deleteReservations->bind_param("i", $staleBookingId);
                    $deleteReservations->execute();
                    $deleteReservations->close();
                }

                $reservationStatement = $this->connection->prepare(
                    "SELECT booking_id
                     FROM active_seat_reservations
                     WHERE screening_id = ?
                       AND seat_id = ?
                       AND (expires_at IS NULL OR expires_at > CURRENT_TIMESTAMP)
                     LIMIT 1
                     FOR UPDATE"
                );
                $reservationStatement->bind_param("ii", $screeningId, $seatId);
                $reservationStatement->execute();
                $isReserved = $reservationStatement->get_result()->fetch_assoc() !== null;
                $reservationStatement->close();
                if ($isReserved) {
                    throw new BookingSeatUnavailableException("One or more selected seats are no longer available.");
                }

                $bookedStatement = $this->connection->prepare(
                    "SELECT booked_seat.booking_seat_id
                     FROM booking_seats AS booked_seat
                     INNER JOIN bookings AS booking ON booking.booking_id = booked_seat.booking_id
                     WHERE booked_seat.screening_id = ?
                       AND booked_seat.seat_id = ?
                       AND booking.booking_status IN ('confirmed', 'completed')
                     LIMIT 1
                     FOR UPDATE"
                );
                $bookedStatement->bind_param("ii", $screeningId, $seatId);
                $bookedStatement->execute();
                $isBooked = $bookedStatement->get_result()->fetch_assoc() !== null;
                $bookedStatement->close();
                if ($isBooked) {
                    throw new BookingSeatUnavailableException("One or more selected seats are no longer available.");
                }
            }

            $bookingStatement = $this->connection->prepare(
                "INSERT INTO bookings
                    (customer_id, screening_id, booking_status, total_amount, guest_name, guest_email)
                 VALUES (?, ?, 'pending', ?, ?, ?)"
            );
            $bookingStatement->bind_param(
                "iisss",
                $customerId,
                $screeningId,
                $amount,
                $customerName,
                $customerEmail
            );
            $bookingStatement->execute();
            $bookingId = (int) $this->connection->insert_id;
            $bookingStatement->close();

            foreach ($normalizedSeatIds as $index => $seatId) {
                $ticketTypeId = $ticketAssignments[$index];
                $unitAmount = $ticketTypes[$ticketTypeId]["unit_amount"];
                $seatPrice = intdiv($unitAmount, 100) . "." . str_pad((string) ($unitAmount % 100), 2, "0", STR_PAD_LEFT);

                $bookingSeatStatement = $this->connection->prepare(
                    "INSERT INTO booking_seats
                        (booking_id, screening_id, hall_id, seat_id, ticket_type_id, seat_price)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );
                $bookingSeatStatement->bind_param(
                    "iiiiis",
                    $bookingId,
                    $screeningId,
                    $hallId,
                    $seatId,
                    $ticketTypeId,
                    $seatPrice
                );
                $bookingSeatStatement->execute();
                $bookingSeatStatement->close();

                $reservationStatement = $this->connection->prepare(
                    "INSERT INTO active_seat_reservations
                        (screening_id, hall_id, seat_id, booking_id, expires_at)
                     VALUES (?, ?, ?, ?, DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 45 MINUTE))"
                );
                $reservationStatement->bind_param("iiii", $screeningId, $hallId, $seatId, $bookingId);
                $reservationStatement->execute();
                $reservationStatement->close();
            }

            $this->connection->commit();
        } catch (BookingSeatUnavailableException $exception) {
            $this->connection->rollback();
            throw $exception;
        } catch (mysqli_sql_exception $exception) {
            $this->connection->rollback();
            if ($exception->getCode() === 1062) {
                throw new BookingSeatUnavailableException(
                    "One or more selected seats were just taken. Choose different seats.",
                    0,
                    $exception
                );
            }
            throw $exception;
        } catch (Throwable $exception) {
            $this->connection->rollback();
            throw $exception;
        }

        $lineItems = [];
        foreach ($ticketTypes as $ticketType) {
            $lineItems[] = [
                "name" => $ticketType["name"] . " ticket · " . $movieTitle,
                "unit_amount" => $ticketType["unit_amount"],
                "quantity" => $ticketType["quantity"],
            ];
        }

        return [
            "booking_id" => $bookingId,
            "amount_cents" => $totalCents,
            "line_items" => $lineItems,
        ];
    }

    public function attachStripeSession(int $bookingId, string $sessionId, int $sessionExpiresAt): void
    {
        $this->connection->begin_transaction();
        try {
            $bookingStatement = $this->connection->prepare(
                "UPDATE bookings
                 SET stripe_checkout_session_id = ?
                 WHERE booking_id = ? AND booking_status = 'pending'"
            );
            $bookingStatement->bind_param("si", $sessionId, $bookingId);
            $bookingStatement->execute();
            $updated = $bookingStatement->affected_rows === 1;
            $bookingStatement->close();
            if (!$updated) {
                throw new RuntimeException("The pending booking could not be linked to its Stripe session.");
            }

            $paymentStatement = $this->connection->prepare(
                "INSERT INTO payments
                    (booking_id, amount, currency, payment_method, payment_status, transaction_reference)
                 SELECT booking_id, total_amount, 'DKK', 'Stripe', 'pending', ?
                 FROM bookings
                 WHERE booking_id = ?"
            );
            $paymentStatement->bind_param("si", $sessionId, $bookingId);
            $paymentStatement->execute();

            if ($paymentStatement->affected_rows !== 1) {
                $paymentStatement->close();
                throw new RuntimeException("The payment record could not be created.");
            }

            $paymentStatement->close();

            $holdExpiresAt = $sessionExpiresAt + 900;
            $reservationStatement = $this->connection->prepare(
                "UPDATE active_seat_reservations
                 SET expires_at = FROM_UNIXTIME(?)
                 WHERE booking_id = ?"
            );
            $reservationStatement->bind_param("ii", $holdExpiresAt, $bookingId);
            $reservationStatement->execute();
            $reservationStatement->close();

            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollback();
            throw $exception;
        }
    }

    public function getBookingStatus(int $bookingId): ?string
    {
        $statement = $this->connection->prepare(
            "SELECT booking_status FROM bookings WHERE booking_id = ? LIMIT 1"
        );
        $statement->bind_param("i", $bookingId);
        $statement->execute();
        $row = $statement->get_result()->fetch_assoc();
        $statement->close();

        return $row ? (string) $row["booking_status"] : null;
    }

    public function attachPendingBookingToCustomer(
        int $bookingId,
        string $sessionId,
        int $customerId,
        string $customerName,
        string $customerEmail
    ): bool {
        if ($bookingId < 1 || $customerId < 1 || $sessionId === "") {
            return false;
        }

        $updateStatement = $this->connection->prepare(
            "UPDATE bookings
             SET customer_id = ?, guest_name = ?, guest_email = ?
             WHERE booking_id = ?
               AND stripe_checkout_session_id = ?
               AND booking_status = 'pending'
               AND (customer_id IS NULL OR customer_id = ?)"
        );
        $updateStatement->bind_param(
            "issisi",
            $customerId,
            $customerName,
            $customerEmail,
            $bookingId,
            $sessionId,
            $customerId
        );
        $updateStatement->execute();
        $updated = $updateStatement->affected_rows === 1;
        $updateStatement->close();

        if ($updated) {
            return true;
        }

        $checkStatement = $this->connection->prepare(
            "SELECT booking_id
             FROM bookings
             WHERE booking_id = ?
               AND stripe_checkout_session_id = ?
               AND booking_status = 'pending'
               AND customer_id = ?
             LIMIT 1"
        );
        $checkStatement->bind_param("isi", $bookingId, $sessionId, $customerId);
        $checkStatement->execute();
        $isAttached = $checkStatement->get_result()->fetch_assoc() !== null;
        $checkStatement->close();

        return $isAttached;
    }

    public function getBookingSeatIds(int $bookingId): array
    {
        $statement = $this->connection->prepare(
            "SELECT seat_id FROM booking_seats WHERE booking_id = ?"
        );
        $statement->bind_param("i", $bookingId);
        $statement->execute();
        $seatIds = [];
        foreach ($statement->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $seatIds[] = (int) $row["seat_id"];
        }
        $statement->close();

        return $seatIds;
    }

    public function cancelPendingBooking(int $bookingId): void
    {
        $this->connection->begin_transaction();
        try {
            $updateStatement = $this->connection->prepare(
                "UPDATE bookings SET booking_status = 'cancelled'
                 WHERE booking_id = ? AND booking_status = 'pending'"
            );
            $updateStatement->bind_param("i", $bookingId);
            $updateStatement->execute();
            $wasPending = $updateStatement->affected_rows === 1;
            $updateStatement->close();

            if ($wasPending) {
                $seatStatement = $this->connection->prepare(
                    "DELETE FROM booking_seats WHERE booking_id = ?"
                );
                $seatStatement->bind_param("i", $bookingId);
                $seatStatement->execute();
                $seatStatement->close();

                $reservationStatement = $this->connection->prepare(
                    "DELETE FROM active_seat_reservations WHERE booking_id = ?"
                );
                $reservationStatement->bind_param("i", $bookingId);
                $reservationStatement->execute();
                $reservationStatement->close();
            }

            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollback();
            throw $exception;
        }
    }

    
public function cancelConfirmedBooking(
    int $bookingId,
    int $customerId,
    StripeCheckoutClient $stripeClient
): void {
    if ($bookingId < 1 || $customerId < 1) {
        throw new InvalidArgumentException("Invalid booking or customer.");
    }

    // First, load and verify the booking without holding a transaction
    // open while communicating with Stripe.
    $bookingStatement = $this->connection->prepare(
        "SELECT
            b.booking_id,
            b.booking_status,
            b.total_amount,
            b.stripe_checkout_session_id,
            s.start_time
         FROM bookings AS b
         INNER JOIN screenings AS s ON s.screening_id = b.screening_id
         WHERE b.booking_id = ?
           AND b.customer_id = ?
         LIMIT 1"
    );

    $bookingStatement->bind_param("ii", $bookingId, $customerId);
    $bookingStatement->execute();
    $booking = $bookingStatement->get_result()->fetch_assoc();
    $bookingStatement->close();

    if (!$booking) {
        throw new RuntimeException("Booking not found.");
    }

    if ($booking["booking_status"] !== "confirmed") {
        throw new RuntimeException("Only confirmed bookings can be cancelled here.");
    }

    $deadline = strtotime($booking["start_time"]);

    if ($deadline === false || $deadline < time() + 86400) {
        throw new RuntimeException(
            "Bookings can only be cancelled at least 24 hours before the screening."
        );
    }

    $sessionId = $booking["stripe_checkout_session_id"];

    if (!is_string($sessionId) || $sessionId === "") {
        throw new RuntimeException("The Stripe payment session is missing.");
    }

    // Verify the latest payment record.
    $paymentStatement = $this->connection->prepare(
        "SELECT payment_id, payment_status
         FROM payments
         WHERE booking_id = ?
         ORDER BY payment_id DESC
         LIMIT 1"
    );

    $paymentStatement->bind_param("i", $bookingId);
    $paymentStatement->execute();
    $payment = $paymentStatement->get_result()->fetch_assoc();
    $paymentStatement->close();

    if (!$payment || $payment["payment_status"] !== "paid") {
        throw new RuntimeException("A paid booking is required for this refund.");
    }

    // Verify the Stripe Checkout Session and PaymentIntent.
    $session = $stripeClient->retrieveCheckoutSessionForRefund($sessionId);

    $paymentIntent = $session["payment_intent"] ?? null;

    if (
        ($session["id"] ?? null) !== $sessionId
        || ($session["payment_status"] ?? null) !== "paid"
        || !is_array($paymentIntent)
        || !is_string($paymentIntent["id"] ?? null)
        || ($paymentIntent["status"] ?? null) !== "succeeded"
        || (int) ($session["amount_total"] ?? 0)
            !== self::amountToCents((string) $booking["total_amount"])
        || ($session["currency"] ?? null) !== "dkk"
    ) {
        throw new RuntimeException("The Stripe payment could not be verified.");
    }

    // Request the full refund. Reusing this key prevents duplicate refunds.
    $refund = $stripeClient->createFullRefund(
        $paymentIntent["id"],
        "booking-refund-" . $bookingId
    );

    if (($refund["status"] ?? null) !== "succeeded") {
        throw new RuntimeException(
            "The refund has not completed yet. The booking remains confirmed."
        );
    }

    // Stripe confirmed the refund. Now update the database atomically.
    $this->connection->begin_transaction();

    try {
        $lockStatement = $this->connection->prepare(
            "SELECT booking_status, stripe_checkout_session_id
             FROM bookings
             WHERE booking_id = ?
               AND customer_id = ?
             LIMIT 1
             FOR UPDATE"
        );

        $lockStatement->bind_param("ii", $bookingId, $customerId);
        $lockStatement->execute();
        $lockedBooking = $lockStatement->get_result()->fetch_assoc();
        $lockStatement->close();

        if (!$lockedBooking) {
            throw new RuntimeException("Booking not found after refund.");
        }

        // A previous attempt may already have completed the database update.
        if ($lockedBooking["booking_status"] === "cancelled") {
            $checkPayment = $this->connection->prepare(
                "SELECT payment_status
                 FROM payments
                 WHERE payment_id = ?
                 LIMIT 1"
            );

            $paymentId = (int) $payment["payment_id"];
            $checkPayment->bind_param("i", $paymentId);
            $checkPayment->execute();
            $existingPayment = $checkPayment->get_result()->fetch_assoc();
            $checkPayment->close();

            if (
                $lockedBooking["stripe_checkout_session_id"] === $sessionId
                && ($existingPayment["payment_status"] ?? null) === "refunded"
            ) {
                $this->connection->commit();
                return;
            }

            throw new RuntimeException("The booking state changed unexpectedly.");
        }

        if (
            $lockedBooking["booking_status"] !== "confirmed"
            || $lockedBooking["stripe_checkout_session_id"] !== $sessionId
        ) {
            throw new RuntimeException("The booking state changed unexpectedly.");
        }

        $updateBooking = $this->connection->prepare(
            "UPDATE bookings
             SET booking_status = 'cancelled',
                 cancelled_at = CURRENT_TIMESTAMP
             WHERE booking_id = ?
               AND customer_id = ?
               AND booking_status = 'confirmed'"
        );

        $updateBooking->bind_param("ii", $bookingId, $customerId);
        $updateBooking->execute();

        if ($updateBooking->affected_rows !== 1) {
            $updateBooking->close();
            throw new RuntimeException("The booking could not be cancelled.");
        }

        $updateBooking->close();

        $updatePayment = $this->connection->prepare(
            "UPDATE payments
             SET payment_status = 'refunded'
             WHERE payment_id = ?
               AND payment_status = 'paid'"
        );

        $paymentId = (int) $payment["payment_id"];
        $updatePayment->bind_param("i", $paymentId);
        $updatePayment->execute();

        if ($updatePayment->affected_rows !== 1) {
            $updatePayment->close();
            throw new RuntimeException("The payment status could not be updated.");
        }

        $updatePayment->close();

        $deleteSeats = $this->connection->prepare(
            "DELETE FROM booking_seats WHERE booking_id = ?"
        );
        $deleteSeats->bind_param("i", $bookingId);
        $deleteSeats->execute();
        $deleteSeats->close();

        $deleteReservations = $this->connection->prepare(
            "DELETE FROM active_seat_reservations WHERE booking_id = ?"
        );
        $deleteReservations->bind_param("i", $bookingId);
        $deleteReservations->execute();
        $deleteReservations->close();

        $this->connection->commit();
    } catch (Throwable $exception) {
        $this->connection->rollback();
        throw $exception;
    }
}

    public function processCheckoutEvent(array $session, string $eventType): void
    {
        $bookingId = filter_var(
            $session["metadata"]["booking_id"] ?? null,
            FILTER_VALIDATE_INT
        );
        $sessionId = $session["id"] ?? null;
        if ($bookingId === false || $bookingId === null || $bookingId < 1 || !is_string($sessionId)) {
            throw new UnexpectedValueException("The Stripe event does not identify a booking.");
        }

        $this->connection->begin_transaction();
        try {
            $bookingStatement = $this->connection->prepare(
                "SELECT booking_status, total_amount, stripe_checkout_session_id
                 FROM bookings
                 WHERE booking_id = ?
                 LIMIT 1
                 FOR UPDATE"
            );
            $bookingStatement->bind_param("i", $bookingId);
            $bookingStatement->execute();
            $booking = $bookingStatement->get_result()->fetch_assoc();
            $bookingStatement->close();

            if (!$booking) {
                $this->connection->commit();
                return;
            }
            if ($booking["stripe_checkout_session_id"] === null) {
                throw new RuntimeException("The Stripe session has not yet been linked to its booking.");
            }
            if (!hash_equals((string) $booking["stripe_checkout_session_id"], $sessionId)) {
                throw new UnexpectedValueException("The Stripe session does not match the booking.");
            }
            if ($booking["booking_status"] !== "pending") {
                $this->connection->commit();
                return;
            }

            if (
                $eventType === "checkout.session.completed"
                || $eventType === "checkout.session.async_payment_succeeded"
            ) {
                $amountPaid = filter_var($session["amount_total"] ?? null, FILTER_VALIDATE_INT);
                $expectedAmount = self::amountToCents((string) $booking["total_amount"]);
                if (
                    ($session["currency"] ?? null) !== "dkk"
                    || ($session["mode"] ?? null) !== "payment"
                    || $amountPaid === false
                    || $amountPaid !== $expectedAmount
                ) {
                    throw new UnexpectedValueException("The Stripe payment details do not match the booking.");
                }

                if (
                    $eventType === "checkout.session.completed"
                    && ($session["payment_status"] ?? null) === "unpaid"
                ) {
                    $reservationStatement = $this->connection->prepare(
                        "UPDATE active_seat_reservations
                         SET expires_at = NULL
                         WHERE booking_id = ?"
                    );
                    $reservationStatement->bind_param("i", $bookingId);
                    $reservationStatement->execute();
                    $reservationStatement->close();
                    $this->connection->commit();
                    return;
                }

                if (($session["payment_status"] ?? null) !== "paid") {
                    throw new UnexpectedValueException("The Stripe payment has not completed.");
                }

                $status = "confirmed";
            } else {
                $status = "cancelled";
            }

            $updateStatement = $this->connection->prepare(
                "UPDATE bookings SET booking_status = ?
                 WHERE booking_id = ? AND booking_status = 'pending'"
            );
            $updateStatement->bind_param("si", $status, $bookingId);
            $updateStatement->execute();
            $updateStatement->close();

            $paymentStatus = ($status === "confirmed") ? "paid" : "failed";

$paymentStatement = $this->connection->prepare(
    "UPDATE payments
     SET payment_status = ?,
         paid_at = CASE
             WHEN ? = 'paid' THEN CURRENT_TIMESTAMP
             ELSE NULL
         END
     WHERE booking_id = ? AND payment_status = 'pending'"
);

$paymentStatement->bind_param("ssi", $paymentStatus, $paymentStatus, $bookingId);
$paymentStatement->execute();
$paymentStatement->close();

            $reservationStatement = $this->connection->prepare(
                "DELETE FROM active_seat_reservations WHERE booking_id = ?"
            );
            $reservationStatement->bind_param("i", $bookingId);
            $reservationStatement->execute();
            $reservationStatement->close();

            if ($status === "cancelled") {
                $seatStatement = $this->connection->prepare(
                    "DELETE FROM booking_seats WHERE booking_id = ?"
                );
                $seatStatement->bind_param("i", $bookingId);
                $seatStatement->execute();
                $seatStatement->close();
            }

            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollback();
            throw $exception;
        }
    }

    private static function amountToCents(string $amount): int
    {
        $parts = explode(".", $amount, 2);
        $whole = (int) $parts[0];
        $fraction = str_pad(substr($parts[1] ?? "0", 0, 2), 2, "0");

        return $whole * 100 + (int) $fraction;
    }
}
