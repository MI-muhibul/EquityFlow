<?php
declare(strict_types=1);

/**
 * controllers/AuthController.php
 * -----------------------------------------------------------------------------
 * Shop Owner Authentication Controller.
 * Handles:
 *  - Email & Password registration (?page=signup)
 *  - Email & Password login (?page=login)
 *  - 5-attempt account lockout tracking
 *  - Generic translated error messages (never exposing which field failed)
 *  - Redirection of authenticated users away from auth forms to dashboard
 *  - Secure session ID regeneration on login
 *  - Multi-lingual UI strings (Bangla / English)
 *  - Zero JavaScript, pure HTML5/CSS3 with CSRF defense
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/lang.php';
require_once __DIR__ . '/../config/auth_guard.php';
require_once __DIR__ . '/../helpers/format.php';
require_once __DIR__ . '/../helpers/input.php';
require_once __DIR__ . '/../models/User.php';

class AuthController {

    /**
     * Dispatch incoming requests by routing parameters (?page= and ?action=).
     */
    public function handleRequest(): void {
        $page   = isset($_GET['page']) ? trim((string)$_GET['page']) : 'login';
        $action = isset($_GET['action']) ? trim((string)$_GET['action']) : '';

        // If ?page=signup or ?action=signup
        if ($page === 'signup' || $action === 'signup') {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $this->handleSignup();
            } else {
                $this->showSignupForm();
            }
            return;
        }

        // If ?page=logout or ?action=logout
        if ($page === 'logout' || $action === 'logout') {
            $this->logout();
            return;
        }

        // If ?page=google-login
        if ($page === 'google-login') {
            $this->googleLogin();
            return;
        }

        // If ?page=google-callback
        if ($page === 'google-callback') {
            $this->googleCallback();
            return;
        }

        // If ?action=change_password
        if ($action === 'change_password') {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $this->handleChangePassword();
            } else {
                $this->showChangePasswordForm();
            }
            return;
        }

        // If ?page=home
        if ($page === 'home') {
            if (!empty($_SESSION['user_id'])) {
                header('Location: index.php?page=dashboard');
                exit;
            }
            $this->showLoginForm();
            return;
        }

        // Default: Login flow (?page=login or ?page=auth)
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handleLogin();
        } else {
            $this->showLoginForm();
        }
    }

    /**
     * Fallback for router compatibility when index() is called directly.
     */
    public function index(): void {
        $this->handleRequest();
    }

    /**
     * Render the Sign In form.
     * Redirects authenticated shop owners to dashboard.
     *
     * @param string|null $error Translated error message
     * @param string $email Retained email input on error
     */
    public function showLoginForm(?string $error = null, string $email = ''): void {
        if (!empty($_SESSION['user_id'])) {
            header('Location: index.php?page=dashboard');
            exit;
        }

        $pageTitle  = t('sign_in');
        $activePage = 'login';

        require __DIR__ . '/../views/auth/login.php';
    }

    /**
     * Process Sign In form submission.
     * - Verifies CSRF token
     * - Enforces 5-attempt lockout
     * - Uses generic translated error message that never reveals which field was wrong
     * - Regenerates session ID on success to prevent fixation
     * - Stores user_id and last_activity timestamp in session
     * - Redirects to dashboard
     */
    public function handleLogin(): void {
        if (!empty($_SESSION['user_id'])) {
            header('Location: index.php?page=dashboard');
            exit;
        }

        // 1. Verify CSRF token
        $submittedToken = $_POST['csrf_token'] ?? null;
        if (!csrf_verify($submittedToken)) {
            $this->showLoginForm(t('error_csrf_invalid'));
            return;
        }

        // 2. Retrieve submitted credentials
        $email    = input_string($_POST, 'email', 191, true) ?? '';
        $password = is_string($_POST['password'] ?? null) ? (string)$_POST['password'] : '';

        // 3. Validation: fields cannot be empty
        if ($email === '' || $password === '') {
            $this->showLoginForm(t('wrong_credentials'), $email);
            return;
        }

        // 4. Check if email+IP or account is in temporary lockout
        if (User::isLocked($email)) {
            $this->showLoginForm(t('too_many_attempts'), $email);
            return;
        }

        // 5. Verify credentials against User model
        $user = User::verifyLogin($email, $password);

        if ($user === null) {
            // Record failed attempt (identical counter for known and unknown emails)
            $failedInfo = User::recordFailedAttempt($email);

            if ($failedInfo['locked']) {
                $this->showLoginForm(t('too_many_attempts'), $email);
            } else {
                // Generic error: never reveal whether email or password was incorrect
                $this->showLoginForm(t('wrong_credentials'), $email);
            }
            return;
        }

        // 6. Regenerate session ID safely and rotate CSRF token
        regenerate_session_id_safe();
        unset($_SESSION['csrf_token']);
        csrf_token();

        // 7. Store user identity and last_activity timestamp in session
        $_SESSION['user_id']       = (int)$user['user_id'];
        $_SESSION['user_name']     = $user['name'];
        $_SESSION['email']         = $user['email'];
        $_SESSION['shop_name']     = $user['shop_name'];
        $_SESSION['auth_provider'] = $user['auth_provider'];
        $_SESSION['last_activity'] = time();

        // 8. Redirect to dashboard
        flash_set('success', t('msg_login_success'));
        header('Location: index.php?page=dashboard');
        exit;
    }

    /**
     * Detect HTTPS including reverse-proxy headers (e.g. Render load balancer).
     */
    private static function isHttpsRequest(): bool {
        $forwardedProto = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($forwardedProto === 'https')
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    }

    /**
     * Render the Sign Up form.
     * Redirects authenticated shop owners to dashboard.
     *
     * @param string|null $error Translated error message
     * @param array<string, mixed> $old Retained input values
     */
    public function showSignupForm(?string $error = null, array $old = []): void {
        if (!empty($_SESSION['user_id'])) {
            header('Location: index.php?page=dashboard');
            exit;
        }

        $pageTitle  = t('sign_up');
        $activePage = 'signup';

        require __DIR__ . '/../views/auth/signup.php';
    }

    /**
     * Process Sign Up form submission.
     * - Validates: name, email, shop_name, password (min 8) + confirm, optional 4-6 digit PIN
     * - Validates duplicate email:
     *     - If existing account is Google-only, displays translated message to use Google Sign-In
     *     - Otherwise displays translated account exists message
     * - On success: creates user, sets flash message, redirects to ?page=login
     */
    public function handleSignup(): void {
        if (!empty($_SESSION['user_id'])) {
            header('Location: index.php?page=dashboard');
            exit;
        }

        // 1. Verify CSRF token
        $submittedToken = $_POST['csrf_token'] ?? null;
        if (!csrf_verify($submittedToken)) {
            $this->showSignupForm(t('error_csrf_invalid'), $_POST);
            return;
        }

        // 2. Retrieve submitted fields with schema limits
        $name            = input_string($_POST, 'name', 100, true);
        $email           = input_string($_POST, 'email', 191, true);
        $shopName        = input_string($_POST, 'shop_name', 150, true);
        $password        = is_string($_POST['password'] ?? null) ? (string)$_POST['password'] : '';
        $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? (string)$_POST['confirm_password'] : '';

        // 3. Required fields validation
        if ($name === null || $email === null || $shopName === null || $password === '' || $confirmPassword === '') {
            $this->showSignupForm(t('error_invalid_input'), $_POST);
            return;
        }

        // 4. Email format validation
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->showSignupForm(t('error_invalid_email') ?? 'Invalid email address.', $_POST);
            return;
        }

        // 5. Password minimum length (min 8 characters)
        if (strlen($password) < 8) {
            $this->showSignupForm(t('error_password_length'), $_POST);
            return;
        }

        // 6. Passwords confirmation match
        if ($password !== $confirmPassword) {
            $this->showSignupForm(t('error_password_match'), $_POST);
            return;
        }

        // 7-8. Check existing email and create user account
        try {
            $existing = User::findByEmail($email);
            if ($existing !== null) {
                // Generic conflict message: do not reveal whether the account uses local password or Google OAuth
                $this->showSignupForm(t('account_exists'), $_POST);
                return;
            }

            User::create([
                'name'          => $name,
                'email'         => $email,
                'password'      => $password,
                'shop_name'     => $shopName,
                'auth_provider' => 'local',
            ]);
        } catch (Throwable $e) {
            error_log('EquityFlow Signup Error: ' . $e->getMessage());
            $this->showSignupForm(t('error_db_error'), $_POST);
            return;
        }

        // 10. Redirect to login with translated flash success message
        flash_set('success', t('signup_success'));
        header('Location: index.php?page=login');
        exit;
    }

    /**
     * Terminate active session and log out user (POST + CSRF required).
     */
    public function logout(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify($_POST['csrf_token'] ?? null)) {
            flash_set('error', t('error_csrf_invalid'));
            header('Location: index.php?page=' . (!empty($_SESSION['user_id']) ? 'dashboard' : 'login'));
            exit;
        }

        secure_logout();

        // Start clean empty session for displaying flash notice
        init_secure_session();
        flash_set('info', t('msg_logout_success'));

        header('Location: index.php?page=login');
        exit;
    }

    /**
     * Render the change password form.
     */
    public function showChangePasswordForm(?string $error = null): void {
        require_login();

        $userId      = (int)$_SESSION['user_id'];
        $hasPassword = User::hasPassword($userId);

        $pageTitle  = $hasPassword ? t('btn_change_password') : t('set_password');
        $activePage = 'settings';

        require_once __DIR__ . '/../views/layout/header.php';
        require __DIR__ . '/../views/auth/change_password.php';
        require_once __DIR__ . '/../views/layout/footer.php';
    }

    /**
     * Process change password form submission.
     * Verifies old password if existing, min 8 chars, rehashes.
     * For Google-only accounts, allows setting a password without verifying an old one.
     */
    public function handleChangePassword(): void {
        require_login();

        $submittedToken = $_POST['csrf_token'] ?? null;
        if (!csrf_verify($submittedToken)) {
            $this->showChangePasswordForm(t('error_csrf_invalid'));
            return;
        }

        $userId          = (int)$_SESSION['user_id'];
        $hasPassword     = User::hasPassword($userId);
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword     = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        // 1. If user has an existing password, current_password is required and verified
        if ($hasPassword) {
            if ($currentPassword === '') {
                $this->showChangePasswordForm(t('error_required_field'));
                return;
            }

            if (!User::verifyPassword($userId, $currentPassword)) {
                $this->showChangePasswordForm(t('error_current_password_invalid'));
                return;
            }
        }

        // 2. Validate new password
        if ($newPassword === '' || $confirmPassword === '') {
            $this->showChangePasswordForm(t('error_required_field'));
            return;
        }

        if (strlen($newPassword) < 8) {
            $this->showChangePasswordForm(t('error_password_length'));
            return;
        }

        if ($newPassword !== $confirmPassword) {
            $this->showChangePasswordForm(t('error_password_match'));
            return;
        }

        // 3. Rehash and save password (elevates auth_provider to 'both' if was 'google')
        try {
            User::updatePassword($userId, $newPassword);
        } catch (PDOException $e) {
            error_log('EquityFlow ChangePassword Error: ' . $e->getMessage());
            $this->showChangePasswordForm(t('error_db_error'));
            return;
        }

        regenerate_session_id_safe();
        unset($_SESSION['csrf_token']);
        csrf_token();

        $successMsg = $hasPassword ? t('msg_password_changed') : t('msg_password_set');
        flash_set('success', $successMsg);
        header('Location: index.php?page=dashboard');
        exit;
    }

    private static function base64UrlEncode(string $bin): string {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    private static function oauthCookieKey(string $clientSecret): string {
        return hash_hmac('sha256', 'equityflow-oauth-state-v1', $clientSecret, true);
    }

    /**
     * Initiate Google OAuth 2.0 authorization code flow.
     * Route: ?page=google-login
     *
     * Scope: openid email profile
     * State: Cryptographically random token saved in session for CSRF defense.
     */
    public function googleLogin(): void {
        redirect_if_logged_in();

        $clientId     = defined('GOOGLE_CLIENT_ID') ? GOOGLE_CLIENT_ID : '';
        $clientSecret = defined('GOOGLE_CLIENT_SECRET') ? GOOGLE_CLIENT_SECRET : '';
        if (
            $clientId === '' || str_contains($clientId, 'YOUR_GOOGLE_CLIENT_ID') ||
            $clientSecret === '' || str_contains($clientSecret, 'YOUR_GOOGLE_CLIENT_SECRET')
        ) {
            error_log('EquityFlow: GOOGLE_CLIENT_ID or GOOGLE_CLIENT_SECRET is not configured in .env');
            flash_set('warning', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        $redirectUri = defined('GOOGLE_REDIRECT_URI') ? GOOGLE_REDIRECT_URI : '';

        // On localhost, ensure the OAuth flow starts on the same host as GOOGLE_REDIRECT_URI
        // (e.g. redirect 127.0.0.1:8000 -> localhost:8000) so session & state cookies match on callback.
        if (defined('APP_ENV') && APP_ENV === 'local' && $redirectUri !== '') {
            $targetHost = (string)(parse_url($redirectUri, PHP_URL_HOST) ?? '');
            $targetPort = parse_url($redirectUri, PHP_URL_PORT);
            $requestHostRaw = (string)($_SERVER['HTTP_HOST'] ?? '');
            $requestHost = strtolower((string)(parse_url('http://' . $requestHostRaw, PHP_URL_HOST) ?? ''));
            $requestPort = parse_url('http://' . $requestHostRaw, PHP_URL_PORT);
            if (
                $targetHost !== '' &&
                strcasecmp($targetHost, 'localhost') === 0 &&
                $requestHost === '127.0.0.1' &&
                $targetPort === $requestPort
            ) {
                header('Location: ' . rtrim((string)APP_URL, '/') . '/index.php?page=google-login');
                exit;
            }
        }

        // Generate and persist random state, OIDC nonce, and PKCE verifier in session + signed HttpOnly cookie
        $state        = bin2hex(random_bytes(16));
        $nonce        = bin2hex(random_bytes(16));
        $codeVerifier = self::base64UrlEncode(random_bytes(32));
        $codeChallenge = self::base64UrlEncode(hash('sha256', $codeVerifier, true));

        $_SESSION['oauth_state']         = $state;
        $_SESSION['oauth_nonce']         = $nonce;
        $_SESSION['oauth_code_verifier'] = $codeVerifier;

        $expires       = time() + 300;
        $cookiePayload = self::base64UrlEncode((string)json_encode([
            's' => $state,
            'n' => $nonce,
            'v' => $codeVerifier,
            'e' => $expires,
        ]));
        $sig      = hash_hmac('sha256', $cookiePayload, self::oauthCookieKey($clientSecret));
        $isSecure = self::isHttpsRequest();
        setcookie('ef_oauth_state', $cookiePayload . '.' . $sig, [
            'expires'  => $expires,
            'path'     => '/',
            'secure'   => $isSecure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        $params = [
            'client_id'             => $clientId,
            'redirect_uri'          => $redirectUri,
            'response_type'         => 'code',
            'scope'                 => 'openid email profile',
            'state'                 => $state,
            'nonce'                 => $nonce,
            'code_challenge'        => $codeChallenge,
            'code_challenge_method' => 'S256',
            'access_type'           => 'online',
            'prompt'                => 'select_account',
        ];

        $authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
        header('Location: ' . $authUrl);
        exit;
    }

    /**
     * Handle the redirect back from Google OAuth 2.0.
     * Route: ?page=google-callback
     *
     * 1. Verifies state against session token (timing-safe hash_equals)
     * 2. Exchanges authorization code at https://oauth2.googleapis.com/token via cURL
     * 3. Validates id_token via Google's tokeninfo endpoint:
     *    - iss is accounts.google.com or https://accounts.google.com
     *    - aud equals my client ID
     *    - exp not passed
     *    - email_verified is true
     * 4. Finds or creates the user:
     *    - match by google_id
     *    - else match by email and link google_id (auth_provider='both')
     *    - else create a new user with password_hash NULL, auth_provider='google'
     * 5. Regenerates session ID, sets user_id, redirects to dashboard
     * 6. Catches all failures, logs diagnostics, and returns to login with translated error
     */
    public function googleCallback(): void {
        redirect_if_logged_in();

        // 1. Handle error returned by Google (e.g. user denied consent: access_denied)
        if (!empty($_GET['error'])) {
            unset($_SESSION['oauth_state'], $_SESSION['oauth_nonce'], $_SESSION['oauth_code_verifier']);
            error_log('EquityFlow Google OAuth Provider Error: ' . (string)$_GET['error']);
            flash_set('error', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        // 2. Validate state token (session or signed one-time cookie) and recover nonce + PKCE verifier
        $storedState    = $_SESSION['oauth_state'] ?? null;
        $storedNonce    = $_SESSION['oauth_nonce'] ?? null;
        $storedVerifier = $_SESSION['oauth_code_verifier'] ?? null;
        unset($_SESSION['oauth_state'], $_SESSION['oauth_nonce'], $_SESSION['oauth_code_verifier']); // One-time use

        $cookieRaw = (string)($_COOKIE['ef_oauth_state'] ?? '');
        $isSecure = self::isHttpsRequest();
        if ($cookieRaw !== '') {
            setcookie('ef_oauth_state', '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'secure'   => $isSecure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        $receivedState = (string)($_GET['state'] ?? '');
        $stateValid    = false;
        $expectedNonce = '';
        $codeVerifier  = '';

        if (!empty($storedState) && $receivedState !== '' && hash_equals((string)$storedState, $receivedState)) {
            $stateValid    = true;
            $expectedNonce = (string)$storedNonce;
            $codeVerifier  = (string)$storedVerifier;
        } elseif ($receivedState !== '' && $cookieRaw !== '') {
            $parts = explode('.', $cookieRaw, 2);
            if (count($parts) === 2) {
                [$cookiePayload, $cookieSig] = $parts;
                $expectedSig = hash_hmac('sha256', $cookiePayload, self::oauthCookieKey((string)GOOGLE_CLIENT_SECRET));
                if (hash_equals($expectedSig, $cookieSig)) {
                    $decodedJson = base64_decode(strtr($cookiePayload, '-_', '+/'), true);
                    $decoded     = is_string($decodedJson) ? json_decode($decodedJson, true) : null;
                    if (
                        is_array($decoded) &&
                        isset($decoded['s'], $decoded['n'], $decoded['v'], $decoded['e']) &&
                        is_string($decoded['s']) &&
                        is_string($decoded['n']) &&
                        is_string($decoded['v']) &&
                        (int)$decoded['e'] >= time() &&
                        hash_equals($decoded['s'], $receivedState)
                    ) {
                        $stateValid    = true;
                        $expectedNonce = $decoded['n'];
                        $codeVerifier  = $decoded['v'];
                    }
                }
            }
        }

        if (!$stateValid || $expectedNonce === '' || $codeVerifier === '') {
            error_log(sprintf(
                'EquityFlow Google OAuth: State verification failed (hasSessionState=%s, sessionMatch=%s, hasCookie=%s, receivedStateLen=%d, host=%s).',
                !empty($storedState) ? '1' : '0',
                (!empty($storedState) && $receivedState !== '' && hash_equals((string)$storedState, $receivedState)) ? '1' : '0',
                $cookieRaw !== '' ? '1' : '0',
                strlen($receivedState),
                (string)($_SERVER['HTTP_HOST'] ?? '')
            ));
            flash_set('error', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        // 3. Verify authorization code is present
        $code = trim((string)($_GET['code'] ?? ''));
        if ($code === '') {
            error_log('EquityFlow Google OAuth: Missing authorization code in callback.');
            flash_set('error', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        // 4. Exchange authorization code for tokens (with PKCE code_verifier)
        $tokenUrl = 'https://oauth2.googleapis.com/token';
        $postFields = [
            'code'          => $code,
            'client_id'     => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET,
            'redirect_uri'  => GOOGLE_REDIRECT_URI,
            'code_verifier' => $codeVerifier,
            'grant_type'    => 'authorization_code',
        ];

        $tokenRes = self::httpRequest($tokenUrl, $postFields, 'Token Exchange');
        if ($tokenRes['error'] !== null) {
            flash_set('error', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        $tokenData = json_decode($tokenRes['body'], true);
        if ($tokenRes['status'] !== 200 || empty($tokenData['id_token'])) {
            error_log("EquityFlow Google OAuth token exchange failed (HTTP {$tokenRes['status']}): " . ($tokenData['error_description'] ?? $tokenRes['body']));
            flash_set('error', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        $idToken = (string)$tokenData['id_token'];

        // 5. Validate id_token via Google's tokeninfo endpoint
        $infoUrl = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken);
        $infoRes = self::httpRequest($infoUrl, null, 'Tokeninfo Validation');

        if ($infoRes['error'] !== null || $infoRes['status'] !== 200) {
            flash_set('error', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        $payload = json_decode($infoRes['body'], true);
        if (!is_array($payload)) {
            error_log('EquityFlow Google OAuth: Malformed tokeninfo response.');
            flash_set('error', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        // Validate Issuer: iss is accounts.google.com or https://accounts.google.com
        $iss = (string)($payload['iss'] ?? '');
        if ($iss !== 'accounts.google.com' && $iss !== 'https://accounts.google.com') {
            error_log("EquityFlow Google OAuth: Invalid token issuer '{$iss}'.");
            flash_set('error', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        // Validate Audience: aud equals my client ID
        $aud = (string)($payload['aud'] ?? '');
        if ($aud !== GOOGLE_CLIENT_ID) {
            error_log("EquityFlow Google OAuth: Audience mismatch ('{$aud}' vs expected '" . GOOGLE_CLIENT_ID . "').");
            flash_set('error', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        // Validate Expiration: exp not passed
        $exp = isset($payload['exp']) ? (int)$payload['exp'] : 0;
        if ($exp <= time()) {
            error_log("EquityFlow Google OAuth: Token has expired (exp: {$exp}, current: " . time() . ").");
            flash_set('error', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        // Validate OIDC Nonce
        $tokenNonce = (string)($payload['nonce'] ?? '');
        if ($tokenNonce === '' || !hash_equals($expectedNonce, $tokenNonce)) {
            error_log('EquityFlow Google OAuth: Invalid or missing OIDC nonce.');
            flash_set('error', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        // Validate Email Verification: email_verified is true
        $emailVerified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (!$emailVerified) {
            error_log("EquityFlow Google OAuth: Google account email is not verified.");
            flash_set('error', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        $googleId  = mb_substr(trim((string)($payload['sub'] ?? '')), 0, 191);
        $email     = mb_substr(strtolower(trim((string)($payload['email'] ?? ''))), 0, 191);
        $name      = mb_substr(trim((string)($payload['name'] ?? '')), 0, 100);
        $avatarUrl = !empty($payload['picture']) ? mb_substr(trim((string)$payload['picture']), 0, 255) : null;

        if ($googleId === '' || $email === '') {
            error_log('EquityFlow Google OAuth: Google profile missing sub or email.');
            flash_set('error', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        $passwordClearedOnLink = false;
        try {
            // 6. Account Provisioning Strategy:
            //    a) Match by google_id
            $user = User::findByGoogleId($googleId);

            //    b) Else match by email: clear any pre-existing password_hash so a
            //       pre-registered attacker password stops working, then prompt to set a new one
            if (!$user) {
                $userByEmail = User::findByEmail($email);
                if ($userByEmail) {
                    $hadPassword = !empty($userByEmail['password_hash']);
                    User::linkGoogleAccount((int)$userByEmail['user_id'], $googleId, $avatarUrl, $hadPassword);
                    $passwordClearedOnLink = $hadPassword;
                    $user = User::findById((int)$userByEmail['user_id']);
                }
            }

            //    c) Else create new user (password_hash NULL, auth_provider 'google', name & avatar from Google)
            //       No extra email verification step
            if (!$user) {
                $baseName  = $name !== '' ? $name : explode('@', $email)[0];
                $shopName  = mb_substr($baseName . ' স্টোর', 0, 150);
                $newUserId = User::createFromGoogle([
                    'name'       => mb_substr($baseName, 0, 100),
                    'email'      => $email,
                    'google_id'  => $googleId,
                    'avatar_url' => $avatarUrl,
                    'shop_name'  => $shopName,
                ]);
                $user = User::findById($newUserId);
            }

            if (!$user) {
                error_log('EquityFlow Google OAuth: Failed to load user account after provisioning.');
                flash_set('error', t('google_failed'));
                header('Location: index.php?page=login');
                exit;
            }

            // Update last_login timestamp
            User::touchLastLogin((int)$user['user_id']);
        } catch (Throwable $e) {
            error_log('EquityFlow Google OAuth provisioning failed: ' . get_class($e) . ': ' . $e->getMessage());
            flash_set('error', t('google_failed'));
            header('Location: index.php?page=login');
            exit;
        }

        // 7. Regenerate session ID, rotate CSRF token, store user identity and last_activity, redirect to dashboard
        regenerate_session_id_safe();
        unset($_SESSION['csrf_token']);
        csrf_token();
        $_SESSION['user_id']       = (int)$user['user_id'];
        $_SESSION['user_name']     = $user['name'];
        $_SESSION['email']         = $user['email'];
        $_SESSION['shop_name']     = $user['shop_name'];
        $_SESSION['auth_provider'] = $user['auth_provider'];
        $_SESSION['avatar_url']    = $user['avatar_url'] ?? null;
        $_SESSION['last_activity'] = time();

        flash_set('success', t('msg_login_success'));
        if ($passwordClearedOnLink) {
            flash_set('warning', t('google_linked_set_password'));
        }
        header('Location: index.php?page=dashboard');
        exit;
    }

    /**
     * Perform an HTTP GET or POST request using cURL, or PHP streams as fallback.
     *
     * @param string $url
     * @param array<string, string>|null $postFields
     * @param string $context
     * @return array{status: int, body: string, error: string|null}
     */
    private static function httpRequest(string $url, ?array $postFields, string $context): array {
        $caPath = self::resolveSslCaPath();

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($postFields !== null) {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
                curl_setopt($ch, CURLOPT_HTTPHEADER, [
                    'Content-Type: application/x-www-form-urlencoded',
                    'Accept: application/json',
                ]);
            }
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            if ($caPath !== null) {
                curl_setopt($ch, CURLOPT_CAINFO, $caPath);
            }

            $response  = curl_exec($ch);
            $curlErrNo = curl_errno($ch);
            $curlError = curl_error($ch);
            $httpCode  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($curlErrNo !== 0) {
                self::logCurlError($curlErrNo, $curlError, $context);
                return ['status' => $httpCode, 'body' => '', 'error' => $curlError];
            }

            return ['status' => $httpCode, 'body' => (string)$response, 'error' => null];
        }

        // Stream fallback when php_curl extension is disabled (e.g. standalone PHP CLI)
        $httpOpts = [
            'method'        => $postFields !== null ? 'POST' : 'GET',
            'timeout'       => 15,
            'ignore_errors' => true,
        ];
        if ($postFields !== null) {
            $httpOpts['header']  = "Content-Type: application/x-www-form-urlencoded\r\nAccept: application/json\r\n";
            $httpOpts['content'] = http_build_query($postFields);
        }

        $sslOpts = ['verify_peer' => true, 'verify_peer_name' => true];
        if ($caPath !== null) {
            $sslOpts['cafile'] = $caPath;
        }

        $ctx     = stream_context_create(['http' => $httpOpts, 'ssl' => $sslOpts]);
        $body    = @file_get_contents($url, false, $ctx);
        $headers = function_exists('http_get_last_response_headers')
            ? http_get_last_response_headers()
            : ($http_response_header ?? []);
        $status  = 0;
        if (!empty($headers) && preg_match('/HTTP\/\S+\s+(\d{3})/', $headers[0], $m)) {
            $status = (int)$m[1];
        }

        if ($body === false) {
            error_log("EquityFlow Google OAuth [{$context}] - HTTP stream request failed.");
            return ['status' => $status, 'body' => '', 'error' => 'Stream request failed'];
        }

        return ['status' => $status, 'body' => $body, 'error' => null];
    }

    /**
     * Auto-detect a local CA certificate bundle on Windows/XAMPP when php.ini lacks one.
     *
     * @return string|null
     */
    private static function resolveSslCaPath(): ?string {
        $configured = ini_get('curl.cainfo');
        if (!empty($configured) && file_exists($configured)) {
            return null;
        }

        $candidates = [
            'C:\\xampp\\php\\extras\\ssl\\cacert.pem',
            'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
            'C:\\xampp\\perl\\vendor\\lib\\Mozilla\\CA\\cacert.pem',
            'C:\\xampp\\phpMyAdmin\\vendor\\composer\\ca-bundle\\res\\cacert.pem',
        ];

        foreach ($candidates as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Log cURL errors with detailed diagnostics, specifically explaining error 60 for XAMPP.
     *
     * @param int $errno
     * @param string $error
     * @param string $context
     */
    private static function logCurlError(int $errno, string $error, string $context): void {
        if ($errno === 60 /* CURLE_SSL_CACERT */) {
            error_log(
                "EquityFlow Google OAuth [{$context}] - cURL error 60: SSL certificate problem: unable to get local issuer certificate.\n" .
                "--- XAMPP Windows Fix ---\n" .
                "1. Download the latest CA certificate bundle from https://curl.se/ca/cacert.pem\n" .
                "2. Save it to C:\\xampp\\php\\extras\\ssl\\cacert.pem\n" .
                "3. Open C:\\xampp\\php\\php.ini and configure:\n" .
                "     curl.cainfo = \"C:\\xampp\\php\\extras\\ssl\\cacert.pem\"\n" .
                "     openssl.cafile = \"C:\\xampp\\php\\extras\\ssl\\cacert.pem\"\n" .
                "4. Restart the Apache server from the XAMPP Control Panel.\n" .
                "-------------------------"
            );
        } else {
            error_log("EquityFlow Google OAuth [{$context}] - cURL error ({$errno}): {$error}");
        }
    }
}
