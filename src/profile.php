<?php
require_once __DIR__ . "/parts/session.php";
require_once __DIR__ . "/parts/db.php";

confirm_logged_in();

$userId = (int) $_SESSION["user_id"];

$stmt = $conn->prepare(
    "SELECT user_id, username, role, is_active, created_at
     FROM users
     WHERE user_id = ?
     LIMIT 1"
);

$stmt->bind_param("i", $userId);
$stmt->execute();

$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user || (int) $user["is_active"] !== 1) {
    $_SESSION = [];
    session_destroy();
    redirect_to("login.php");
}

$username = (string) $user["username"];
$memberSince = date("d M Y", strtotime($user["created_at"]));
?>
<?php include __DIR__ . "/header.php"; ?>

<main class="mx-auto min-h-[650px] max-w-6xl px-6 py-12">
    <div class="mb-10">
        <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#ef5555]">
            Your account
        </p>
        <h1 class="mt-3 text-3xl font-bold sm:text-4xl">My Profile</h1>
        <p class="mt-3 text-sm text-white/50">
            Manage your Mystery Cinema account.
        </p>
    </div>

    <section class="rounded-2xl border border-white/10 bg-white/[0.03] p-6">
        <div class="flex items-center gap-4">
            <div class="flex h-14 w-14 items-center justify-center rounded-full bg-[#b90504]/20 text-xl font-bold text-red-200">
                <?= htmlspecialchars(strtoupper(mb_substr($username, 0, 1, "UTF-8")), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>
            </div>

            <div>
                <h2 class="text-xl font-bold"><?= htmlspecialchars($username, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></h2>
                <p class="text-sm text-white/50">Customer account</p>
            </div>
        </div>

        <div class="mt-8 grid gap-5 border-t border-white/10 pt-6 sm:grid-cols-2">
            <div>
                <p class="text-xs uppercase tracking-wide text-white/40">
                    Username
                </p>
                <p class="mt-2 font-medium"><?= htmlspecialchars($username, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></p>
            </div>

            <div>
                <p class="text-xs uppercase tracking-wide text-white/40">
                    Member since
                </p>
                <p class="mt-2 font-medium">
                    <?= htmlspecialchars($memberSince, ENT_QUOTES, "UTF-8") ?>
                </p>
            </div>

            <div>
                <p class="text-xs uppercase tracking-wide text-white/40">
                    Account status
                </p>
                <p class="mt-2 font-medium text-emerald-300">Active</p>
            </div>
        </div>
    </section>

    <div class="mt-6 flex flex-wrap gap-4">
    <a href="edit_profile.php"
       class="inline-flex items-center rounded-xl bg-[#b90504] px-6 py-3 text-sm font-bold text-white transition hover:bg-[#d20b09]">
        Edit My Profile
    </a>

    <a href="delete_profile.php"
       class="inline-flex items-center rounded-xl border border-red-500/40 px-6 py-3 text-sm font-bold text-red-300 transition hover:bg-red-500/10">
        Delete My Profile
    </a>
</div>

    <section class="mt-8 grid gap-5 sm:grid-cols-2">
        <a href="profile.php#bookings"
           class="rounded-2xl border border-white/10 p-6 transition hover:border-red-400/50">
            <h2 class="text-lg font-bold">My Bookings</h2>
            <p class="mt-2 text-sm text-white/50">
                View and manage your cinema bookings.
            </p>
        </a>

        <a href="profile.php#payments"
           class="rounded-2xl border border-white/10 p-6 transition hover:border-red-400/50">
            <h2 class="text-lg font-bold">My Payments</h2>
            <p class="mt-2 text-sm text-white/50">
                View your payment history.
            </p>
        </a>
    </section>

    <section id="bookings" class="mt-10">
        <h2 class="text-xl font-bold">My Bookings</h2>
        <p class="mt-2 text-sm text-white/50">
            Your bookings will appear here.
        </p>
    </section>

    <section id="payments" class="mt-8">
        <h2 class="text-xl font-bold">My Payments</h2>
        <p class="mt-2 text-sm text-white/50">
            Your payments will appear here.
        </p>
    </section>
</main>

<?php include __DIR__ . "/footer.php"; ?>
