const moviePicker = document.getElementById("booking-movie");
if (moviePicker) {
    moviePicker.addEventListener("change", () => {
        const destination = new URL(window.location.href);
        destination.searchParams.set("movie_id", moviePicker.value);
        destination.searchParams.delete("screening_id");
        window.location.assign(destination);
    });
}

const ticketRows = Array.from(document.querySelectorAll("[data-ticket]"));
const availableSeats = Array.from(document.querySelectorAll("[data-seat]:not(:disabled)"));
const seatsById = new Map(availableSeats.map((seat) => [seat.dataset.seatId, seat]));
const selectedSeats = new Set();
const ticketCountOutput = document.getElementById("booking-ticket-count");
const ticketTotalOutput = document.getElementById("booking-total-price");
const seatCountOutput = document.getElementById("booking-seat-count");
const checkoutButton = document.getElementById("booking-checkout-button");
const checkoutStatus = document.getElementById("booking-checkout-status");
const checkoutSelectionForm = document.getElementById("checkout-selection-form");

const updateBookingSummary = () => {
    const totalTickets = ticketRows.reduce((total, row) => {
        return total + Number(row.querySelector("[data-quantity]").textContent);
    }, 0);
    const totalPrice = ticketRows.reduce((total, row) => {
        const quantity = Number(row.querySelector("[data-quantity]").textContent);
        return total + quantity * Number(row.dataset.price);
    }, 0);

    if (ticketCountOutput) {
        ticketCountOutput.textContent = String(totalTickets);
    }
    if (ticketTotalOutput) {
        const formattedTotal = totalPrice.toLocaleString("da-DK", {
            minimumFractionDigits: 0,
            maximumFractionDigits: 2
        });
        ticketTotalOutput.textContent = `${formattedTotal} DKK`;
    }
    if (seatCountOutput) {
        seatCountOutput.textContent = `(${selectedSeats.size} selected)`;
    }

    for (const row of ticketRows) {
        const quantity = Number(row.querySelector("[data-quantity]").textContent);
        const changeButtons = row.querySelectorAll("[data-quantity-change]");
        for (const button of changeButtons) {
            const change = Number(button.dataset.quantityChange);
            button.disabled = change < 0
                ? quantity === 0
                : totalTickets >= Math.min(12, availableSeats.length);
        }
    }

    if (checkoutButton) {
        checkoutButton.disabled =
            totalTickets === 0 ||
            selectedSeats.size !== totalTickets ||
            ticketRows.length === 0;
    }
};

const findSeatBlock = (clickedSeat, ticketCount) => {
    const clickedSeatNumber = Number(clickedSeat.dataset.seatNumber);
    const startSeatNumber = clickedSeatNumber - Math.floor((ticketCount - 1) / 2);
    const seatsInRow = new Map(
        availableSeats
            .filter((seat) => seat.dataset.seatRow === clickedSeat.dataset.seatRow)
            .map((seat) => [Number(seat.dataset.seatNumber), seat])
    );

    const seatBlock = Array.from({ length: ticketCount }, (_, offset) => {
        return seatsInRow.get(startSeatNumber + offset);
    });

    return seatBlock.every(Boolean) ? seatBlock : [];
};

const clearSelectedSeats = () => {
    for (const seatId of selectedSeats) {
        const seat = seatsById.get(seatId);
        seat.classList.remove("bg-accent", "text-white");
        seat.setAttribute("aria-pressed", "false");
    }
    selectedSeats.clear();
};

for (const row of ticketRows) {
    for (const button of row.querySelectorAll("[data-quantity-change]")) {
        button.addEventListener("click", () => {
            const quantity = row.querySelector("[data-quantity]");
            const nextQuantity = Number(quantity.textContent) + Number(button.dataset.quantityChange);
            quantity.textContent = String(Math.max(0, nextQuantity));
            if (checkoutStatus) {
                checkoutStatus.textContent = "";
            }
            updateBookingSummary();
        });
    }
}

for (const seat of availableSeats) {
    seat.addEventListener("click", () => {
        const ticketCount = ticketRows.reduce((total, row) => {
            return total + Number(row.querySelector("[data-quantity]").textContent);
        }, 0);

        if (ticketCount === 0) {
            if (checkoutStatus) {
                checkoutStatus.textContent = "Select tickets before choosing seats.";
            }
            return;
        }

        const seatBlock = findSeatBlock(seat, ticketCount);
        if (seatBlock.length !== ticketCount) {
            if (checkoutStatus) {
                checkoutStatus.textContent = "There aren't enough adjacent available seats in this row.";
            }
            return;
        }

        clearSelectedSeats();
        for (const selectedSeat of seatBlock) {
            selectedSeats.add(selectedSeat.dataset.seatId);
            selectedSeat.classList.add("bg-accent", "text-white");
            selectedSeat.setAttribute("aria-pressed", "true");
        }

        if (checkoutStatus) {
            checkoutStatus.textContent = "";
        }
        updateBookingSummary();
    });
}

if (checkoutButton && checkoutStatus) {
    checkoutButton.addEventListener("click", () => {
        if (!checkoutSelectionForm) {
            checkoutStatus.textContent = "Checkout is unavailable. Please try again later.";
            return;
        }

        const ticketQuantities = Object.fromEntries(
            ticketRows
                .map((row) => [row.dataset.ticketId, Number(row.querySelector("[data-quantity]").textContent)])
                .filter(([, quantity]) => quantity > 0)
        );
        document.getElementById("checkout-ticket-quantities").value = JSON.stringify(ticketQuantities);
        document.getElementById("checkout-seat-ids").value = JSON.stringify(Array.from(selectedSeats));
        checkoutSelectionForm.submit();
    });
}

updateBookingSummary();
