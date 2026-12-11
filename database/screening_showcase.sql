INSERT INTO ticket_types (ticket_type_name, min_age)
VALUES
    ('Adult', 18),
    ('Child', NULL),
    ('Senior', 65)
ON DUPLICATE KEY UPDATE min_age = VALUES(min_age);

INSERT INTO halls (hall_name, is_mystery_hall)
VALUES
    ('Hall 1', FALSE),
    ('Hall 2', FALSE),
    ('Hall 3', TRUE)
ON DUPLICATE KEY UPDATE hall_name = VALUES(hall_name);

INSERT INTO seats (hall_id, `row_number`, seat_number)
SELECT hall.hall_id, seat_rows.row_number, seat_numbers.seat_number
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
) AS seat_numbers
WHERE hall.hall_name IN ('Hall 1', 'Hall 2', 'Hall 3')
  AND NOT EXISTS (
      SELECT 1
      FROM seats AS existing_seat
      WHERE existing_seat.hall_id = hall.hall_id
        AND existing_seat.`row_number` = seat_rows.row_number
        AND existing_seat.seat_number = seat_numbers.seat_number
  );

INSERT INTO screenings (
    movie_id,
    hall_id,
    start_time,
    end_time,
    screening_type,
    status
)
SELECT
    movie.movie_id,
    hall.hall_id,
    TIMESTAMP(
        DATE_ADD(CURRENT_DATE, INTERVAL showcase.day_offset DAY),
        showcase.show_time
    ),
    DATE_ADD(
        TIMESTAMP(
            DATE_ADD(CURRENT_DATE, INTERVAL showcase.day_offset DAY),
            showcase.show_time
        ),
        INTERVAL movie.movie_duration MINUTE
    ),
    'regular',
    'scheduled'
FROM (
    SELECT 3 AS day_offset, '13:00:00' AS show_time, 'Hall 1' AS hall_name, 'Inception' AS movie_title
    UNION ALL SELECT 3, '16:00:00', 'Hall 1', 'The Matrix'
    UNION ALL SELECT 3, '16:00:00', 'Hall 2', 'The Dark Knight'
    UNION ALL SELECT 3, '19:00:00', 'Hall 3', 'Interstellar'

    UNION ALL SELECT 4, '13:00:00', 'Hall 1', 'Avatar'
    UNION ALL SELECT 4, '13:00:00', 'Hall 2', 'Forrest Gump'
    UNION ALL SELECT 4, '16:00:00', 'Hall 2', 'Parasite'
    UNION ALL SELECT 4, '16:00:00', 'Hall 3', 'Gladiator'

    UNION ALL SELECT 5, '13:00:00', 'Hall 3', 'Spirited Away'
    UNION ALL SELECT 5, '16:00:00', 'Hall 1', 'Pulp Fiction'
    UNION ALL SELECT 5, '16:00:00', 'Hall 3', 'The Dark Knight'
    UNION ALL SELECT 5, '19:00:00', 'Hall 2', 'Inception'

    UNION ALL SELECT 6, '13:00:00', 'Hall 2', 'Avatar'
    UNION ALL SELECT 6, '16:00:00', 'Hall 3', 'Forrest Gump'
    UNION ALL SELECT 6, '19:00:00', 'Hall 1', 'Interstellar'
) AS showcase
INNER JOIN MOVIES AS movie
    ON movie.movie_title = showcase.movie_title
INNER JOIN halls AS hall
    ON hall.hall_name = showcase.hall_name
WHERE movie.movie_is_available = 1
  AND hall.is_active = 1
  AND NOT EXISTS (
      SELECT 1
      FROM screenings AS existing_screening
      WHERE existing_screening.movie_id = movie.movie_id
        AND existing_screening.hall_id = hall.hall_id
        AND existing_screening.start_time = TIMESTAMP(
            DATE_ADD(CURRENT_DATE, INTERVAL showcase.day_offset DAY),
            showcase.show_time
        )
  );

INSERT INTO screening_ticket_prices (screening_id, ticket_type_id, ticket_price)
SELECT
    screening.screening_id,
    ticket_type.ticket_type_id,
    CASE ticket_type.ticket_type_name
        WHEN 'Adult' THEN 115.00
        WHEN 'Child' THEN 75.00
        WHEN 'Senior' THEN 85.00
    END
