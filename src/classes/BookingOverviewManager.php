<?php

class BookingOverviewManager
{
    private mysqli $connection;

    public function __construct(mysqli $connection)
    {
        $this->connection = $connection;
    }

    public function getLatest(): array
    {
        $result = $this->connection->query(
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
            ORDER BY booking_date DESC, booking_id DESC
            LIMIT 100"
        );

        $bookings = $result->fetch_all(MYSQLI_ASSOC);
        $result->free();

        return $bookings;
    }
}
