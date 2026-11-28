<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LoginAttemptRepository;
use App\Models\RoleRepository;
use App\Models\UserRepository;
use App\Support\Config;
use App\Support\Container;
use App\Support\Session;

/**
 * Authentication: credential verification, throttling and session handling.
 *
 * Failure messages are intentionally generic for wrong credentials; the
 * e-mail domain policy is reported explicitly because it is a university
 * rule rather than a credential secret.
 */
final class AuthService
{
    public const INVALID_CREDENTIALS = 'The e-mail address or password is incorrect.';

    private static ?UserRepository $users = null;

    private static ?LoginAttemptRepository $attempts = null;

    private static ?RoleRepository $roles = null;

    private static function users(): UserRepository
    {
        if (self::$users === null) {
            self::$users = new UserRepository();
        }

        return self::$users;
    }

    private static function roles(): RoleRepository
    {
        if (self::$roles === null) {
            self::$roles = new RoleRepository();
        }

        return self::$roles;
    }

    private static function attempts(): LoginAttemptRepository
    {
        if (self::$attempts === null) {
            self::$attempts = new LoginAttemptRepository();
        }

        return self::$attempts;
    }

    /**
     * Verify credentials.
     *
     * @return array{success:bool,message:string,user:?array<string,mixed>}
     */
    public static function attempt(string $email, string $password, string $ip = '', string $userAgent = ''): array
    {
        $email = UserRepository::normalizeEmail($email);
        $maxAttempts = (int) Config::get('security.login_max_attempts', 5);
        $window = (int) Config::get('security.login_attempt_window', 15);
        $lockoutMinutes = (int) Config::get('security.login_lockout_minutes', 15);

        // University e-mail domain policy.
        if (!SettingService::isAllowedEmailDomain($email)) {
            $domains = implode(', ', SettingService::allowedEmailDomains());

            AuditService::security(
                'auth.login.domain_rejected',
                'Login attempt with a non-approved e-mail domain',
                ['email' => $email, 'ip' => $ip, 'allowed_domains' => $domains]
            );

            return [
                'success' => false,
                'message'  => 'Only approved university accounts (' . $domains . ') can sign in to this system.',
                'user'     => null,
            ];
        }

        // Throttle by e-mail identifier and by source address.
        if (self::attempts()->recentFailures($email, $window) >= $maxAttempts) {
            AuditService::security(
                'auth.login.throttled',
                'Login throttled for e-mail identifier',
                ['email' => $email, 'ip' => $ip]
            );

            return [
                'success' => false,
                'message'  => 'Too many failed attempts. Please try again in ' . $window . ' minutes.',
                'user'     => null,
            ];
        }

        if ($ip !== '' && self::attempts()->recentFailuresFromIp($ip, $window) >= $maxAttempts * 3) {
            AuditService::security(
                'auth.login.throttled',
                'Login throttled for source address',
                ['email' => $email, 'ip' => $ip]
            );

            return [
                'success' => false,
                'message'  => 'Too many failed attempts from your network. Please try again later.',
                'user'     => null,
            ];
        }

        $user = self::users()->findByEmail($email);

        if ($user === null) {
            // Spend comparable time so a missing account cannot be detected by timing.
            password_verify($password, '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');

            self::attempts()->record($email, null, $ip, $userAgent, false);

            AuditService::security(
                'auth.login.failed',
                'Failed sign-in for an unknown account',
                ['email' => $email, 'ip' => $ip]
            );

            return ['success' => false, 'message' => self::INVALID_CREDENTIALS, 'user' => null];
        }

        $userId = (int) $user['id'];

        if ($user['locked_until'] !== null && strtotime((string) $user['locked_until']) > time()) {
            self::attempts()->record($email, $userId, $ip, $userAgent, false);

            AuditService::security(
                'auth.login.locked',
                'Sign-in attempt on a locked account',
                ['email' => $email, 'ip' => $ip]
            );

            return [
                'success' => false,
                'message'  => 'This account is temporarily locked. Try again in ' . $lockoutMinutes . ' minutes.',
                'user'     => null,
            ];
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            self::handleFailedPassword($user, $email, $ip, $userAgent, $maxAttempts, $lockoutMinutes);

            return ['success' => false, 'message' => self::INVALID_CREDENTIALS, 'user' => null];
        }

        if ($user['status'] !== 'active') {
            self::attempts()->record($email, $userId, $ip, $userAgent, false);

            AuditService::security(
                'auth.login.inactive',
                'Sign-in attempt on a non-active account',
                ['email' => $email, 'status' => $user['status'], 'ip' => $ip]
            );

            return [
                'success' => false,
                'message'  => 'Your account is not active. Please contact the system administrator.',
                'user'     => null,
            ];
        }

        // Successful sign-in.
        $options = self::hashOptions();

        if (password_needs_rehash((string) $user['password_hash'], $options['algo'], $options['options'])) {
            self::users()->update($userId, [
                'password_hash' => password_hash($password, $options['algo'], $options['options']),
            ]);
        }

        self::users()->update($userId, [
            'failed_login_count' => 0,
            'locked_until'       => null,
            'last_login_at'      => gmdate('Y-m-d H:i:s'),
            'last_login_ip'      => $ip !== '' ? $ip : null,
        ]);

        self::attempts()->record($email, $userId, $ip, $userAgent, true);

        $fresh = self::users()->find($userId) ?? $user;

        AuditService::log(
            'auth.login',
            'user',
            (string) $userId,
            'Signed in',
            ['ip' => $ip],
            'info',
            ['id' => $userId, 'name' => $fresh['full_name'] ?? null]
        );

        return ['success' => true, 'message' => '', 'user' => $fresh];
    }

