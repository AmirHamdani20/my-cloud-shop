<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function googleOAuthConfig(): array
{
    $clientId = trim((string) (getenv('GOOGLE_CLIENT_ID') ?: ''));
    $clientSecret = trim((string) (getenv('GOOGLE_CLIENT_SECRET') ?: ''));
    $redirectUri = trim((string) (getenv('GOOGLE_REDIRECT_URI') ?: ''));

    if ($redirectUri === '') {
        $forwardedProto = trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        $scheme = $forwardedProto !== ''
            ? strtolower(explode(',', $forwardedProto)[0])
            : (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $redirectUri = $scheme . '://' . $host . '/google-oauth.php';
    }

    return [$clientId, $clientSecret, $redirectUri];
}

function googleOAuthCurl(string $url, array $options = []): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    foreach ($options as $option => $value) {
        curl_setopt($ch, $option, $value);
    }
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    $decoded = is_string($body) ? json_decode($body, true) : null;
    if ($status < 200 || $status >= 300 || !is_array($decoded)) {
        throw new RuntimeException($error !== '' ? $error : 'Google authentication request failed.');
    }
    return $decoded;
}

function googleOAuthError(string $message): never
{
    $_SESSION['oauth_error'] = $message;
    header('Location: login.php');
    exit;
}

[$clientId, $clientSecret, $redirectUri] = googleOAuthConfig();

$allowedRedirects = ['index.php', 'cart.php', 'checkout.php', 'orders.php', 'wishlist.php', 'admin.php'];
$redirectTo = (string) ($_GET['redirect'] ?? $_SESSION['oauth_redirect'] ?? 'index.php');
if (!in_array($redirectTo, $allowedRedirects, true)) {
    $redirectTo = 'index.php';
}

if ($clientId === '' || $clientSecret === '') {
    googleOAuthError('Google sign-in is not configured. Please use your email and password.');
}

if (isset($_GET['code'])) {
    $state = (string) ($_GET['state'] ?? '');
    $savedState = (string) ($_SESSION['oauth_state'] ?? '');
    unset($_SESSION['oauth_state']);

    if ($savedState === '' || $state === '' || !hash_equals($savedState, $state)) {
        googleOAuthError('Google sign-in could not be verified. Please try again.');
    }

    try {
        $tokenResponse = googleOAuthCurl('https://oauth2.googleapis.com/token', [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'code' => (string) $_GET['code'],
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri' => $redirectUri,
                'grant_type' => 'authorization_code',
            ]),
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);

        $accessToken = (string) ($tokenResponse['access_token'] ?? '');
        if ($accessToken === '') {
            throw new RuntimeException('Google did not return an access token.');
        }

        $profile = googleOAuthCurl('https://openidconnect.googleapis.com/v1/userinfo', [
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Authorization: Bearer ' . $accessToken,
            ],
        ]);

        $email = strtolower(trim((string) ($profile['email'] ?? '')));
        $name = trim((string) ($profile['name'] ?? ''));
        $emailVerified = ($profile['email_verified'] ?? false) === true;
        if (!$emailVerified || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Google did not provide a verified email address.');
        }
        if ($name === '') {
            $name = strstr($email, '@', true) ?: 'GameGrid player';
        }
        $name = mb_substr($name, 0, 100);

        $pdo = cloudcartPdo();
        $pdo->beginTransaction();

        $query = $pdo->prepare(
            'SELECT id, name, email, role, mfa_enabled
             FROM dbo.shopusers
             WHERE email = :email'
        );
        $query->execute(['email' => $email]);
        $user = $query->fetch();

        if (!$user) {
            $insert = $pdo->prepare(
                "INSERT INTO dbo.shopusers (name, email, password, role, created_at)
                 OUTPUT INSERTED.id, INSERTED.name, INSERTED.email, INSERTED.role, INSERTED.mfa_enabled
                 VALUES (:name, :email, :password, 'customer', SYSUTCDATETIME())"
            );
            $insert->execute([
                'name' => $name,
                'email' => $email,
                'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
            ]);
            $user = $insert->fetch();
        }

        if (!$user || (int) $user['id'] < 1) {
            throw new RuntimeException('The Google account could not be linked.');
        }

        $pdo->commit();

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
        unset($_SESSION['oauth_redirect']);
        header('Location: ' . $redirectTo);
        exit;
    } catch (Throwable $exception) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('CloudCart Google OAuth error: ' . $exception->getMessage());
        googleOAuthError('Google sign-in failed. Please try again or use your email and password.');
    }
}

if (isset($_GET['error'])) {
    googleOAuthError('Google sign-in was cancelled.');
}

$state = bin2hex(random_bytes(32));
$_SESSION['oauth_state'] = $state;
$_SESSION['oauth_redirect'] = $redirectTo;

$parameters = [
    'client_id' => $clientId,
    'redirect_uri' => $redirectUri,
    'response_type' => 'code',
    'scope' => 'openid email profile',
    'state' => $state,
    'prompt' => 'select_account',
];

header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($parameters));
exit;
