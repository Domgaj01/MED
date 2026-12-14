<?php

require_once __DIR__ . "/AdminPageController.php";
require_once __DIR__ . "/MysteryGenreManager.php";
require_once __DIR__ . "/MysteryMovieManager.php";

class MysteryCinemaController extends AdminPageController
{
    private mysqli $db;
    private MysteryGenreManager $genreManager;
    private MysteryMovieManager $movieManager;

    private array $genres = [];
    private array $selectedGenreIds = [];
    private array $movies = [];
    private array $selectedMovieIds = [];
    private ?array $matchedMovie = null;

    public function __construct(
        mysqli $connection,
        array $get,
        array $post,
        string $requestMethod
    ) {
        parent::__construct(
            $connection,
            $get,
            $post,
            $requestMethod
        );

        $this->db = $connection;
        $this->genreManager = new MysteryGenreManager($connection);
        $this->movieManager = new MysteryMovieManager($connection);

        $this->genres = $this->genreManager->getAll();

        $this->selectedGenreIds = $_SESSION["mystery_genre_ids"] ?? [];

        if ($requestMethod === "POST") {
            $this->handleGenreSelection($post);
        }

        // Load movies based on selected genres.
        if (!empty($this->selectedGenreIds)) {
            $this->movies = $this->movieManager->getByGenres(
                $this->selectedGenreIds
            );
        }

        // Load previously selected movies.
        $this->selectedMovieIds = $_SESSION["mystery_movie_ids"] ?? [];

        if ($requestMethod === "POST") {
            $this->handleMovieSelection($post);
            $this->handleCreateMatch($post);
        }

        // Load previously created match.
        $matchedMovieId = $_SESSION["mystery_match_movie_id"] ?? null;

        if ($matchedMovieId !== null) {
            foreach ($this->movies as $movie) {
                if ((int) $movie["movie_id"] === (int) $matchedMovieId) {
                    $this->matchedMovie = $movie;
                    break;
                }
            }
        }
    }

    /**
     * Handles genre selection.
     */
    private function handleGenreSelection(array $post): void
    {
        if (($post["action"] ?? "") !== "select_genres") {
            return;
        }

        if (!$this->verifyCsrfToken($post)) {
            return;
        }

        $genreIds = $post["genre_ids"] ?? [];

        if (!is_array($genreIds) || empty($genreIds)) {
            $this->error = "Vyber aspoň jeden žáner.";
            return;
        }

        $validGenreIds = [];
        $validGenreNames = [];

        foreach ($genreIds as $genreId) {
            $genreId = filter_var($genreId, FILTER_VALIDATE_INT);

            if ($genreId === false || $genreId <= 0) {
                $this->error = "Výber obsahuje neplatný žáner.";
                return;
            }

            $genre = $this->genreManager->findById($genreId);

            if ($genre === null) {
                $this->error = "Jeden z vybraných žánrov neexistuje.";
                return;
            }

            if (!in_array($genreId, $validGenreIds, true)) {
                $validGenreIds[] = $genreId;
                $validGenreNames[] = $genre["genre_name"];
            }
        }

        if (empty($validGenreIds)) {
            $this->error = "Vyber aspoň jeden platný žáner.";
            return;
        }

        $_SESSION["mystery_genre_ids"] = $validGenreIds;
        $_SESSION["mystery_genre_names"] = $validGenreNames;

        // Reset movie selection and previous match when genres change.
        unset(
            $_SESSION["mystery_movie_ids"],
            $_SESSION["mystery_match_movie_id"]
        );

        $this->selectedGenreIds = $validGenreIds;
        $this->selectedMovieIds = [];
        $this->matchedMovie = null;

        $this->message = "Your favourite genres have been saved successfully.";
    }