    /**
     * @param array<string,mixed> $user
     */
    private static function handleFailedPassword(
        array $user,
        string $email,
        string $ip,
        string $userAgent,
        int $maxAttempts,
        int $lockoutMinutes
    ): void {
        $userId = (int) $user['id'];
        $failures = (int) $user['failed_login_count'] + 1;
        $changes = ['failed_login_count' => $failures];

        if ($failures >= $maxAttempts) {
            $changes['locked_until'] = gmdate('Y-m-d H:i:s', time() + $lockoutMinutes * 60);
            $changes['failed_login_count'] = 0;

            AuditService::security(
                'auth.account.locked',
                'Account locked after repeated failed sign-ins',
                ['email' => $email, 'ip' => $ip, 'lockout_minutes' => $lockoutMinutes]
            );
        }

        self::users()->update($userId, $changes);
        self::attempts()->record($email, $userId, $ip, $userAgent, false);

        AuditService::security(
            'auth.login.failed',
            'Failed sign-in',
            ['email' => $email, 'ip' => $ip, 'failures' => $failures]
        );
    }

    /**
     * Start an authenticated session for a verified user.
     *
     * @param array<string,mixed> $user
     */
    public static function login(array $user): void
    {
        Session::regenerate();
        Session::markLogin((int) $user['id']);
        Session::put('user_email', $user['email'] ?? null);

        Container::set('auth.user', self::hydrate($user));
    }

    public static function logout(): void
    {
        $userId = Session::userId();

        if ($userId !== null) {
            $user = self::users()->find($userId);

            AuditService::log(
                'auth.logout',
                'user',
                (string) $userId,
                'Signed out',
                [],
                'info',
                $user !== null ? ['id' => $userId, 'name' => $user['full_name'] ?? null] : null
            );
        }

        Session::invalidate();
        Container::forget('auth.user');
        PermissionService::flush();
    }

    /**
     * Build the session user snapshot (roles + effective permissions).
     *
     * @param array<string,mixed> $user
     * @return array<string,mixed>
     */
    public static function hydrate(array $user): array
    {
        $userId = (int) $user['id'];

        $roles = self::roles()->rolesOfUser($userId);
        $roleCodes = [];

        foreach ($roles as $role) {
            $roleCodes[] = (string) $role['code'];
        }

        $effective = PermissionService::effectivePermissions($userId);
        $permissions = [];

        foreach ($effective as $code => $entry) {
            if ($entry['effect'] === 'allow') {
                $permissions[] = $code;
            }
        }

        $user['role_codes'] = $roleCodes;
        $user['permissions'] = $permissions;

        return $user;
    }

