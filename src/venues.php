<?php
require_once __DIR__ . "/parts/db.php";
require_once __DIR__ . "/classes/AdminPageController.php";
require_once __DIR__ . "/classes/SiteContentManager.php";

$contentManager = new SiteContentManager($conn);
$siteSettings = $contentManager->getSettings();
$halls = $contentManager->getActiveHallsWithCapacity();
$screeningsByHall = $contentManager->getNextScreeningsByHall();
include __DIR__ . "/header.php";
?>

<main>
    <section class="border-b border-white/10 bg-[#181818] px-6 py-16 sm:py-20">
        <div class="mx-auto max-w-6xl">
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-accent">Visit Mystery Cinema</p>
            <h1 class="mt-3 text-4xl font-black uppercase tracking-[-0.04em] sm:text-5xl">Our cinema halls</h1>
            <p class="mt-5 max-w-3xl text-base leading-7 text-white/65">
                <?= nl2br(AdminPageController::escape($siteSettings["company_description"])) ?>
            </p>
            <?php if ($siteSettings["contact_address"] !== ""): ?>
                <address class="mt-5 text-sm not-italic text-white/70">
                    <?= nl2br(AdminPageController::escape($siteSettings["contact_address"])) ?>
                </address>
            <?php endif; ?>
        </div>
    </section>

    <section class="px-6 py-16 sm:py-20" aria-labelledby="halls-title">
        <div class="mx-auto max-w-6xl">
            <div class="mb-8">
                <h2 class="text-2xl font-bold sm:text-3xl" id="halls-title">Our screening rooms</h2>
                <p class="mt-2 text-sm text-white/60">
                    Explore the active halls available for screenings.
                </p>
            </div>

            <?php if ($halls === []): ?>
                <p class="rounded-xl border border-white/10 p-5 text-sm text-white/60">
                    No cinema halls are currently available.
                </p>
            <?php else: ?>
                <ul class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    <?php foreach ($halls as $hall): ?>
                        <?php $isMysteryHall = (int) $hall["is_mystery_hall"] === 1; ?>
                        <li class="rounded-2xl border border-white/10 bg-white/[0.03] p-6">
                            <p class="text-xs font-bold uppercase tracking-[0.14em] text-accent">
                                <?= $isMysteryHall ? "Mystery Cinema hall" : "Screening hall" ?>
                            </p>
                            <h3 class="mt-3 text-xl font-bold">
                                <?= AdminPageController::escape($hall["hall_name"]) ?>
                            </h3>
                            <p class="mt-3 text-sm text-white/60">
                                <?= (int) $hall["seat_capacity"] ?>
                                <?= (int) $hall["seat_capacity"] === 1 ? "active seat" : "active seats" ?>
                            </p>
                            <div class="mt-6 border-t border-white/10 pt-5">
                                <h4 class="text-sm font-bold">Next showtimes you can book</h4>
                                <?php $hallScreenings = $screeningsByHall[(int) $hall["hall_id"]] ?? []; ?>
                                <?php if ($hallScreenings === []): ?>
                                    <p class="mt-3 text-sm text-white/55">No upcoming showtimes are available to book right now.</p>
                                <?php else: ?>
                                    <ul class="mt-3 space-y-3">
                                        <?php foreach ($hallScreenings as $screening): ?>
                                            <?php
                                            $screeningTimestamp = strtotime($screening["start_time"]);
                                            $screeningDate = date("D, j M", $screeningTimestamp);
                                            $screeningTime = date("H:i", $screeningTimestamp);

                                            if ($isMysteryHall) {
                                                // Mystery hall: never reveal the film.
                                                // The customer has to create a mystery match first.
                                                $bookingUrl = "mystery.php";
                                                $displayTitle = "Mystery Movie";
                                                $ariaLabel = "Book a mystery movie on " . $screeningDate . " at " . $screeningTime;
                                            } else {
                                                $bookingUrl = "book-tickets.php?" . http_build_query([
                                                    "movie_id" => (int) $screening["movie_id"],
                                                    "date" => date("Y-m-d", $screeningTimestamp),
                                                    "screening_id" => (int) $screening["screening_id"],
                                                ]);
                                                $displayTitle = (string) $screening["movie_title"];
                                                $ariaLabel = "Book " . $displayTitle . " on " . $screeningDate . " at " . $screeningTime;
                                            }
                                            ?>
                                            <li>
                                                <a
                                                    class="block rounded-lg border border-white/10 px-4 py-3 transition-colors hover:border-accent/60 hover:bg-white/[0.04]"
                                                    href="<?= AdminPageController::escape($bookingUrl) ?>"
                                                    aria-label="<?= AdminPageController::escape($ariaLabel) ?>"
                                                >
                                                    <span class="block font-semibold"><?= AdminPageController::escape($displayTitle) ?></span>
                                                    <span class="mt-1 block text-sm text-white/60"><?= AdminPageController::escape($screeningDate) ?> · <?= AdminPageController::escape($screeningTime) ?></span>
                                                </a>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <a
                class="mt-8 inline-flex rounded-lg bg-accent px-5 py-3 text-sm font-bold text-white transition-colors hover:bg-accent-dark"
                href="./movies.php"
            >Explore all movies</a>
        </div>
    </section>
</main>

<?php include __DIR__ . "/footer.php"; ?>