FROM (
    SELECT 3 AS day_offset, '13:00:00' AS show_time, 'Hall 1' AS hall_name, 'Inception' AS movie_title
    UNION ALL SELECT 3, '16:00:00', 'Hall 1', 'The Matrix'
    UNION ALL SELECT 3, '16:00:00', 'Hall 2', 'The Dark Knight'
    UNION ALL SELECT 3, '19:00:00', 'Hall 3', 'Interstellar'

    UNION ALL SELECT 4, '13:00:00', 'Hall 1', 'Avatar'
    UNION ALL SELECT 4, '13:00:00', 'Hall 2', 'Forrest Gump'
    UNION ALL SELECT 4, '16:00:00', 'Hall 2', 'Parasite'
    UNION ALL SELECT 4, '16:00:00', 'Hall 3', 'Gladiator'

    UNION ALL SELECT 5, '13:00:00', 'Hall 3', 'Spirited Away'
    UNION ALL SELECT 5, '16:00:00', 'Hall 1', 'Pulp Fiction'
    UNION ALL SELECT 5, '16:00:00', 'Hall 3', 'The Dark Knight'
    UNION ALL SELECT 5, '19:00:00', 'Hall 2', 'Inception'

    UNION ALL SELECT 6, '13:00:00', 'Hall 2', 'Avatar'
    UNION ALL SELECT 6, '16:00:00', 'Hall 3', 'Forrest Gump'
    UNION ALL SELECT 6, '19:00:00', 'Hall 1', 'Interstellar'
) AS showcase
INNER JOIN MOVIES AS movie
    ON movie.movie_title = showcase.movie_title
INNER JOIN halls AS hall
    ON hall.hall_name = showcase.hall_name
INNER JOIN screenings AS screening
    ON screening.movie_id = movie.movie_id
   AND screening.hall_id = hall.hall_id
   AND screening.start_time = TIMESTAMP(
       DATE_ADD(CURRENT_DATE, INTERVAL showcase.day_offset DAY),
       showcase.show_time
   )
INNER JOIN ticket_types AS ticket_type
    ON ticket_type.ticket_type_name IN ('Adult', 'Child', 'Senior')
WHERE NOT EXISTS (
    SELECT 1
    FROM screening_ticket_prices AS existing_price
    WHERE existing_price.screening_id = screening.screening_id
      AND existing_price.ticket_type_id = ticket_type.ticket_type_id
);


-- ============================================================
-- 1) Populating the MOVIES table with sample data
-- ============================================================

INSERT INTO MOVIES
    (movie_title, movie_description, movie_duration, movie_release_date, movie_age_rating, movie_language, movie_poster_url, movie_is_available, movie_created_at)
VALUES
('Gladiator', 'A betrayed Roman general fights his way through the arena to avenge his family.', 155, '2000-05-05', '15+', 'English', NULL, 1, NOW()),
('The Godfather', 'The aging head of a crime dynasty passes control to his reluctant son.', 175, '1972-03-24', '15+', 'English', NULL, 1, NOW()),
('Pulp Fiction', 'Interwoven tales of hitmen, a boxer and a gangster''s wife in Los Angeles.', 154, '1994-10-14', '15+', 'English', NULL, 1, NOW()),
('Fight Club', 'An insomniac office worker starts an underground fight club with a soap maker.', 139, '1999-10-15', '15+', 'English', NULL, 1, NOW()),
('Forrest Gump', 'A kind man with a low IQ unknowingly witnesses decades of American history.', 142, '1994-07-06', '12+', 'English', NULL, 1, NOW()),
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
('Spirited Away', 'A girl wanders into a spirit world and must work in a bathhouse to free her parents.', 125, '2001-07-20', '7+', 'Japanese', NULL, 1, NOW()),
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
('Parasite', 'A poor family schemes its way into the lives of a wealthy household.', 132, '2019-05-30', '15+', 'Korean', NULL, 1, NOW()),
('Amélie', 'A shy waitress in Paris secretly improves the lives of those around her.', 122, '2001-04-25', '12+', 'French', NULL, 1, NOW()),
('Jurassic Park', 'A theme park of cloned dinosaurs turns deadly when the security systems fail.', 127, '1993-06-11', '12+', 'English', NULL, 1, NOW()),
('Back to the Future', 'A teenager is accidentally sent to 1955 and must ensure his parents fall in love.', 116, '1985-07-03', '7+', 'English', NULL, 1, NOW()),
('Mean Girls', 'A homeschooled teen navigates the cutthroat social world of an American high school.', 97, '2004-04-30', '12+', 'English', NULL, 1, NOW()),
('Prisoners', 'A father takes matters into his own hands when his daughter and her friend go missing.', 153, '2013-09-20', '15+', 'English', NULL, 1, NOW()),
('Whiplash', 'An ambitious young drummer is pushed to his limits by a ruthless instructor.', 106, '2014-10-10', '15+', 'English', NULL, 1, NOW()),
('Joker', 'A failed comedian slides into madness and becomes a symbol of chaos in Gotham.', 122, '2019-10-04', '15+', 'English', NULL, 1, NOW());


-- ============================================================
-- 2) Populating the MOVIE_GENRES table with genres for each movie
-- ============================================================

CREATE TEMPORARY TABLE tmp_movie_genres (
    title VARCHAR(255) NOT NULL,
    genre VARCHAR(100) NOT NULL
);

