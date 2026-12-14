<?php
require_once __DIR__ . "/parts/session.php";
require_once __DIR__ . "/parts/db.php";
require_once __DIR__ . "/classes/AdminCsrfToken.php";

confirm_logged_in();

$userId = (int) $_SESSION["user_id"];

$stmt = $conn->prepare(
    "SELECT username, email, password_hash, is_active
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

$message = "";
$success = false;

$username = $user["username"];
$email = is_string($user["email"]) ? $user["email"] : "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $submittedToken = $_POST["csrf_token"] ?? null;

    $newUsername = trim(
        is_string($_POST["username"] ?? null)
            ? $_POST["username"]
            : ""
    );
    $newEmail = strtolower(trim(
        is_string($_POST["email"] ?? null)
            ? $_POST["email"]
            : ""
    ));

    $currentPassword = is_string($_POST["current_password"] ?? null)
        ? $_POST["current_password"]
        : "";

    $newPassword = is_string($_POST["new_password"] ?? null)
        ? $_POST["new_password"]
        : "";

    $confirmPassword = is_string($_POST["confirm_password"] ?? null)
        ? $_POST["confirm_password"]
        : "";

    if (!AdminCsrfToken::isValid($submittedToken)) {
        $message = "Invalid form submission. Please try again.";
    } elseif ($newUsername === "" || strlen($newUsername) > 50) {
        $message = "Username must contain 1 to 50 characters.";
    } elseif (
        strlen($newEmail) > 250
        || filter_var($newEmail, FILTER_VALIDATE_EMAIL) === false
    ) {
        $message = "Enter a valid email address.";
    } elseif ($currentPassword === "") {
        $message = "Enter your current password to save changes.";
    } elseif (!password_verify($currentPassword, $user["password_hash"])) {
        $message = "Your current password is incorrect.";
    } elseif (
        ($newPassword !== "" || $confirmPassword !== "") &&
        (strlen($newPassword) < 8 || strlen($newPassword) > 72)
    ) {
        $message = "New password must contain 8 to 72 characters.";
    } elseif ($newPassword !== $confirmPassword) {
        $message = "The new passwords do not match.";
    } elseif (
        $newUsername === $user["username"] &&
        strcasecmp($newEmail, $email) === 0 &&
        $newPassword === ""
    ) {
        $message = "You haven't made any changes to your profile.";
    } else {
        try {
            if ($newPassword !== "") {
                $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);

                $update = $conn->prepare(
                    "UPDATE users
                     SET username = ?, email = ?, password_hash = ?
                     WHERE user_id = ?"
                );
                $update->bind_param("sssi", $newUsername, $newEmail, $passwordHash, $userId);
            } else {
                $update = $conn->prepare(
                    "UPDATE users
                     SET username = ?, email = ?
                     WHERE user_id = ?"
                );
                $update->bind_param("ssi", $newUsername, $newEmail, $userId);
            }

            $update->execute();
            $update->close();

            $_SESSION["username"] = $newUsername;
            $username = $newUsername;
            $email = $newEmail;
            $success = true;
            $message = "Your profile has been updated successfully.";

            // Require the current password again for the next update.
            $_SESSION["profile_update_notice"] = true;
        } catch (mysqli_sql_exception $exception) {
            if ($exception->getCode() === 1062) {
                $message = "That username or email is already in use.";
            } else {
                error_log($exception->getMessage());
                $message = "Something went wrong. Please try again.";
            }
        }
    }

    if (!$success) {
        $username = $newUsername;
        $email = $newEmail;
    }
}
?>

<?php include __DIR__ . "/header.php"; ?>

<main class="mx-auto min-h-[650px] max-w-3xl px-6 py-12">
    <div class="mb-10">
        <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#ef5555]">
            Your account
        </p>
        <h1 class="mt-3 text-3xl font-bold sm:text-4xl">Edit Profile</h1>
        <p class="mt-3 text-sm text-white/50">
            Update your username and email or change your password.
        </p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="mb-6 rounded-xl border <?= $success
            ? "border-emerald-400/20 bg-emerald-400/[0.08] text-emerald-100"
            : "border-red-400/20 bg-red-400/[0.08] text-red-100" ?> p-4 text-sm"
            role="<?= $success ? "status" : "alert" ?>">
            <?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>
        </div>
    <?php endif; ?>

    <section class="rounded-2xl border border-white/10 bg-white/[0.03] p-6">
        <form action="edit_profile.php" method="post" class="space-y-5">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars(AdminCsrfToken::get(), ENT_QUOTES, "UTF-8") ?>"
            >

            <div>
                <label for="username" class="block text-sm font-medium text-white/80">
                    Username
                </label>
                <input
                    id="username"
                    name="username"
                    type="text"
                    maxlength="50"
                    required
                    value="<?= htmlspecialchars($username, ENT_QUOTES, "UTF-8") ?>"
                    class="mt-2 h-12 w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 text-sm text-white outline-none focus:border-red-400/70"
                >
            </div>

            <div>
                <label for="email" class="block text-sm font-medium text-white/80">
                    Email address
                </label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    maxlength="250"
                    autocomplete="email"
                    required
                    value="<?= htmlspecialchars($email, ENT_QUOTES, "UTF-8") ?>"
                    class="mt-2 h-12 w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 text-sm text-white outline-none focus:border-red-400/70"
                >
            </div>

            <div class="border-t border-white/10 pt-5">
                <h2 class="text-lg font-bold">Change password</h2>
                <p class="mt-2 text-sm text-white/50">
                    Leave the new password fields empty if you do not want to change it.
                </p>
            </div>

            <div>
                <label for="current_password" class="block text-sm font-medium text-white/80">
                    Current password
                </label>
                <input
                    id="current_password"
                    name="current_password"
                    type="password"
                    autocomplete="current-password"
                    required
                    class="mt-2 h-12 w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 text-sm text-white outline-none focus:border-red-400/70"
                >
            </div>

            <div>
                <label for="new_password" class="block text-sm font-medium text-white/80">
                    New password
                </label>
                <input
                    id="new_password"
                    name="new_password"
                    type="password"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    class="mt-2 h-12 w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 text-sm text-white outline-none focus:border-red-400/70"
                >
            </div>

            <div>
                <label for="confirm_password" class="block text-sm font-medium text-white/80">
                    Confirm new password
                </label>
                <input
                    id="confirm_password"
                    name="confirm_password"
                    type="password"
                    minlength="8"
                    maxlength="72"
                    autocomplete="new-password"
                    class="mt-2 h-12 w-full rounded-xl border border-white/10 bg-white/[0.04] px-4 text-sm text-white outline-none focus:border-red-400/70"
                >
            </div>

            <p class="text-xs leading-5 text-white/40">
                Your current password is required to save any changes.
                New passwords must contain 8–72 characters.
            </p>

            <div class="flex flex-wrap gap-3 pt-2">
                <button
                    type="submit"
                    class="rounded-xl bg-[#b90504] px-6 py-3 text-sm font-bold text-white transition hover:bg-[#d20b09]"
                >
                    Save changes
                </button>

                <a
                    href="profile.php"
                    class="rounded-xl border border-white/15 px-6 py-3 text-sm font-semibold text-white/70 transition hover:border-white/30 hover:text-white"
                >
                    Cancel
                </a>
            </div>
        </form>
    </section>
</main>

<?php include __DIR__ . "/footer.php"; ?>
