<?php
require_once __DIR__ . "/parts/db.php";
require_once __DIR__ . "/classes/AdminPageController.php";
require_once __DIR__ . "/classes/SiteContentManager.php";

$contentManager = new SiteContentManager($conn);
$siteSettings = $contentManager->getSettings();
$todayScreenings = $contentManager->getTodayScreenings();
$publishedNews = $contentManager->getPublishedNews();
$todayLabel = (new DateTimeImmutable("today"))->format("l, j F");

// Daily premiere: the first of today's screenings that an admin marked
// with screening_type = 'premiere'. If none is marked, the section is hidden.
$dailyPremiere = null;

foreach ($todayScreenings as $candidate) {
    if (($candidate["screening_type"] ?? "") === "premiere") {
        $dailyPremiere = $candidate;
        break;
    }
}

// Helper: link to the booking page for one screening.
function bookingUrl(array $screening): string
{
    return "book-tickets.php?movie_id=" . (int) $screening["movie_id"]
        . "&amp;date=" . AdminPageController::escape(date("Y-m-d", strtotime($screening["start_time"])))
        . "&amp;screening_id=" . (int) $screening["screening_id"];
}

include __DIR__ . '/header.php';
?>

    <main>
        <section class="hero relative isolate flex min-h-[calc(100svh-68px)] items-center justify-center overflow-hidden px-5 py-14 text-center max-[480px]:px-4 max-[480px]:py-12" id="home">
            <div class="relative z-10 mx-auto flex w-full max-w-[850px] flex-col items-center">
                <p class="mb-7 rounded-full border border-accent/30 bg-accent/10 px-[18px] py-2 text-xs font-bold uppercase tracking-[0.12em] text-accent max-[480px]:mb-6 max-[480px]:text-[10px]">
                    Esbjerg’s boldest cinema experience
                </p>

                <h1 class="text-[clamp(2.8rem,6vw,5rem)] font-black uppercase leading-[1.01] tracking-[-0.055em] text-background">
                    <span class="block">More than</span>
                    <span class="block">a movie.</span>
                    <span class="block text-accent">It’s a mystery.</span>
                </h1>

                <p class="mt-7 max-w-[760px] text-[clamp(1rem,1.55vw,1.375rem)] leading-[1.65] text-[#dedada] max-[480px]:mt-5">
                    <?= nl2br(AdminPageController::escape($siteSettings["company_description"] ?? "")) ?>
                </p>

                <div class="mt-11 flex flex-wrap items-center justify-center gap-4 max-[480px]:mt-8 max-[480px]:w-full max-[480px]:flex-col">
                    <a class="inline-flex min-h-16 items-center justify-center rounded-[14px] bg-accent px-9 text-base font-bold text-white shadow-[0_10px_35px_rgba(185,5,4,0.18)] transition-colors hover:bg-accent-dark focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-background max-[480px]:min-h-14 max-[480px]:w-full max-[480px]:max-w-[300px]" href="#mystery-cinema">
                        Try Mystery Cinema
                    </a>
                    <a class="inline-flex min-h-16 items-center justify-center rounded-[14px] border border-white/15 bg-white/10 px-9 text-base font-bold text-background transition-colors hover:bg-white/15 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-background max-[480px]:min-h-14 max-[480px]:w-full max-[480px]:max-w-[300px]" href="#today">
                        See What’s Showing
                    </a>
                </div>
            </div>
        </section>

        <?php if ($dailyPremiere !== null): ?>
            <!-- DAILY PREMIERE -->
            <section class="bg-[#0d0d0d] px-6 py-20" id="premiere" aria-labelledby="premiere-title">
                <div class="mx-auto max-w-[1200px]">
                    <p class="mb-2 text-xs font-bold uppercase tracking-[0.16em] text-accent">Daily premiere</p>
                    <h2 class="text-3xl font-black uppercase tracking-[-0.04em]" id="premiere-title">Tonight’s premiere</h2>

                    <div class="mt-6 overflow-hidden rounded-3xl border border-red-950 bg-[#1a1a1a] md:grid md:grid-cols-[260px_1fr]">

                        <div class="aspect-[2/3] bg-[#252525] md:aspect-auto">
                            <?php if (!empty($dailyPremiere["movie_poster_url"])): ?>
                                <img
                                    src="<?= AdminPageController::escape($dailyPremiere["movie_poster_url"]) ?>"
                                    alt="<?= AdminPageController::escape($dailyPremiere["movie_title"]) ?>"
                                    class="h-full w-full object-cover"
                                    loading="lazy"
                                >
                            <?php else: ?>
                                <div class="flex h-full min-h-[240px] items-center justify-center p-4 text-center text-white/30">
                                    No poster available
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="flex flex-col justify-center p-8 md:p-10">
                            <p class="text-sm font-bold text-accent">
                                <?= AdminPageController::escape(date("H:i", strtotime($dailyPremiere["start_time"]))) ?>
                                · <?= AdminPageController::escape($dailyPremiere["hall_name"] ?? "") ?>
                            </p>

                            <h3 class="mt-3 text-3xl font-black md:text-4xl">
                                <?= AdminPageController::escape($dailyPremiere["movie_title"]) ?>
                            </h3>

                            <p class="mt-2 text-sm text-white/60">
                                <?php if (!empty($dailyPremiere["movie_age_rating"])): ?>
                                    <?= AdminPageController::escape($dailyPremiere["movie_age_rating"]) ?>
                                <?php endif; ?>
                                <?php if (!empty($dailyPremiere["movie_duration"])): ?>
                                    · <?= (int) $dailyPremiere["movie_duration"] ?> min
                                <?php endif; ?>
                            </p>

                            <?php if (!empty($dailyPremiere["movie_description"])): ?>
                                <p class="mt-5 max-w-xl leading-7 text-white/70">
                                    <?= AdminPageController::escape($dailyPremiere["movie_description"]) ?>
                                </p>
                            <?php endif; ?>

                            <div class="mt-8">
                                <a
                                    class="inline-flex min-h-14 items-center justify-center rounded-[14px] bg-accent px-8 text-base font-bold text-white transition-colors hover:bg-accent-dark"
                                    href="<?= bookingUrl($dailyPremiere) ?>"
                                >
                                    Book premiere tickets <span class="ml-2" aria-hidden="true">→</span>
                                </a>
                            </div>
                        </div>

                    </div>
                </div>
            </section>
        <?php endif; ?>

        <section class="bg-[#141414] px-6 py-20" id="today" aria-labelledby="today-title">
            <div class="mx-auto max-w-[1200px]">
                <p class="mb-2 text-xs font-bold uppercase tracking-[0.16em] text-accent"><?= AdminPageController::escape($todayLabel) ?></p>
                <h2 class="text-3xl font-black uppercase tracking-[-0.04em]" id="today-title">Today’s showings</h2>
                <p class="mt-2 text-sm text-white/60">Upcoming screenings at Mystery Cinema.</p>

                <?php if ($todayScreenings === []): ?>
                    <p class="mt-6 rounded-xl border border-white/10 p-5 text-sm text-white/60">There are no more screenings scheduled for today. Check back soon for upcoming showtimes.</p>
                <?php else: ?>
                    <ul class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <?php foreach ($todayScreenings as $screening): ?>
                            <?php $isPremiere = ($screening["screening_type"] ?? "") === "premiere"; ?>
                            <li class="rounded-xl border <?= $isPremiere ? 'border-red-800 bg-red-950/20' : 'border-white/10 bg-white/[0.03]' ?> p-5">
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-sm font-bold text-accent"><?= AdminPageController::escape(date("H:i", strtotime($screening["start_time"]))) ?></p>
                                    <?php if ($isPremiere): ?>
                                        <span class="rounded-full bg-accent px-3 py-1 text-[10px] font-bold uppercase tracking-wider text-white">Premiere</span>
                                    <?php endif; ?>
                                </div>
                                <h3 class="mt-2 text-lg font-bold"><?= AdminPageController::escape($screening["movie_title"]) ?></h3>
                                <p class="mt-1 text-sm text-white/60">
                                    <?= AdminPageController::escape($screening["hall_name"] ?? "") ?>
                                    <?php if (($screening["movie_age_rating"] ?? "") !== ""): ?>
                                        · <?= AdminPageController::escape($screening["movie_age_rating"]) ?>
                                    <?php endif; ?>
                                </p>
                                <a class="mt-4 inline-flex text-sm font-semibold text-accent transition-colors hover:text-red-300" href="<?= bookingUrl($screening) ?>">
                                    Book this screening <span class="ml-1" aria-hidden="true">→</span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>

        <!-- MYSTERY CINEMA (cieľ tlačidla "Try Mystery Cinema" v hero sekcii) -->
        <section class="bg-[#0d0d0d] px-6 py-20" id="mystery-cinema" aria-labelledby="mystery-title">
            <div class="mx-auto max-w-[1200px] text-center">
                <p class="mb-2 text-xs font-bold uppercase tracking-[0.16em] text-accent">Mystery Cinema</p>
                <h2 class="text-3xl font-black uppercase tracking-[-0.04em]" id="mystery-title">Your film. Our secret.</h2>
                <p class="mx-auto mt-4 max-w-2xl text-white/60">
                    Tell us what you love and we’ll pick a film just for you. You find out what it is when the lights go down.
                </p>

                <ol class="mx-auto mt-10 grid max-w-4xl gap-5 text-left sm:grid-cols-3">
                    <li class="rounded-2xl border border-white/10 bg-white/[0.03] p-6">
                        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-accent font-bold">1</span>
                        <h3 class="mt-4 text-lg font-bold">Choose genres</h3>
                        <p class="mt-2 text-sm text-white/60">Pick the genres you enjoy most.</p>
                    </li>
                    <li class="rounded-2xl border border-white/10 bg-white/[0.03] p-6">
                        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-accent font-bold">2</span>
                        <h3 class="mt-4 text-lg font-bold">Pick 3 films</h3>
                        <p class="mt-2 text-sm text-white/60">Choose three films you love so we learn your taste.</p>
                    </li>
                    <li class="rounded-2xl border border-white/10 bg-white/[0.03] p-6">
                        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-accent font-bold">3</span>
                        <h3 class="mt-4 text-lg font-bold">Get your match</h3>
                        <p class="mt-2 text-sm text-white/60">We choose a surprise film and you pick your seats.</p>
                    </li>
                </ol>

                <a class="mt-10 inline-flex min-h-16 items-center justify-center rounded-[14px] bg-accent px-9 text-base font-bold text-white transition-colors hover:bg-accent-dark" href="mystery.php">
                    Create my mystery match
                </a>
            </div>
        </section>

        <section class="bg-night px-6 py-20" id="news" aria-labelledby="news-title">
            <div class="mx-auto max-w-[1200px]">
                <p class="mb-2 text-xs font-bold uppercase tracking-[0.16em] text-accent">From Mystery Cinema</p>
                <h2 class="text-3xl font-black uppercase tracking-[-0.04em]" id="news-title">Latest news</h2>
                <?php if ($publishedNews === []): ?>
                    <p class="mt-6 text-sm text-white/60">There is no news to share right now. Check back soon.</p>
                <?php else: ?>
                    <div class="mt-6 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                        <?php foreach ($publishedNews as $article): ?>
                            <article class="rounded-xl border border-white/10 bg-white/[0.03] p-6">
                                <p class="text-xs text-white/50"><?= AdminPageController::escape(date("d M Y", strtotime($article["created_at"]))) ?></p>
                                <h3 class="mt-2 text-lg font-bold"><?= AdminPageController::escape($article["title"]) ?></h3>
                                <p class="mt-3 whitespace-pre-line text-sm leading-6 text-white/70"><?= AdminPageController::escape($article["body"]) ?></p>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </main>
<?php include __DIR__ . '/footer.php'; ?>