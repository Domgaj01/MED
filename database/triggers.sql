DROP TRIGGER IF EXISTS bi_booking_seats_validate_and_price;
DROP TRIGGER IF EXISTS bu_bookings_set_status_timestamps;

DELIMITER //

CREATE TRIGGER bi_booking_seats_validate_and_price
BEFORE INSERT ON booking_seats
FOR EACH ROW
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM seats
        WHERE seat_id = NEW.seat_id
          AND hall_id = NEW.hall_id
          AND is_active = 1
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Cannot book a missing or inactive seat.';
    END IF;

    SET NEW.seat_price = (
        SELECT ticket_price
        FROM screening_ticket_prices
        WHERE screening_id = NEW.screening_id
          AND ticket_type_id = NEW.ticket_type_id
        LIMIT 1
    );

    IF NEW.seat_price IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'No ticket price is configured for this screening and ticket type.';
    END IF;
END//

CREATE TRIGGER bu_bookings_set_status_timestamps
BEFORE UPDATE ON bookings
FOR EACH ROW
BEGIN
    IF NEW.booking_status <> OLD.booking_status THEN
        IF NEW.booking_status = 'confirmed' THEN
            SET NEW.confirmed_at = CURRENT_TIMESTAMP;
        ELSEIF NEW.booking_status = 'cancelled' THEN
            SET NEW.cancelled_at = CURRENT_TIMESTAMP;
        END IF;
    END IF;
END//

DELIMITER ;
