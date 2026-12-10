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
                booking.booking_id,
                COALESCE(customer.username, booking.guest_name, 'Guest') AS customer_name,
                booking.guest_email,
                booking.screening_id,
                movie.movie_title,
                screening.start_time,
                screening.end_time,
                hall.hall_name,
                COUNT(booked_seat.booking_seat_id) AS seat_count,
                GROUP_CONCAT(
                    CONCAT(seat.`row_number`, seat.seat_number, ' (', ticket_type.ticket_type_name, ')')
                    ORDER BY seat.`row_number`, seat.seat_number
                    SEPARATOR ', '
                ) AS booked_seats,
                booking.booking_status,
                booking.total_amount,
                booking.booking_date
            FROM bookings AS booking
            LEFT JOIN users AS customer
                ON customer.user_id = booking.customer_id
            INNER JOIN screenings AS screening
                ON screening.screening_id = booking.screening_id
            LEFT JOIN MOVIES AS movie
                ON movie.movie_id = screening.movie_id
            INNER JOIN halls AS hall
                ON hall.hall_id = screening.hall_id
            LEFT JOIN booking_seats AS booked_seat
                ON booked_seat.booking_id = booking.booking_id
               AND booked_seat.screening_id = booking.screening_id
            LEFT JOIN seats AS seat
                ON seat.seat_id = booked_seat.seat_id
               AND seat.hall_id = booked_seat.hall_id
            LEFT JOIN ticket_types AS ticket_type
                ON ticket_type.ticket_type_id = booked_seat.ticket_type_id
            WHERE customer.username LIKE ?
               OR booking.guest_name LIKE ?
               OR booking.guest_email LIKE ?
               OR movie.movie_title LIKE ?
               OR hall.hall_name LIKE ?
            GROUP BY
                booking.booking_id,
                customer.username,
                booking.guest_name,
                booking.guest_email,
                booking.screening_id,
                movie.movie_title,
                screening.start_time,
                screening.end_time,
                hall.hall_name,
                booking.booking_status,
                booking.total_amount,
                booking.booking_date
            ORDER BY booking.booking_date DESC, booking.booking_id DESC
            LIMIT 100"
        );

        $searchPattern = "%" . $search . "%";
        $statement->bind_param(
            "sssss",
            $searchPattern,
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
