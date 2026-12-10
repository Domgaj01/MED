<?php

require_once __DIR__ . "/AdminPageController.php";
require_once __DIR__ . "/BookingOverviewManager.php";

class BookingsAdminController extends AdminPageController
{
    public array $bookings = [];

    private BookingOverviewManager $bookingOverviewManager;

    public function __construct(mysqli $connection)
    {
        parent::__construct($connection);

        $this->bookingOverviewManager = new BookingOverviewManager($connection);

        try {
            $this->bookings = $this->bookingOverviewManager->getLatest();
        } catch (mysqli_sql_exception $exception) {
            error_log("Booking overview load failed: " . $exception->getMessage());
            http_response_code(500);
            $this->error = "Could not load bookings. Check the server log for details.";
        }
    }
}