    /**
     * Handles selection of exactly three movies.
     */
    private function handleMovieSelection(array $post): void
    {
        if (($post["action"] ?? "") !== "select_movies") {
            return;
        }

        if (!$this->verifyCsrfToken($post)) {
            return;
        }

        $movieIds = $post["movie_ids"] ?? [];

        if (!is_array($movieIds) || count($movieIds) !== 3) {
            $this->error = "Vyber presne 3 filmy.";
            return;
        }

        $validMovieIds = [];

        foreach ($movieIds as $movieId) {
            $movieId = filter_var($movieId, FILTER_VALIDATE_INT);

            if ($movieId === false || $movieId <= 0) {
                $this->error = "Výber obsahuje neplatný film.";
                return;
            }

            if (!in_array($movieId, $validMovieIds, true)) {
                $validMovieIds[] = $movieId;
            }
        }

        if (count($validMovieIds) !== 3) {
            $this->error = "Vyber presne 3 rôzne filmy.";
            return;
        }

        // Check whether all selected movies are available
        // and belong to the genres selected by the user.
        $availableMovieIds = array_map(
            fn($movie) => (int) $movie["movie_id"],
            $this->movies
        );

        foreach ($validMovieIds as $movieId) {
            if (!in_array($movieId, $availableMovieIds, true)) {
                $this->error = "Jeden z vybraných filmov nie je dostupný.";
                return;
            }
        }

        $_SESSION["mystery_movie_ids"] = $validMovieIds;
        unset($_SESSION["mystery_match_movie_id"]);

        $this->selectedMovieIds = $validMovieIds;
        $this->matchedMovie = null;

        $this->message = "Your favourite films have been saved successfully.";
    }

    /**
     * IDs of movies that have at least one upcoming bookable screening
     * in a mystery hall (same time window as the booking page: today + 7 days).
     */
    private function getMovieIdsWithMysteryScreenings(): array
    {
        $result = $this->db->query(
            "SELECT DISTINCT screening.movie_id
             FROM screenings AS screening
             INNER JOIN halls AS hall
                ON hall.hall_id = screening.hall_id
               AND hall.is_active = 1
               AND hall.is_mystery_hall = 1
             INNER JOIN MOVIES AS movie
                ON movie.movie_id = screening.movie_id
               AND movie.movie_is_available = 1
             WHERE screening.status = 'scheduled'
               AND screening.start_time >= CURRENT_TIMESTAMP
               AND screening.start_time < CURRENT_DATE + INTERVAL 8 DAY"
        );

        $movieIds = [];

        while ($row = $result->fetch_assoc()) {
            $movieIds[] = (int) $row["movie_id"];
        }

        $result->free();

        return $movieIds;
    }

    /**
     * Creates a mystery match from available movies,
     * excluding the user's three favourite movies and
     * only choosing movies that can actually be booked
     * as a mystery screening.
     */
    private function handleCreateMatch(array $post): void
    {
        if (($post["action"] ?? "") !== "create_match") {
            return;
        }

        if (!$this->verifyCsrfToken($post)) {
            return;
        }

        if (count($this->selectedMovieIds) !== 3) {
            $this->error = "Najskôr vyber presne 3 obľúbené filmy.";
            return;
        }

        $movieIdsWithScreenings = $this->getMovieIdsWithMysteryScreenings();

        $candidateMovies = [];

        foreach ($this->movies as $movie) {
            $movieId = (int) $movie["movie_id"];

            if (
                !in_array($movieId, $this->selectedMovieIds, true)
                && in_array($movieId, $movieIdsWithScreenings, true)
            ) {
                $candidateMovies[] = $movie;
            }
        }

        if (empty($candidateMovies)) {
            $this->error = "You don't have any available movies for a Mystery Match. Please select different favourite movies.";
            return;
        }

        $randomIndex = array_rand($candidateMovies);
        $matchedMovie = $candidateMovies[$randomIndex];

        $_SESSION["mystery_match_movie_id"] = (int) $matchedMovie["movie_id"];

        $this->matchedMovie = $matchedMovie;
        $this->message = "Your Mystery Match has been created!";
    }

    public function getGenres(): array
    {
        return $this->genres;
    }

    public function getSelectedGenreIds(): array
    {
        return $this->selectedGenreIds;
    }

    public function getMovies(): array
    {
        return $this->movies;
    }

    public function getSelectedMovieIds(): array
    {
        return $this->selectedMovieIds;
    }

    public function getMatchedMovie(): ?array
    {
        return $this->matchedMovie;
    }
}