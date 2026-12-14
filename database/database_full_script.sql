-- ============================================================
-- Mystery Cinema - complete database setup script
-- Import via phpMyAdmin (Import tab or SQL tab).
-- Creates database `mysterycinema` from scratch (drops it first if it exists).
-- Contents: tables, triggers, views, sample data.
-- ============================================================

SET NAMES utf8mb4;

DROP DATABASE IF EXISTS mysterycinema;
CREATE DATABASE mysterycinema
    DEFAULT CHARACTER SET utf8mb4
    DEFAULT COLLATE utf8mb4_unicode_ci;
USE mysterycinema;

-- ============================================================
-- 1) TABLES
-- ============================================================

CREATE TABLE GENRES (
    genre_id INT AUTO_INCREMENT PRIMARY KEY,
    genre_name VARCHAR(100) NOT NULL UNIQUE,
    genre_description TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE MOVIES (
    movie_id INT AUTO_INCREMENT PRIMARY KEY,
    movie_title VARCHAR(255) NOT NULL,
    movie_description TEXT NULL,
    movie_duration INT NOT NULL,
    movie_release_date DATE NOT NULL,
    movie_age_rating VARCHAR(10) NOT NULL,
    movie_language VARCHAR(50) NOT NULL,
    movie_poster_url VARCHAR(255) NULL,
    movie_is_available BOOLEAN NOT NULL DEFAULT TRUE,
    movie_created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE MOVIE_GENRES (
    movie_id INT NOT NULL,
    genre_id INT NOT NULL,
    PRIMARY KEY (movie_id, genre_id),

    CONSTRAINT fk_movie_id FOREIGN KEY (movie_id)
        REFERENCES MOVIES(movie_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_genre_id FOREIGN KEY (genre_id)
        REFERENCES GENRES(genre_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(254) NULL,
    UNIQUE KEY uq_users_email (email),
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'customer',
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    last_login DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE halls (
    hall_id INT AUTO_INCREMENT PRIMARY KEY,
    hall_name VARCHAR(50) NOT NULL UNIQUE,
    is_mystery_hall BOOLEAN NOT NULL DEFAULT FALSE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE seats (
    seat_id INT AUTO_INCREMENT PRIMARY KEY,
    hall_id INT NOT NULL,
    `row_number` VARCHAR(5) NOT NULL,
    seat_number INT NOT NULL,
    seat_type VARCHAR(20) NOT NULL DEFAULT 'standard',
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    UNIQUE KEY uq_seats_hall_row_number (hall_id, `row_number`, seat_number),
    UNIQUE KEY uq_seats_seat_hall (seat_id, hall_id),
    CONSTRAINT fk_seats_hall
        FOREIGN KEY (hall_id) REFERENCES halls(hall_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE screenings (
    screening_id INT AUTO_INCREMENT PRIMARY KEY,
    movie_id INT NULL,
    hall_id INT NOT NULL,
    start_time DATETIME NOT NULL,
    end_time DATETIME NOT NULL,
    screening_type VARCHAR(20) NOT NULL DEFAULT 'regular',
    status VARCHAR(20) NOT NULL DEFAULT 'scheduled',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_screenings_screening_hall (screening_id, hall_id),
    INDEX idx_screenings_status_start (status, start_time),
    INDEX idx_screenings_hall_time (hall_id, start_time, end_time),
    INDEX idx_screenings_movie_time (movie_id, start_time),
    CONSTRAINT fk_screenings_movie
        FOREIGN KEY (movie_id) REFERENCES MOVIES(movie_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_screenings_hall
        FOREIGN KEY (hall_id) REFERENCES halls(hall_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ticket_types (
    ticket_type_id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_type_name VARCHAR(50) NOT NULL UNIQUE,
    min_age INT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO users (username, password_hash, role, is_active)
VALUES ('kimogsoren', '$2b$12$./QeDsrSYZpbLItKrEwgse8uyMuwjb1tOY0U7SxuPN2ouQ3vu3eD2', 'admin', TRUE);

CREATE TABLE screening_ticket_prices (
    screening_ticket_price_id INT AUTO_INCREMENT PRIMARY KEY,
    screening_id INT NOT NULL,
    ticket_type_id INT NOT NULL,
    ticket_price DECIMAL(8,2) NOT NULL,
    UNIQUE KEY uq_screening_ticket_type (screening_id, ticket_type_id),
    CONSTRAINT fk_screening_ticket_prices_screening
        FOREIGN KEY (screening_id) REFERENCES screenings(screening_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_screening_ticket_prices_type
        FOREIGN KEY (ticket_type_id) REFERENCES ticket_types(ticket_type_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bookings (
    booking_id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NULL,
    screening_id INT NOT NULL,
    booking_status VARCHAR(20) NOT NULL DEFAULT 'pending',
    booking_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    total_amount DECIMAL(8,2) NOT NULL,
    guest_name VARCHAR(100) NULL,
    guest_email VARCHAR(254) NULL,
    stripe_checkout_session_id VARCHAR(255) NULL,
    confirmed_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    UNIQUE KEY uq_bookings_id_screening (booking_id, screening_id),
    UNIQUE KEY uq_bookings_stripe_checkout_session (stripe_checkout_session_id),
    INDEX idx_bookings_customer_date (customer_id, booking_date),
    INDEX idx_bookings_screening_status (screening_id, booking_status),
    CONSTRAINT fk_bookings_customer
        FOREIGN KEY (customer_id) REFERENCES users(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_bookings_screening
        FOREIGN KEY (screening_id) REFERENCES screenings(screening_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE booking_seats (
    booking_seat_id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    screening_id INT NOT NULL,
    hall_id INT NOT NULL,
    seat_id INT NOT NULL,
    ticket_type_id INT NOT NULL,
    seat_price DECIMAL(8,2) NOT NULL,
    UNIQUE KEY uq_booking_seats_booking_seat (booking_id, seat_id),
    UNIQUE KEY uq_booking_seats_screening_seat (screening_id, seat_id),
    CONSTRAINT fk_booking_seats_booking_screening
        FOREIGN KEY (booking_id, screening_id)
        REFERENCES bookings(booking_id, screening_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_booking_seats_screening_hall
        FOREIGN KEY (screening_id, hall_id)
        REFERENCES screenings(screening_id, hall_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_booking_seats_seat_hall
        FOREIGN KEY (seat_id, hall_id)
        REFERENCES seats(seat_id, hall_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_booking_seats_ticket_type
        FOREIGN KEY (ticket_type_id) REFERENCES ticket_types(ticket_type_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE active_seat_reservations (
    screening_id INT NOT NULL,
    hall_id INT NOT NULL,
    seat_id INT NOT NULL,
    booking_id INT NOT NULL,
    reserved_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NULL,
    PRIMARY KEY (screening_id, seat_id),
    UNIQUE KEY uq_active_reservations_booking_seat (booking_id, seat_id),
    INDEX idx_active_reservations_booking (booking_id),
    INDEX idx_active_reservations_expiry (expires_at),
    CONSTRAINT fk_active_reservations_booking_screening
        FOREIGN KEY (booking_id, screening_id)
        REFERENCES bookings(booking_id, screening_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_active_reservations_screening_hall
        FOREIGN KEY (screening_id, hall_id)
        REFERENCES screenings(screening_id, hall_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_active_reservations_seat_hall
        FOREIGN KEY (seat_id, hall_id)
        REFERENCES seats(seat_id, hall_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE food_drinks_categories (
    category_id INT AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(50) NOT NULL UNIQUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE food_drinks_products (
    product_id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(100) NOT NULL,
    description VARCHAR(255) NULL,
    image_url VARCHAR(500) NULL,
    price DECIMAL(8,2) NOT NULL,
    category VARCHAR(20) NOT NULL DEFAULT 'popcorn',
    category_id INT NULL,
    is_available TINYINT(1) NOT NULL DEFAULT 1,
    display_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_food_drinks_category_available_order
        (category, is_available, display_order),

    UNIQUE KEY uq_food_drinks_product_category
        (title, category),

    CONSTRAINT fk_food_drinks_category
        FOREIGN KEY (category_id)
        REFERENCES food_drinks_categories(category_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mystery_preferences (
    preference_id INT AUTO_INCREMENT PRIMARY KEY,

    booking_id INT NOT NULL,
    genre_id INT NOT NULL,

    favorite_movie_1_id INT NOT NULL,
    favorite_movie_2_id INT NOT NULL,
    favorite_movie_3_id INT NOT NULL,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_mystery_preferences_booking
        FOREIGN KEY (booking_id)
        REFERENCES bookings(booking_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT fk_mystery_preferences_genre
        FOREIGN KEY (genre_id)
        REFERENCES GENRES(genre_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT fk_mystery_preferences_movie_1
        FOREIGN KEY (favorite_movie_1_id)
        REFERENCES MOVIES(movie_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT fk_mystery_preferences_movie_2
        FOREIGN KEY (favorite_movie_2_id)
        REFERENCES MOVIES(movie_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT fk_mystery_preferences_movie_3
        FOREIGN KEY (favorite_movie_3_id)
        REFERENCES MOVIES(movie_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    UNIQUE KEY uq_mystery_preferences_booking (booking_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mystery_preference_genres (
    preference_id INT NOT NULL,
    genre_id INT NOT NULL,

    PRIMARY KEY (preference_id, genre_id),

    FOREIGN KEY (preference_id)
        REFERENCES mystery_preferences(preference_id)
        ON DELETE CASCADE,

    FOREIGN KEY (genre_id)
        REFERENCES GENRES(genre_id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE site_settings (
    settings_id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    company_description TEXT NOT NULL,
    contact_address VARCHAR(255) NOT NULL DEFAULT '',
    contact_phone VARCHAR(50) NOT NULL DEFAULT '',
    contact_email VARCHAR(254) NOT NULL DEFAULT '',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE site_opening_hours (
    day_of_week TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    opens_at TIME NULL,
    closes_at TIME NULL,
    is_closed TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE news_articles (
    news_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    body TEXT NOT NULL,
    is_published TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_news_published_created (is_published, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contact_messages (
    message_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL,
    subject VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status ENUM('new', 'read') DEFAULT 'new'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
    payment_id INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    amount DECIMAL(8,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'DKK',
    payment_method VARCHAR(30) NOT NULL,
    payment_status VARCHAR(20) NOT NULL DEFAULT 'pending',
    transaction_reference VARCHAR(100) UNIQUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_at DATETIME NULL,

    INDEX idx_payments_booking_date (booking_id, created_at),
    INDEX idx_payments_status_date (payment_status, created_at),

    CONSTRAINT fk_payments_booking
        FOREIGN KEY (booking_id)
        REFERENCES bookings(booking_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 2) TRIGGERS
-- ============================================================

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


-- ============================================================
-- 3) VIEWS
-- ============================================================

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


-- ============================================================
-- 4) SAMPLE DATA
-- ============================================================

-- ---------- Genres ----------
INSERT INTO GENRES (genre_id, genre_name) VALUES
(1, 'Action'),
(2, 'Sci-Fi'),
(3, 'Drama'),
(4, 'Adventure'),
(5, 'Crime'),
(6, 'Romance'),
(7, 'Fantasy'),
(8, 'Thriller'),
(9, 'Animation'),
(10, 'Comedy');

-- ---------- Movies (first 10 with fixed IDs and posters) ----------
INSERT INTO MOVIES
    (movie_id, movie_title, movie_description, movie_duration, movie_release_date,
     movie_age_rating, movie_language, movie_poster_url)
VALUES
(1, 'Inception', 'A thief who steals corporate secrets through the use of dream-sharing technology is given the inverse task of planting an idea into the mind of a C.E.O.', 148, '2010-07-16', 'PG-13', 'English', 'https://media.themoviedb.org/t/p/w300_and_h450_face/ljsZTbVsrQSqZgWeep2B1QiDKuh.jpg'),
(2, 'The Dark Knight', 'When the menace known as the Joker wreaks havoc and chaos on the people of Gotham, Batman must accept one of the greatest psychological and physical tests of his ability to fight injustice.', 152, '2008-07-18', 'PG-13', 'English', 'https://media.themoviedb.org/t/p/w300_and_h450_face/qJ2tW6WMUDux911r6m7haRef0WH.jpg'),
(3, 'Interstellar', 'When Earth becomes uninhabitable, a team of explorers travels through a wormhole in space in an attempt to ensure humanity''s survival.', 169, '2014-11-07', 'PG-13', 'English', 'https://media.themoviedb.org/t/p/w300_and_h450_face/yQvGrMoipbRoddT0ZR8tPoR7NfX.jpg'),
(4, 'Pulp Fiction', 'The lives of two mob hitmen, a boxer, a gangster and his wife, and a pair of diner bandits intertwine in four tales of violence and redemption.', 154, '1994-10-14', 'R', 'English', 'https://media.themoviedb.org/t/p/w300_and_h450_face/vQWk5YBFWF4bZaofAbv0tShwBvQ.jpg'),
(5, 'The Matrix', 'When a beautiful stranger leads computer hacker Neo to a forbidding underworld, he discovers the shocking truth--the life he knows is the elaborate deception of an evil cyber-intelligence.', 136, '1999-03-31', 'R', 'English', 'https://media.themoviedb.org/t/p/w300_and_h450_face/gFY03aQYQ4e75rK9EccUawzd1Yk.jpg'),
(6, 'Forrest Gump', 'The history of the United States from the 1950s to the 1970s unfolds from the perspective of an Alabama man with an IQ of 75, who yearns to be reunited with his childhood sweetheart.', 142, '1994-07-06', 'PG-13', 'English', 'https://media.themoviedb.org/t/p/w300_and_h450_face/9AZiblz5Xcvfkj0w7JGYP088dVS.jpg'),
(7, 'Gladiator', 'A former Roman General sets out to exact vengeance against the corrupt emperor who murdered his family and sent him into slavery.', 155, '2000-05-05', 'R', 'English', 'https://media.themoviedb.org/t/p/w300_and_h450_face/aDb548BOkFfI4nFm0kx8A3Ezh7H.jpg'),
(8, 'Avatar', 'A paraplegic Marine dispatched to the moon Pandora on a unique mission becomes torn between following his orders and protecting the world he feels is his home.', 162, '2009-12-18', 'PG-13', 'English', 'https://media.themoviedb.org/t/p/w300_and_h450_face/gKY6q7SjCkAU6FqvqWybDYgUKIF.jpg'),
(9, 'Parasite', 'Greed and class discrimination threaten the newly formed symbiotic relationship between the wealthy Park family and the destitute Kim clan.', 132, '2019-05-30', 'R', 'Korean', 'https://media.themoviedb.org/t/p/w300_and_h450_face/uJZTGqNwkD5EoQje5umXIvPcZ97.jpg'),
(10, 'Spirited Away', 'During her family''s move to the suburbs, a sullen 10-year-old girl wanders into a world ruled by gods, witches, and spirits, and where humans are changed into beasts.', 125, '2001-07-20', 'PG', 'Japanese', 'https://media.themoviedb.org/t/p/w300_and_h450_face/fQjWDWnbNAE0eLDeYaVDkS2A4AJ.jpg');

INSERT INTO MOVIE_GENRES (movie_id, genre_id) VALUES
(1, 1), (1, 2), (1, 4),
(2, 1), (2, 5), (2, 3),
(3, 2), (3, 4), (3, 3),
(4, 5), (4, 3),
(5, 1), (5, 2),
(6, 3), (6, 6), (6, 10),
(7, 1), (7, 4), (7, 3),
(8, 1), (8, 2), (8, 7),
(9, 3), (9, 8), (9, 10),
(10, 9), (10, 7), (10, 4);

-- ---------- Additional movies ----------
INSERT INTO MOVIES
    (movie_title, movie_description, movie_duration, movie_release_date, movie_age_rating, movie_language, movie_poster_url, movie_is_available, movie_created_at)
VALUES
('The Godfather', 'The aging head of a crime dynasty passes control to his reluctant son.', 175, '1972-03-24', '15+', 'English', NULL, 1, NOW()),
('Fight Club', 'An insomniac office worker starts an underground fight club with a soap maker.', 139, '1999-10-15', '15+', 'English', NULL, 1, NOW()),
('The Shawshank Redemption', 'A banker serving a life sentence forms a lasting friendship in prison.', 142, '1994-09-23', '15+', 'English', NULL, 1, NOW()),
('Se7en', 'Two detectives hunt a serial killer who bases his crimes on the seven deadly sins.', 127, '1995-09-22', '15+', 'English', NULL, 1, NOW()),
('The Silence of the Lambs', 'A young FBI trainee seeks help from an imprisoned cannibal to catch another killer.', 118, '1991-02-14', '15+', 'English', NULL, 1, NOW()),
('Get Out', 'A young man visits his girlfriend''s family and uncovers a disturbing secret.', 104, '2017-02-24', '15+', 'English', NULL, 1, NOW()),
('A Quiet Place', 'A family must live in silence to hide from creatures that hunt by sound.', 90, '2018-04-06', '12+', 'English', NULL, 1, NOW()),
('The Conjuring', 'Paranormal investigators help a family terrorized by a dark presence in their farmhouse.', 112, '2013-07-19', '15+', 'English', NULL, 1, NOW()),
('Hereditary', 'After a matriarch dies, her family begins to unravel disturbing secrets.', 127, '2018-06-08', '15+', 'English', NULL, 1, NOW()),
('Toy Story', 'A cowboy doll feels threatened when a new space ranger toy arrives.', 81, '1995-11-22', '3+', 'English', NULL, 1, NOW()),
('Finding Nemo', 'A timid clownfish crosses the ocean to find his missing son.', 100, '2003-05-30', '3+', 'English', NULL, 1, NOW()),
('Shrek', 'A grumpy ogre sets out to rescue a princess to get his swamp back.', 90, '2001-05-18', '7+', 'English', NULL, 1, NOW()),
('Coco', 'A boy who dreams of music enters the Land of the Dead to uncover his family history.', 105, '2017-11-22', '7+', 'English', NULL, 1, NOW()),
('The Lord of the Rings: The Fellowship of the Ring', 'A hobbit and a band of allies set out to destroy a powerful ring.', 178, '2001-12-19', '12+', 'English', NULL, 1, NOW()),
('Harry Potter and the Philosopher''s Stone', 'An orphan discovers he is a wizard and begins his first year at Hogwarts.', 152, '2001-11-16', '7+', 'English', NULL, 1, NOW()),
('Pirates of the Caribbean: The Curse of the Black Pearl', 'A blacksmith teams up with an eccentric pirate to save his love from a cursed crew.', 143, '2003-07-09', '12+', 'English', NULL, 1, NOW()),
('Mad Max: Fury Road', 'In a desert wasteland, a drifter and a rebel soldier flee a tyrant across the sands.', 120, '2015-05-15', '15+', 'English', NULL, 1, NOW()),
('Avengers: Endgame', 'The remaining heroes assemble one last time to undo a cosmic catastrophe.', 181, '2019-04-26', '12+', 'English', NULL, 1, NOW()),
('Guardians of the Galaxy', 'A group of misfit criminals band together to protect a powerful orb.', 121, '2014-08-01', '12+', 'English', NULL, 1, NOW()),
('Dune', 'A gifted young heir travels to a dangerous desert planet to secure his family''s future.', 155, '2021-10-22', '12+', 'English', NULL, 1, NOW()),
('Blade Runner 2049', 'A young replicant uncovers a secret that could plunge society into chaos.', 164, '2017-10-06', '15+', 'English', NULL, 1, NOW()),
('The Notebook', 'A poor young man and a wealthy girl fall in love in the 1940s.', 123, '2004-06-25', '12+', 'English', NULL, 1, NOW()),
('Titanic', 'A young couple from different classes fall in love aboard the doomed ocean liner.', 194, '1997-12-19', '12+', 'English', NULL, 1, NOW()),
('Crazy Rich Asians', 'A professor travels to Singapore and meets her boyfriend''s extremely wealthy family.', 120, '2018-08-15', '12+', 'English', NULL, 1, NOW()),
('Superbad', 'Two best friends try to make the most of their last days of high school.', 113, '2007-08-17', '15+', 'English', NULL, 1, NOW()),
('Knives Out', 'A detective investigates the death of a wealthy novelist surrounded by his scheming family.', 130, '2019-11-27', '12+', 'English', NULL, 1, NOW()),
('Gone Girl', 'A man becomes the prime suspect when his wife disappears on their anniversary.', 149, '2014-10-03', '15+', 'English', NULL, 1, NOW()),
('Amélie', 'A shy waitress in Paris secretly improves the lives of those around her.', 122, '2001-04-25', '12+', 'French', NULL, 1, NOW()),
('Jurassic Park', 'A theme park of cloned dinosaurs turns deadly when the security systems fail.', 127, '1993-06-11', '12+', 'English', NULL, 1, NOW()),
('Back to the Future', 'A teenager is accidentally sent to 1955 and must ensure his parents fall in love.', 116, '1985-07-03', '7+', 'English', NULL, 1, NOW()),
('Mean Girls', 'A homeschooled teen navigates the cutthroat social world of an American high school.', 97, '2004-04-30', '12+', 'English', NULL, 1, NOW()),
('Prisoners', 'A father takes matters into his own hands when his daughter and her friend go missing.', 153, '2013-09-20', '15+', 'English', NULL, 1, NOW()),
('Whiplash', 'An ambitious young drummer is pushed to his limits by a ruthless instructor.', 106, '2014-10-10', '15+', 'English', NULL, 1, NOW()),
('Joker', 'A failed comedian slides into madness and becomes a symbol of chaos in Gotham.', 122, '2019-10-04', '15+', 'English', NULL, 1, NOW());

-- Genres for the additional movies
CREATE TEMPORARY TABLE tmp_movie_genres (
    title VARCHAR(255) NOT NULL,
    genre VARCHAR(100) NOT NULL
);

INSERT INTO tmp_movie_genres (title, genre) VALUES
('The Godfather', 'Crime'), ('The Godfather', 'Drama'),
('Fight Club', 'Drama'), ('Fight Club', 'Thriller'),
('The Shawshank Redemption', 'Drama'), ('The Shawshank Redemption', 'Crime'),
('Se7en', 'Thriller'), ('Se7en', 'Crime'),
('The Silence of the Lambs', 'Thriller'), ('The Silence of the Lambs', 'Crime'),
('Get Out', 'Thriller'),
('A Quiet Place', 'Sci-Fi'), ('A Quiet Place', 'Thriller'),
('The Conjuring', 'Thriller'),
('Hereditary', 'Drama'),
('Toy Story', 'Animation'), ('Toy Story', 'Adventure'), ('Toy Story', 'Comedy'),
('Finding Nemo', 'Animation'), ('Finding Nemo', 'Adventure'), ('Finding Nemo', 'Comedy'),
('Shrek', 'Animation'), ('Shrek', 'Comedy'), ('Shrek', 'Fantasy'),
('Coco', 'Animation'), ('Coco', 'Fantasy'), ('Coco', 'Adventure'),
('The Lord of the Rings: The Fellowship of the Ring', 'Fantasy'), ('The Lord of the Rings: The Fellowship of the Ring', 'Adventure'), ('The Lord of the Rings: The Fellowship of the Ring', 'Action'),
('Harry Potter and the Philosopher''s Stone', 'Fantasy'), ('Harry Potter and the Philosopher''s Stone', 'Adventure'),
('Pirates of the Caribbean: The Curse of the Black Pearl', 'Adventure'), ('Pirates of the Caribbean: The Curse of the Black Pearl', 'Fantasy'), ('Pirates of the Caribbean: The Curse of the Black Pearl', 'Action'),
('Mad Max: Fury Road', 'Action'), ('Mad Max: Fury Road', 'Sci-Fi'), ('Mad Max: Fury Road', 'Adventure'),
('Avengers: Endgame', 'Action'), ('Avengers: Endgame', 'Sci-Fi'), ('Avengers: Endgame', 'Adventure'),
('Guardians of the Galaxy', 'Action'), ('Guardians of the Galaxy', 'Sci-Fi'), ('Guardians of the Galaxy', 'Comedy'),
('Dune', 'Sci-Fi'), ('Dune', 'Adventure'), ('Dune', 'Drama'),
('Blade Runner 2049', 'Sci-Fi'), ('Blade Runner 2049', 'Thriller'),
('The Notebook', 'Romance'), ('The Notebook', 'Drama'),
('Titanic', 'Romance'), ('Titanic', 'Drama'),

-- ---------- Ticket types ----------
INSERT INTO ticket_types (ticket_type_name, min_age) VALUES
    ('Adult', 18),
    ('Child', NULL),
    ('Senior', 65);

-- ---------- Halls ----------
INSERT INTO halls (hall_name, is_mystery_hall) VALUES
    ('Hall 1', FALSE),
    ('Hall 2', FALSE),
    ('Hall 3', TRUE);

-- ---------- Seats (8 rows A-H x 12 seats in every hall) ----------
INSERT INTO seats (hall_id, `row_number`, seat_number)
SELECT hall.hall_id, seat_rows.`row_number`, seat_numbers.seat_number
FROM halls AS hall
CROSS JOIN (
    SELECT 'A' AS `row_number` UNION ALL SELECT 'B' UNION ALL
    SELECT 'C' UNION ALL SELECT 'D' UNION ALL
    SELECT 'E' UNION ALL SELECT 'F' UNION ALL
    SELECT 'G' UNION ALL SELECT 'H'
) AS seat_rows
CROSS JOIN (
    SELECT 1 AS seat_number UNION ALL SELECT 2 UNION ALL
    SELECT 3 UNION ALL SELECT 4 UNION ALL
    SELECT 5 UNION ALL SELECT 6 UNION ALL
    SELECT 7 UNION ALL SELECT 8 UNION ALL
    SELECT 9 UNION ALL SELECT 10 UNION ALL
    SELECT 11 UNION ALL SELECT 12
) AS seat_numbers;

-- ---------- Screenings (fixed period: 16.12.2026 - 04.01.2027) ----------
-- 20 days x 3 halls x 3 slots (13:00, 16:00, 19:00) = 180 screenings.
-- Movies 1-10 rotate so that no movie repeats within a single day.
-- The longest of these movies (Interstellar, 169 min) fits into the 3-hour
-- slot and ends at 21:49 at the latest, before closing time.
INSERT INTO screenings (movie_id, hall_id, start_time, end_time, screening_type, status)
SELECT
    movie.movie_id,
    hall.hall_id,
    TIMESTAMP(cal.show_date, slot.show_time),
    DATE_ADD(TIMESTAMP(cal.show_date, slot.show_time), INTERVAL movie.movie_duration MINUTE),
    'regular',
    'scheduled'
FROM (
    SELECT nums.n, DATE_ADD('2026-12-16', INTERVAL nums.n DAY) AS show_date
    FROM (
        SELECT ones.x + tens.x * 10 AS n
        FROM (SELECT 0 AS x UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
              UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) AS ones
        CROSS JOIN (SELECT 0 AS x UNION ALL SELECT 1) AS tens
    ) AS nums
    WHERE nums.n <= 19            -- 16.12.2026 + 19 days = 04.01.2027
) AS cal
CROSS JOIN (
    SELECT 0 AS slot_no, '13:00:00' AS show_time
    UNION ALL SELECT 1, '16:00:00'
    UNION ALL SELECT 2, '19:00:00'
) AS slot
INNER JOIN halls AS hall
    ON hall.is_active = 1
INNER JOIN MOVIES AS movie
    ON movie.movie_id = MOD(cal.n * 9 + (hall.hall_id - 1) * 3 + slot.slot_no, 10) + 1
   AND movie.movie_is_available = 1;

-- ---------- Ticket prices for every screening ----------
INSERT INTO screening_ticket_prices (screening_id, ticket_type_id, ticket_price)
SELECT
    screening.screening_id,
    ticket_type.ticket_type_id,
    CASE ticket_type.ticket_type_name
        WHEN 'Adult'  THEN 115.00
        WHEN 'Child'  THEN 75.00
        WHEN 'Senior' THEN 85.00
    END
FROM screenings AS screening
CROSS JOIN ticket_types AS ticket_type;

-- ---------- Food and drinks ----------
INSERT INTO food_drinks_categories (category_name) VALUES
    ('popcorn'),
    ('snacks'),
    ('drinks');

INSERT INTO food_drinks_products
    (title, description, image_url, price, category_id, display_order)
SELECT demo.title, demo.description, demo.image_url, demo.price, c.category_id, demo.display_order
FROM (
    SELECT 'Classic Popcorn' AS title,
           'Freshly popped, lightly salted cinema popcorn.' AS description,
           'https://images.unsplash.com/photo-1578849278619-e73505e9610f?auto=format&fit=crop&w=900&q=85' AS image_url,
           45.00 AS price, 'popcorn' AS category_name, 1 AS display_order
    UNION ALL SELECT 'Caramel Popcorn',
           'Sweet, crunchy popcorn with a rich caramel coating.',
           'https://images.unsplash.com/photo-1585647347483-22b66260dfff?auto=format&fit=crop&w=900&q=85',
           50.00, 'popcorn', 2
    UNION ALL SELECT 'Nachos',
           'Crispy tortilla chips served with warm cheese dip.',
           'https://images.unsplash.com/photo-1513456852971-30c0b8199d4d?auto=format&fit=crop&w=900&q=85',
           55.00, 'snacks', 1
    UNION ALL SELECT 'Hot Dog',
           'A classic cinema hot dog with your choice of sauce.',
           'https://commons.wikimedia.org/wiki/Special:FilePath/Hotdog_-_Evan_Swigart.jpg?width=900',
           60.00, 'snacks', 2
    UNION ALL SELECT 'Candy Mix',
           'A colourful mix of sweet cinema treats.',
           'https://commons.wikimedia.org/wiki/Special:FilePath/%C3%84ss%C3%A4_Mix.jpg?width=900',
           35.00, 'snacks', 3
    UNION ALL SELECT 'Ice Cream',
           'A cool and creamy treat for your movie night.',
           'https://images.unsplash.com/photo-1563805042-7684c019e1cb?auto=format&fit=crop&w=900&q=85',
           40.00, 'snacks', 4
    UNION ALL SELECT 'Coca-Cola Large',
           'Ice cold. The classic cinema drink.',
           'https://images.unsplash.com/photo-1554866585-cd94860890b7?auto=format&fit=crop&w=900&q=85',
           40.00, 'drinks', 1
    UNION ALL SELECT 'Fanta Orange',
           'Cold, fizzy, and refreshing.',
           'https://images.unsplash.com/photo-1624517452488-04869289c4ca?auto=format&fit=crop&w=900&q=85',
           35.00, 'drinks', 2
    UNION ALL SELECT 'Still Water',
           'Cold still water, 50cl.',
           'https://images.unsplash.com/photo-1548839140-29a749e1cf4d?auto=format&fit=crop&w=900&q=85',
           20.00, 'drinks', 3
) AS demo
JOIN food_drinks_categories c ON c.category_name = demo.category_name;

-- ---------- Site content ----------
INSERT INTO site_settings (
    settings_id,
    company_description,
    contact_address,
    contact_phone,
    contact_email
) VALUES (
    1,
    'We wanted to create a different kind of cinema experience. Instead of spending forever deciding what to watch, what if the cinema could make the choice for you? That idea became Mystery Cinema: a place where you can book a film the normal way or hand over control and let the surprise be part of the experience.',
    'Spangsbjergvej 1, 6700 Esbjerg, Denmark',
    '+45 70 12 34 56',
    'hej@mysterycinema.dk'
);

INSERT INTO site_opening_hours (day_of_week, opens_at, closes_at, is_closed) VALUES
(1, '13:00:00', '23:00:00', 0),
(2, '13:00:00', '23:00:00', 0),
(3, '13:00:00', '23:00:00', 0),
(4, '13:00:00', '23:00:00', 0),
(5, '12:00:00', '01:00:00', 0),
(6, '12:00:00', '01:00:00', 0),
(7, '12:00:00', '01:00:00', 0);

-- ============================================================
-- Done. Quick check: movies per genre
-- ============================================================
SELECT g.genre_name, COUNT(mg.movie_id) AS movies
FROM GENRES g
LEFT JOIN MOVIE_GENRES mg ON mg.genre_id = g.genre_id
GROUP BY g.genre_id, g.genre_name
ORDER BY movies DESC;

-- ============================================================
-- POSTERS FIX!
-- ============================================================

UPDATE MOVIES
SET movie_poster_url = CASE movie_title
    WHEN 'The Godfather' THEN 'https://image.tmdb.org/t/p/w500/3bhkrj58Vtu7enYsRolD1fZdja1.jpg'
    WHEN 'Fight Club' THEN 'https://image.tmdb.org/t/p/w500/pB8BM7pdSp6B6Ih7QZ4DrQ3PmJK.jpg'
    WHEN 'The Shawshank Redemption' THEN 'https://image.tmdb.org/t/p/w500/q6y0Go1tsGEsmtFryDOJo3dEmqu.jpg'
    WHEN 'Se7en' THEN 'https://m.media-amazon.com/images/M/MV5BOTUwODM5MTctZjczMi00OTk4LTg3NWUtNmVhMTAzNTNjYjcyXkEyXkFqcGdeQXVyNjU0OTQ0OTY@._V1_SX300.jpg'
    WHEN 'The Silence of the Lambs' THEN 'https://m.media-amazon.com/images/M/MV5BNjNhZTk0ZmEtNjJhMi00YzFlLWE1MmEtYzM1M2ZmMGMwMTU4XkEyXkFqcGdeQXVyNjU0OTQ0OTY@._V1_SX300.jpg'
    WHEN 'Get Out' THEN 'https://m.media-amazon.com/images/M/MV5BMjUxMDQwNjcyNl5BMl5BanBnXkFtZTgwNzcwMzc0MTI@._V1_SX300.jpg'
    WHEN 'A Quiet Place' THEN 'https://m.media-amazon.com/images/M/MV5BMjI0MDMzNTQ0M15BMl5BanBnXkFtZTgwMTM5NzM3NDM@._V1_SX300.jpg'
    WHEN 'The Conjuring' THEN 'https://image.tmdb.org/t/p/w500/wVYREutTvI2tmxr6ujrHT704wGF.jpg'
    WHEN 'Hereditary' THEN 'https://m.media-amazon.com/images/M/MV5BOTU5MDg3OGItZWQ1Ny00ZGVmLTg2YTUtMzBkYzQ1YWIwZjlhXkEyXkFqcGdeQXVyNTAzMTY4MDA@._V1_SX300.jpg'
    WHEN 'Toy Story' THEN 'https://m.media-amazon.com/images/M/MV5BMDU2ZWJlMjktMTRhMy00ZTA5LWEzNDgtYmNmZTEwZTViZWJkXkEyXkFqcGdeQXVyNDQ2OTk4MzI@._V1_SX300.jpg'
    WHEN 'Finding Nemo' THEN 'https://image.tmdb.org/t/p/w500/5lc6nQc0VhWFYFbNv016xze8Jvy.jpg'
    WHEN 'Shrek' THEN 'https://image.tmdb.org/t/p/w500/iB64vpL3dIObOtMZgX3RqdVdQDc.jpg'
    WHEN 'Coco' THEN 'https://m.media-amazon.com/images/M/MV5BYjQ5NjM0Y2YtNjZkNC00ZDhkLWJjMWItN2QyNzFkMDE3ZjAxXkEyXkFqcGdeQXVyODIxMzk5NjA@._V1_SX300.jpg'
    WHEN 'The Lord of the Rings: The Fellowship of the Ring' THEN 'https://m.media-amazon.com/images/M/MV5BN2EyZjM3NzUtNWUzMi00MTgxLWI0NTctMzY4M2VlOTdjZWRiXkEyXkFqcGdeQXVyNDUzOTQ5MjY@._V1_SX300.jpg'
    WHEN 'Harry Potter and the Philosopher''s Stone' THEN 'https://image.tmdb.org/t/p/w500/wuMc08IPKEatf9rnMNXvIDxqP4W.jpg'
    WHEN 'Pirates of the Caribbean: The Curse of the Black Pearl' THEN 'https://m.media-amazon.com/images/M/MV5BNGYyZGM5MGMtYTY2Ni00M2Y1LWIzNjQtYWUzM2VlNGVhMDNhXkEyXkFqcGdeQXVyMTMxODk2OTU@._V1_SX300.jpg'
    WHEN 'Mad Max: Fury Road' THEN 'https://m.media-amazon.com/images/M/MV5BN2EwM2I5OWMtMGQyMi00Zjg1LWJkNTctZTdjYTA4OGUwZjMyXkEyXkFqcGdeQXVyMTMxODk2OTU@._V1_SX300.jpg'
    WHEN 'Avengers: Endgame' THEN 'https://m.media-amazon.com/images/M/MV5BMTc5MDE2ODcwNV5BMl5BanBnXkFtZTgwMzI2NzQ2NzM@._V1_SX300.jpg'
    WHEN 'Guardians of the Galaxy' THEN 'https://m.media-amazon.com/images/M/MV5BMTAwMjU5OTgxNjZeQTJeQWpwZ15BbWU4MDUxNDYxODEx._V1_SX300.jpg'
    WHEN 'Dune' THEN 'https://m.media-amazon.com/images/M/MV5BN2FjNmEyNWMtYzM0ZS00NjIyLTg5YzYtYThlMGVjNzE1OGViXkEyXkFqcGdeQXVyMTkxNjUyNQ@@._V1_SX300.jpg'
    WHEN 'Blade Runner 2049' THEN 'https://m.media-amazon.com/images/M/MV5BNzA1Njg4NzYxOV5BMl5BanBnXkFtZTgwODk5NjU3MzI@._V1_SX300.jpg'
    WHEN 'The Notebook' THEN 'https://m.media-amazon.com/images/M/MV5BMTk3OTM5Njg5M15BMl5BanBnXkFtZTYwMzA0ODI3._V1_SX300.jpg'
    WHEN 'Titanic' THEN 'https://image.tmdb.org/t/p/w500/9xjZS2rlVxm8SFx8kPC3aIGCOYQ.jpg'
    WHEN 'Crazy Rich Asians' THEN 'https://image.tmdb.org/t/p/w500/1XxL4LJ5WHdrcYcihEZUCgNCpAW.jpg'
    WHEN 'Superbad' THEN 'https://image.tmdb.org/t/p/w500/ek8e8txUyUwd2BNqj6lFEerJfbq.jpg'
    WHEN 'Knives Out' THEN 'https://m.media-amazon.com/images/M/MV5BMGUwZjliMTAtNzAxZi00MWNiLWE2NzgtZGUxMGQxZjhhNDRiXkEyXkFqcGdeQXVyNjU1NzU3MzE@._V1_SX300.jpg'
    WHEN 'Gone Girl' THEN 'https://m.media-amazon.com/images/M/MV5BMTk0MDQ3MzAzOV5BMl5BanBnXkFtZTgwNzU1NzE3MjE@._V1_SX300.jpg'
    WHEN 'Amélie' THEN 'https://m.media-amazon.com/images/M/MV5BNDg4NjM1YjMtYmNhZC00MjM0LWFiZmYtNGY1YjA3MzZmODc5XkEyXkFqcGdeQXVyNDk3NzU2MTQ@._V1_SX300.jpg'
    WHEN 'Jurassic Park' THEN 'https://m.media-amazon.com/images/M/MV5BMjM2MDgxMDg0Nl5BMl5BanBnXkFtZTgwNTM2OTM5NDE@._V1_SX300.jpg'
    WHEN 'Back to the Future' THEN 'https://image.tmdb.org/t/p/w500/vN5B5WgYscRGcQpVhHl6p9DDTP0.jpg'
    WHEN 'Mean Girls' THEN 'https://m.media-amazon.com/images/M/MV5BMjE1MDQ4MjI1OV5BMl5BanBnXkFtZTcwNzcwODAzMw@@._V1_SX300.jpg'
    WHEN 'Prisoners' THEN 'https://m.media-amazon.com/images/M/MV5BMTg0NTIzMjQ1NV5BMl5BanBnXkFtZTcwNDc3MzM5OQ@@._V1_SX300.jpg'
    WHEN 'Whiplash' THEN 'https://m.media-amazon.com/images/M/MV5BOTA5NDZlZGUtMjAxOS00YTRkLTkwYmMtYWQ0NWEwZDZiNjEzXkEyXkFqcGdeQXVyMTMxODk2OTU@._V1_SX300.jpg'
    WHEN 'Joker' THEN 'https://m.media-amazon.com/images/M/MV5BNGVjNWI4ZGUtNzE0MS00YTJmLWE0ZDctN2ZiYTk2YmI3NTYyXkEyXkFqcGdeQXVyMTkxNjUyNQ@@._V1_SX300.jpg'
    ELSE movie_poster_url
END
WHERE movie_title IN (
    'The Godfather', 'Fight Club', 'The Shawshank Redemption', 'Se7en',
    'The Silence of the Lambs', 'Get Out', 'A Quiet Place', 'The Conjuring',
    'Hereditary', 'Toy Story', 'Finding Nemo', 'Shrek', 'Coco',
    'The Lord of the Rings: The Fellowship of the Ring',
    'Harry Potter and the Philosopher''s Stone',
    'Pirates of the Caribbean: The Curse of the Black Pearl',
    'Mad Max: Fury Road', 'Avengers: Endgame', 'Guardians of the Galaxy',
    'Dune', 'Blade Runner 2049', 'The Notebook', 'Titanic',
    'Crazy Rich Asians', 'Superbad', 'Knives Out', 'Gone Girl', 'Amélie',
    'Jurassic Park', 'Back to the Future', 'Mean Girls', 'Prisoners',
    'Whiplash', 'Joker'
);
-- ============================================================
-- SCREENINGS FIX!
-- ============================================================


INSERT INTO screenings
    (movie_id, hall_id, start_time, end_time, screening_type, status)
WITH RECURSIVE dates AS (
    SELECT DATE('2026-12-14') AS show_date
    UNION ALL
    SELECT DATE_ADD(show_date, INTERVAL 1 DAY)
    FROM dates
    WHERE show_date < '2026-12-21'
),
slots AS (
    SELECT '13:00:00' AS show_time
    UNION ALL SELECT '16:00:00'
    UNION ALL SELECT '19:00:00'
)
SELECT
    m.movie_id,
    h.hall_id,
    TIMESTAMP(d.show_date, s.show_time),
    DATE_ADD(
        TIMESTAMP(d.show_date, s.show_time),
        INTERVAL m.movie_duration MINUTE
    ),
    'regular',
    'scheduled'
FROM MOVIES m
CROSS JOIN dates d
CROSS JOIN slots s
CROSS JOIN halls h
WHERE m.movie_title = 'A Quiet Place'
  AND m.movie_is_available = 1
  AND h.is_active = 1;


INSERT INTO screening_ticket_prices
    (screening_id, ticket_type_id, ticket_price)
SELECT
    s.screening_id,
    t.ticket_type_id,
    CASE t.ticket_type_name
        WHEN 'Adult'  THEN 115.00
        WHEN 'Child'  THEN 75.00
        WHEN 'Senior' THEN 85.00
    END
FROM screenings s
JOIN MOVIES m
    ON m.movie_id = s.movie_id
CROSS JOIN ticket_types t
WHERE m.movie_title = 'A Quiet Place'
  AND DATE(s.start_time) BETWEEN '2026-12-14' AND '2026-12-21'
  AND s.screening_type = 'regular'
  AND s.status = 'scheduled';

