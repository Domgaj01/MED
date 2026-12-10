<?php

require_once __DIR__ . "/AdminPageController.php";
require_once __DIR__ . "/BookingOverviewManager.php";

class BookingsAdminController extends AdminPageController
{
    public array $bookings = [];
    public string $search = "";

    private BookingOverviewManager $bookingOverviewManager;

    public function __construct(mysqli $connection, array $query)
    {
        parent::__construct($connection);

        $this->bookingOverviewManager = new BookingOverviewManager($connection);
        $searchInput = $query["search"] ?? "";
        if (!is_string($searchInput)) {
            http_response_code(400);
            $this->error = "Invalid booking search.";
            return;
        }

        $this->search = trim($searchInput);
        if (mb_strlen($this->search, "UTF-8") > 100) {
            http_response_code(400);
            $this->error = "Search must be 100 characters or fewer.";
            return;
        }

        try {
            $this->bookings = $this->bookingOverviewManager->getLatest($this->search);
        } catch (mysqli_sql_exception $exception) {
            error_log("Booking overview load failed: " . $exception->getMessage());
            http_response_code(500);
            $this->error = "Could not load bookings. Check the server log for details.";
        }
    }
}
