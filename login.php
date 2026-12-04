<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

$allowedRedirects = ['index.php', 'cart.php', 'checkout.php', 'orders.php', 'wishlist.php', 'admin.php'];
$redirectTo = (string) ($_POST['redirect'] ?? $_GET['redirect'] ?? 'index.php');
if (!in_array($redirectTo, $allowedRedirects, true)) {
    $redirectTo = 'index.php';
}

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . $redirectTo);
    exit;
}

$notice = '';
$noticeType = 'error';
$email = '';
if (!empty($_SESSION['oauth_error'])) {
    $notice = (string) $_SESSION['oauth_error'];
    unset($_SESSION['oauth_error']);
}
if (($_GET['registered'] ?? '') === '1') {
    $notice = 'Your account is ready. Sign in to continue.';
    $noticeType = 'success';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(400);
        $notice = 'Your request could not be verified. Please refresh the page and try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $notice = 'Enter a valid email address and password.';
    } else {
        try {
            $pdo = cloudcartPdo();
            $query = $pdo->prepare(
                'SELECT id, name, email, password, role, mfa_enabled
                 FROM dbo.shopusers
                 WHERE email = :email'
            );
            $query->execute(['email' => $email]);
            $user = $query->fetch();

            if ($user && is_string($user['password']) && password_verify($password, $user['password'])) {
                if ((bool) $user['mfa_enabled']) {
                    $_SESSION['pending_mfa_user_id'] = (int) $user['id'];
                    $_SESSION['pending_mfa_started_at'] = time();
                    $_SESSION['pending_mfa_redirect'] = $redirectTo;
                    unset($_SESSION['user_id'], $_SESSION['name'], $_SESSION['email'], $_SESSION['role']);
                    header('Location: verify-mfa.php');
                    exit;
                }

                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['name'] = (string) $user['name'];
                $_SESSION['email'] = (string) $user['email'];
                $_SESSION['role'] = (string) $user['role'];
                header('Location: ' . $redirectTo);
                exit;
            }

            $notice = 'The email or password is incorrect.';
        } catch (Throwable $exception) {
            error_log('CloudCart sign-in error: ' . $exception->getMessage());
            http_response_code(500);
            $notice = 'Sign-in is temporarily unavailable. Please try again later.';
        }
    }
}

$pageTitle = 'Sign In';
require_once __DIR__ . '/header.php';
?>
<section class="mx-auto grid max-w-4xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xl md:grid-cols-[0.85fr_1.15fr]">
    <aside class="relative hidden overflow-hidden bg-slate-950 p-9 text-white md:flex md:flex-col md:justify-between lg:p-11">
        <div class="absolute -right-20 -top-20 h-56 w-56 rounded-full bg-indigo-600/40 blur-3xl"></div>
        <div class="relative">
            <p class="text-xs font-bold uppercase tracking-[0.2em] text-cyan-300">Your GameGrid account</p>
            <h2 class="mt-5 text-3xl font-black leading-tight">Your next great game is just a sign in away.</h2>
        </div>
        <div class="relative mt-10 rounded-2xl border border-white/10 bg-white/[0.06] p-5">
            <p class="text-sm leading-6 text-slate-300">Keep your saved games close and pick up where you left off.</p>
            <a href="index.php" class="mt-4 inline-flex text-sm font-bold text-cyan-300 hover:text-cyan-200">Browse games <span class="ml-1" aria-hidden="true">→</span></a>
        </div>
    </aside>
    <div class="p-7 sm:p-10 lg:p-12">
    <div class="mb-7">
        <p class="text-xs font-bold uppercase tracking-[0.18em] text-indigo-600">Player sign in</p>
        <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-slate-950">Welcome back</h1>
        <p class="mt-2 text-sm text-slate-500">Sign in to manage your GameGrid account.</p>
    </div>

    <?php if ($notice !== ''): ?>
        <div role="<?= $noticeType === 'error' ? 'alert' : 'status' ?>" class="mb-5 rounded-xl border px-4 py-3 text-sm <?= $noticeType === 'error' ? 'border-red-200 bg-red-50 text-red-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800' ?>">
            <?= e($notice) ?>
        </div>
    <?php endif; ?>

    <a href="google-oauth.php?redirect=<?= urlencode($redirectTo) ?>" class="mb-5 flex w-full items-center justify-center gap-3 rounded-xl border border-slate-300 bg-white px-5 py-3.5 font-bold text-slate-700 shadow-sm transition hover:bg-slate-50 focus:outline-none focus:ring-4 focus:ring-indigo-100">
        <svg class="h-5 w-5" viewBox="0 0 24 24" aria-hidden="true">
            <path fill="#4285F4" d="M21.35 12.23c0-.71-.06-1.39-.18-2.04H12v3.86h5.24a4.48 4.48 0 0 1-1.94 2.94v2.53h3.14c1.84-1.69 2.91-4.18 2.91-7.29Z"/>
            <path fill="#34A853" d="M12 21.5c2.62 0 4.82-.87 6.44-2.36l-3.14-2.53c-.87.58-1.98.92-3.3.92-2.53 0-4.68-1.71-5.44-4.01H3.31v2.61A9.5 9.5 0 0 0 12 21.5Z"/>
            <path fill="#FBBC05" d="M6.56 13.52A5.72 5.72 0 0 1 6.26 12c0-.53.1-1.04.3-1.52V7.87H3.31A9.5 9.5 0 0 0 2.5 12c0 1.54.37 3 .81 4.13l3.25-2.61Z"/>
            <path fill="#EA4335" d="M12 6.47c1.43 0 2.71.49 3.72 1.46l2.79-2.79A9.14 9.14 0 0 0 12 2.5a9.5 9.5 0 0 0-8.69 5.37l3.25 2.61C7.32 8.18 9.47 6.47 12 6.47Z"/>
        </svg>
        Continue with Google
    </a>

    <div class="mb-5 flex items-center gap-3 text-xs font-semibold uppercase tracking-wider text-slate-400">
        <span class="h-px flex-1 bg-slate-200"></span>
        or
        <span class="h-px flex-1 bg-slate-200"></span>
    </div>

    <form action="login.php" method="post" class="space-y-5">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="redirect" value="<?= e($redirectTo) ?>">
        <div>
            <label for="email" class="mb-2 block text-sm font-semibold text-slate-700">Email address</label>
            <input id="email" name="email" type="email" autocomplete="email" required maxlength="255" value="<?= e($email) ?>" class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-3 outline-none transition focus:border-indigo-500 focus:bg-white focus:ring-4 focus:ring-indigo-100">
        </div>
        <div>
            <label for="password" class="mb-2 block text-sm font-semibold text-slate-700">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-3 outline-none transition focus:border-indigo-500 focus:bg-white focus:ring-4 focus:ring-indigo-100">
        </div>
        <button type="submit" class="w-full rounded-xl bg-indigo-600 px-5 py-3.5 font-bold text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-200">
            Sign In
        </button>
    </form>

    <p class="mt-6 text-center text-sm text-slate-600">
        Don’t have an account?
        <a href="register.php" class="font-semibold text-indigo-700 hover:text-indigo-900">Register</a>
    </p>
    </div>
</section>
<?php require_once __DIR__ . '/footer.php'; ?>