INSERT INTO tmp_movie_genres (title, genre) VALUES
('Gladiator', 'Action'), ('Gladiator', 'Drama'),
('The Godfather', 'Crime'), ('The Godfather', 'Drama'),
('Pulp Fiction', 'Crime'), ('Pulp Fiction', 'Thriller'),
('Fight Club', 'Drama'), ('Fight Club', 'Thriller'),
('Forrest Gump', 'Drama'), ('Forrest Gump', 'Romance'),
('The Shawshank Redemption', 'Drama'), ('The Shawshank Redemption', 'Crime'),
('Se7en', 'Thriller'), ('Se7en', 'Crime'), ('Se7en', 'Mystery'),
('The Silence of the Lambs', 'Thriller'), ('The Silence of the Lambs', 'Horror'), ('The Silence of the Lambs', 'Crime'),
('Get Out', 'Horror'), ('Get Out', 'Thriller'), ('Get Out', 'Mystery'),
('A Quiet Place', 'Horror'), ('A Quiet Place', 'Sci-Fi'), ('A Quiet Place', 'Thriller'),
('The Conjuring', 'Horror'), ('The Conjuring', 'Thriller'),
('Hereditary', 'Horror'), ('Hereditary', 'Drama'), ('Hereditary', 'Mystery'),
('Toy Story', 'Animation'), ('Toy Story', 'Adventure'), ('Toy Story', 'Comedy'),
('Finding Nemo', 'Animation'), ('Finding Nemo', 'Adventure'), ('Finding Nemo', 'Comedy'),
('Shrek', 'Animation'), ('Shrek', 'Comedy'), ('Shrek', 'Fantasy'),
('Coco', 'Animation'), ('Coco', 'Fantasy'), ('Coco', 'Adventure'),
('Spirited Away', 'Animation'), ('Spirited Away', 'Fantasy'), ('Spirited Away', 'Adventure'),
('The Lord of the Rings: The Fellowship of the Ring', 'Fantasy'), ('The Lord of the Rings: The Fellowship of the Ring', 'Adventure'), ('The Lord of the Rings: The Fellowship of the Ring', 'Action'),
('Harry Potter and the Philosopher''s Stone', 'Fantasy'), ('Harry Potter and the Philosopher''s Stone', 'Adventure'),
('Pirates of the Caribbean: The Curse of the Black Pearl', 'Adventure'), ('Pirates of the Caribbean: The Curse of the Black Pearl', 'Fantasy'), ('Pirates of the Caribbean: The Curse of the Black Pearl', 'Action'),
('Mad Max: Fury Road', 'Action'), ('Mad Max: Fury Road', 'Sci-Fi'), ('Mad Max: Fury Road', 'Adventure'),
('Avengers: Endgame', 'Action'), ('Avengers: Endgame', 'Sci-Fi'), ('Avengers: Endgame', 'Adventure'),
('Guardians of the Galaxy', 'Action'), ('Guardians of the Galaxy', 'Sci-Fi'), ('Guardians of the Galaxy', 'Comedy'),
('Dune', 'Sci-Fi'), ('Dune', 'Adventure'), ('Dune', 'Drama'),
('Blade Runner 2049', 'Sci-Fi'), ('Blade Runner 2049', 'Thriller'), ('Blade Runner 2049', 'Mystery'),
('The Notebook', 'Romance'), ('The Notebook', 'Drama'),
('Titanic', 'Romance'), ('Titanic', 'Drama'),
('Crazy Rich Asians', 'Romance'), ('Crazy Rich Asians', 'Comedy'),
('Superbad', 'Comedy'),
('Knives Out', 'Mystery'), ('Knives Out', 'Comedy'), ('Knives Out', 'Crime'),
('Gone Girl', 'Thriller'), ('Gone Girl', 'Mystery'), ('Gone Girl', 'Drama'),
('Parasite', 'Thriller'), ('Parasite', 'Drama'), ('Parasite', 'Comedy'),
('Amélie', 'Romance'), ('Amélie', 'Comedy'),
('Jurassic Park', 'Sci-Fi'), ('Jurassic Park', 'Adventure'), ('Jurassic Park', 'Action'),
('Back to the Future', 'Sci-Fi'), ('Back to the Future', 'Comedy'), ('Back to the Future', 'Adventure'),
('Mean Girls', 'Comedy'),
('Prisoners', 'Thriller'), ('Prisoners', 'Crime'), ('Prisoners', 'Mystery'),
('Whiplash', 'Drama'),
('Joker', 'Drama'), ('Joker', 'Crime'), ('Joker', 'Thriller');

INSERT IGNORE INTO MOVIE_GENRES (movie_id, genre_id)
SELECT m.movie_id, g.genre_id
FROM tmp_movie_genres t
JOIN MOVIES m ON m.movie_title = t.title
JOIN GENRES g ON g.genre_name = t.genre;

DROP TEMPORARY TABLE tmp_movie_genres;


-- ============================================================
-- 3) Checking how many movies are associated with each genre
-- ============================================================

SELECT g.genre_name, COUNT(mg.movie_id) AS movies
FROM GENRES g
LEFT JOIN MOVIE_GENRES mg ON mg.genre_id = g.genre_id
GROUP BY g.genre_id, g.genre_name
ORDER BY movies DESC;