    /**
     * The signed-in user, refreshed from the database.
     *
     * @return array<string,mixed>|null
     */
    public static function user(): ?array
    {
        $userId = Session::userId();

        if ($userId === null) {
            return null;
        }

        $cached = Container::get('auth.user');

        if (is_array($cached) && (int) $cached['id'] === $userId) {
            return $cached;
        }

        $user = self::users()->find($userId);

        if ($user === null || $user['status'] !== 'active') {
            Session::invalidate();
            Container::forget('auth.user');

            return null;
        }

        $hydrated = self::hydrate($user);
        Container::set('auth.user', $hydrated);

        return $hydrated;
    }

    /**
     * Re-verify the password of the signed-in user (sensitive actions).
     */
    public static function reauthenticate(string $password): bool
    {
        $user = self::user();

        if ($user === null) {
            return false;
        }

        $row = self::users()->find((int) $user['id']);

        if ($row === null || !password_verify($password, (string) $row['password_hash'])) {
            AuditService::security(
                'auth.reauth.failed',
                'Failed re-authentication attempt',
                ['user_id' => (int) $user['id']]
            );

            return false;
        }

        Session::markReauthenticated();

        AuditService::log(
            'auth.reauth',
            'user',
            (string) $user['id'],
            'Re-authenticated for a sensitive action',
            [],
            'info'
        );

        return true;
    }

    /**
     * Hash a password with the configured bcrypt cost.
     */
    public static function hash(string $password): string
    {
        $options = self::hashOptions();

        return password_hash($password, $options['algo'], $options['options']);
    }

    /**
     * @return array{algo:int,options:array<string,mixed>}
     */
    public static function hashOptions(): array
    {
        return [
            'algo'    => PASSWORD_BCRYPT,
            'options' => ['cost' => (int) Config::get('security.password_cost', 12)],
        ];
    }

    /**
     * Generate a readable temporary password for password resets.
     */
    public static function generateTemporaryPassword(): string
    {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $symbols = '!@#$%^&*?';

        $characters = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
        ];

        $pool = $upper . $lower . $digits . $symbols;

        for ($i = 0; $i < 12; $i++) {
            $characters[] = $pool[random_int(0, strlen($pool) - 1)];
        }

        shuffle($characters);

        return implode('', $characters);
    }

    /**
     * Enforce the password policy.
     *
     * @return array<int,string> list of policy violations
     */
    public static function passwordPolicyViolations(string $password): array
    {
        $violations = [];
        $minLength = (int) Config::get('security.password_min_length', 8);
        $maxLength = (int) Config::get('security.password_max_length', 72);

        if (mb_strlen($password) < $minLength) {
            $violations[] = 'The password must be at least ' . $minLength . ' characters long.';
        }

        if (strlen($password) > $maxLength) {
            $violations[] = 'The password may not be longer than ' . $maxLength . ' bytes.';
        }

        if (Config::get('security.password_require_uppercase', true) && !preg_match('/[A-Z]/', $password)) {
            $violations[] = 'The password must contain at least one uppercase letter.';
        }

        if (Config::get('security.password_require_lowercase', true) && !preg_match('/[a-z]/', $password)) {
            $violations[] = 'The password must contain at least one lowercase letter.';
        }

        if (Config::get('security.password_require_number', true) && !preg_match('/\d/', $password)) {
            $violations[] = 'The password must contain at least one number.';
        }

        if (Config::get('security.password_require_symbol', true) && !preg_match('/[^A-Za-z0-9\s]/', $password)) {
            $violations[] = 'The password must contain at least one special character (e.g. !@#$%^&*).';
        }

        return $violations;
    }

    /**
     * Human-readable summary of the active password policy.
     */
    public static function passwordPolicyHint(): string
    {
        $requirements = ['at least ' . (int) Config::get('security.password_min_length', 8) . ' characters'];

        if (Config::get('security.password_require_uppercase', true)) {
            $requirements[] = 'one uppercase letter';
        }

        if (Config::get('security.password_require_lowercase', true)) {
            $requirements[] = 'one lowercase letter';
        }

        if (Config::get('security.password_require_number', true)) {
            $requirements[] = 'one number';
        }

        if (Config::get('security.password_require_symbol', true)) {
            $requirements[] = 'one special character (e.g. !@#$%^&*)';
        }

        $last = array_pop($requirements);

        return 'The password must contain ' . implode(', ', $requirements) . ' and ' . $last . '.';
    }
}
