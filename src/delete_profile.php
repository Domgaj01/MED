<?php
require_once __DIR__ . "/parts/session.php";
require_once __DIR__ . "/parts/db.php";
require_once __DIR__ . "/classes/AdminCsrfToken.php";

confirm_logged_in();

$userId = (int) $_SESSION["user_id"];
$error = "";

$stmt = $conn->prepare(
    "SELECT password_hash, is_active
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

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $csrfToken = $_POST["csrf_token"] ?? "";
    $password = $_POST["password"] ?? "";

    if (!AdminCsrfToken::isValid($csrfToken)) {
        $error = "Invalid request. Please try again.";
    } elseif (!is_string($password) || !password_verify($password, $user["password_hash"])) {
        $error = "Incorrect password. Your account has not been deleted.";
    } else {
        $update = $conn->prepare(
            "UPDATE users
             SET is_active = 0
             WHERE user_id = ? AND is_active = 1"
        );
        $update->bind_param("i", $userId);

        $accountDeactivated = false;

        if ($update->execute()) {
            $accountDeactivated = $update->affected_rows === 1;
        }

        $update->close();

        if ($accountDeactivated) {
            // End the current user's session.
            $_SESSION = [];

            if (ini_get("session.use_cookies")) {
                $params = session_get_cookie_params();

                setcookie(
                    session_name(),
                    "",
                    time() - 42000,
                    $params["path"],
                    $params["domain"],
                    $params["secure"],
                    $params["httponly"]
                );
            }

            session_destroy();

            redirect_to("login.php?account=deactivated");
        }

        $error = "Your account could not be deactivated. Please try again.";
    }
}

function escapeDeleteProfile(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, "UTF-8");
}
?>

<?php include __DIR__ . "/header.php"; ?>

<main class="mx-auto min-h-[650px] max-w-3xl px-6 py-12">
    <div class="mb-10">
        <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#ef5555]">
            Account settings
        </p>

        <h1 class="mt-3 text-3xl font-bold sm:text-4xl">
            Delete Account
        </h1>

        <p class="mt-3 text-sm text-white/50">
            Deactivate your Mystery Cinema account.
        </p>
    </div>

    <section class="rounded-2xl border border-red-500/30 bg-red-500/5 p-6">
        <h2 class="text-xl font-bold text-red-300">
            Are you sure?
        </h2>

        <p class="mt-3 text-sm leading-6 text-white/70">
            Your account will be deactivated and you will be logged out.
            Your existing booking history will remain in the database.
        </p>

        <p class="mt-3 text-sm text-white/70">
            This action cannot be undone by you.
        </p>

        <?php if ($error !== ""): ?>
            <p class="mt-5 rounded-lg bg-red-500/10 p-3 text-sm text-red-300">
                <?= escapeDeleteProfile($error) ?>
            </p>
        <?php endif; ?>

        <form method="POST" action="delete_profile.php" class="mt-6">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeDeleteProfile(AdminCsrfToken::get()) ?>"
            >

            <label for="password" class="mb-2 block text-sm font-medium">
                Enter your current password to confirm
            </label>

            <input
                type="password"
                id="password"
                name="password"
                required
                autocomplete="current-password"
                class="w-full rounded-xl border border-white/10 bg-black/30 px-4 py-3 text-white outline-none focus:border-red-400"
            >

            <div class="mt-6 flex flex-wrap gap-3">
                <button
                    type="submit"
                    class="rounded-xl bg-red-700 px-6 py-3 text-sm font-bold text-white transition hover:bg-red-600"
                >
                    Deactivate Account
                </button>

                <a
                    href="profile.php"
                    class="rounded-xl border border-white/20 px-6 py-3 text-sm font-bold text-white transition hover:bg-white/10"
                >
                    Cancel
                </a>
            </div>
        </form>
    </section>
</main>

<?php include __DIR__ . "/footer.php"; ?>
