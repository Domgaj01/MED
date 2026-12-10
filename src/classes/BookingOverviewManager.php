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
                booking_id,
                COALESCE(customer_name, 'Guest') AS customer_name,
                guest_email,
                screening_id,
                movie_title,
                start_time,
                end_time,
                hall_name,
                seat_count,
                booked_seats,
                booking_status,
                total_amount,
                booking_date
            FROM v_booking_summary
            WHERE COALESCE(customer_name, 'Guest') LIKE ?
               OR guest_email LIKE ?
               OR movie_title LIKE ?
               OR hall_name LIKE ?
            ORDER BY booking_date DESC, booking_id DESC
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
