CREATE OR REPLACE VIEW v_screening_availability AS
SELECT
    screening.screening_id,
    screening.movie_id,
    movie.movie_title,
    screening.hall_id,
    hall.hall_name,
    screening.start_time,
    screening.end_time,
    screening.screening_type,
    screening.status,
    (
        SELECT COUNT(*)
        FROM seats AS seat
        WHERE seat.hall_id = screening.hall_id
          AND seat.is_active = 1
    ) AS total_seats,
    (
        SELECT COUNT(*)
        FROM seats AS seat
        WHERE seat.hall_id = screening.hall_id
          AND seat.is_active = 1
          AND NOT EXISTS (
              SELECT 1
              FROM booking_seats AS booked_seat
              INNER JOIN bookings AS booking
                  ON booking.booking_id = booked_seat.booking_id
              WHERE booked_seat.screening_id = screening.screening_id
                AND booked_seat.seat_id = seat.seat_id
                AND booking.booking_status IN ('confirmed', 'completed')
          )
          AND NOT EXISTS (
              SELECT 1
              FROM active_seat_reservations AS reservation
              WHERE reservation.screening_id = screening.screening_id
                AND reservation.seat_id = seat.seat_id
                AND (
                    reservation.expires_at IS NULL
                    OR reservation.expires_at > CURRENT_TIMESTAMP
                )
          )
    ) AS seats_available
FROM screenings AS screening
INNER JOIN MOVIES AS movie
    ON movie.movie_id = screening.movie_id
   AND movie.movie_is_available = 1
INNER JOIN halls AS hall
    ON hall.hall_id = screening.hall_id
WHERE screening.status = 'scheduled'
  AND hall.is_active = 1
  AND screening.start_time >= CURRENT_TIMESTAMP;

CREATE OR REPLACE VIEW v_booking_summary AS
SELECT
    booking.booking_id,
    booking.customer_id,
    COALESCE(customer.username, booking.guest_name) AS customer_name,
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
    booking.booking_date,
    booking.confirmed_at,
    booking.cancelled_at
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
GROUP BY
    booking.booking_id,
    booking.customer_id,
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
    booking.booking_date,
    booking.confirmed_at,
    booking.cancelled_at;
