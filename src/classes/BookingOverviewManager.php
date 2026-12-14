<?php

class BookingOverviewManager
{
    private mysqli $connection;

    public function __construct(mysqli $connection)
    {
        $this->connection = $connection;
    }

    public function getLatest(string $search): array
    {
        $statement = $this->connection->prepare(
            "SELECT
                summary.*,
                EXISTS (
                    SELECT 1
                    FROM payments AS payment
                    WHERE payment.booking_id = summary.booking_id
                      AND payment.payment_status = 'paid'
                ) AS has_paid_payment
            FROM v_booking_summary AS summary
            WHERE COALESCE(summary.customer_name, 'Guest') LIKE ?
               OR summary.guest_email LIKE ?
               OR summary.movie_title LIKE ?
               OR summary.hall_name LIKE ?
            ORDER BY summary.booking_date DESC, summary.booking_id DESC
            LIMIT 100"
        );

        $searchPattern = "%" . $search . "%";

        $statement->bind_param(
            "ssss",
            $searchPattern,
            $searchPattern,
            $searchPattern,
            $searchPattern
        );

        $statement->execute();

        $result = $statement->get_result();
        $bookings = $result->fetch_all(MYSQLI_ASSOC);

        $statement->close();

        return $bookings;
    }
}
