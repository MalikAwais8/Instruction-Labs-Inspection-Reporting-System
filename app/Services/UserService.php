<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RoleRepository;
use App\Models\UserRepository;
use App\Support\Database;

/**
 * User account management.
 */
final class UserService
{
    private static ?UserRepository $users = null;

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

    /**
     * Create an account.
     *
     * @param array<string,mixed> $data
     * @return array{success:bool,message:string,errors:array<string,string>,user_id:?int}
     */
    public static function create(array $data, ?int $actorId = null): array
    {
        $errors = [];

        $fullName = trim((string) ($data['full_name'] ?? ''));
        $email = UserRepository::normalizeEmail((string) ($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        if ($fullName === '') {
            $errors['full_name'] = 'The full name is required.';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'The e-mail address is not valid.';
        } elseif (!SettingService::isAllowedEmailDomain($email)) {
            $domains = implode(', ', SettingService::allowedEmailDomains());
            $errors['email'] = 'Only approved university domains may be used (' . $domains . ').';
        } elseif (self::users()->findByEmail($email) !== null) {
            $errors['email'] = 'An account with this e-mail address already exists.';
        }

        $policyViolations = AuthService::passwordPolicyViolations($password);

        if ($policyViolations !== []) {
            $errors['password'] = implode(' ', $policyViolations);
        }

        $phoneError = phone_digits_error($data['phone'] ?? '');

        if ($phoneError !== null) {
            $errors['phone'] = $phoneError;
        }

        if ($errors !== []) {
            return ['success' => false, 'message' => 'The account could not be created.', 'errors' => $errors, 'user_id' => null];
        }

        $isOwner = (int) ($data['is_system_owner'] ?? 0) === 1;

        if ($isOwner && !PermissionService::isOwner($actorId)) {
            return [
                'success' => false,
                'message'  => 'Only the system owner can designate a system owner.',
                'errors'   => ['is_system_owner' => 'Only the system owner can designate a system owner.'],
                'user_id'  => null,
            ];
        }

        $roleIds = array_values(array_unique(array_map('intval', (array) ($data['role_ids'] ?? []))));

        $userId = Database::transaction(static function () use ($data, $fullName, $email, $password, $isOwner, $roleIds, $actorId): int {
            $userId = self::users()->create([
                'full_name'            => $fullName,
                'email'                => $email,
                'employee_code'        => $data['employee_code'] ?? null,
                'phone'                => ($data['phone'] ?? '') === '' ? null : trim((string) $data['phone']),
                'designation'          => $data['designation'] ?? null,
                'password_hash'        => AuthService::hash($password),
                'password_changed_at'  => gmdate('Y-m-d H:i:s'),
                'must_change_password' => (int) ($data['must_change_password'] ?? 1),
                'status'               => (string) ($data['status'] ?? 'active'),
                'is_system_owner'      => $isOwner ? 1 : 0,
                'timezone'             => $data['timezone'] ?? SettingService::timezone(),
                'language'             => (string) ($data['language'] ?? 'en'),
                'email_verified_at'    => gmdate('Y-m-d H:i:s'),
                'note'                 => $data['note'] ?? null,
                'created_by'           => $actorId,
            ]);

            foreach ($roleIds as $roleId) {
                if (self::roles()->find($roleId) !== null) {
                    self::roles()->assignToUser($userId, $roleId, $actorId);
                }
            }

            AuditService::log(
                'user.created',
                'user',
                (string) $userId,
                'Created account for ' . $fullName,
                [
                    'email'          => $email,
                    'status'         => $data['status'] ?? 'active',
                    'is_system_owner' => $isOwner,
                    'role_ids'       => $roleIds,
                ],
                'notice',
                ['id' => $actorId, 'name' => null]
            );

            return $userId;
        });

        PermissionService::flush();

        return [
            'success' => true,
            'message'  => 'The account for ' . $fullName . ' has been created.',
            'errors'   => [],
            'user_id'  => $userId,
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array{success:bool,message:string,errors:array<string,string>}
     */
    public static function update(int $userId, array $data, ?int $actorId = null): array
    {
        $user = self::users()->find($userId);

        if ($user === null) {
            return ['success' => false, 'message' => 'The account does not exist.', 'errors' => []];
        }

        $errors = [];
        $changes = [];

        if (array_key_exists('full_name', $data)) {
            $fullName = trim((string) $data['full_name']);

            if ($fullName === '') {
                $errors['full_name'] = 'The full name is required.';
            } else {
                $changes['full_name'] = $fullName;
            }
        }

        if (array_key_exists('email', $data)) {
            $email = UserRepository::normalizeEmail((string) $data['email']);

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'The e-mail address is not valid.';
            } elseif (!SettingService::isAllowedEmailDomain($email)) {
                $domains = implode(', ', SettingService::allowedEmailDomains());
                $errors['email'] = 'Only approved university domains may be used (' . $domains . ').';
            } else {
                $existing = self::users()->findByEmail($email);

                if ($existing !== null && (int) $existing['id'] !== $userId) {
                    $errors['email'] = 'An account with this e-mail address already exists.';
                } else {
                    $changes['email'] = $email;
                }
            }
        }

        if (array_key_exists('phone', $data)) {
            $phoneError = phone_digits_error($data['phone']);

            if ($phoneError !== null) {
                $errors['phone'] = $phoneError;
            } else {
                $changes['phone'] = $data['phone'] === '' ? null : trim((string) $data['phone']);
            }
        }

        foreach (['employee_code', 'designation', 'note'] as $field) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = $data[$field] === '' ? null : $data[$field];
            }
        }

        if (array_key_exists('timezone', $data) && $data['timezone'] !== '') {
            $changes['timezone'] = (string) $data['timezone'];
        }

        if (array_key_exists('language', $data) && $data['language'] !== '') {
            $changes['language'] = (string) $data['language'];
        }

        if ($errors !== []) {
            return ['success' => false, 'message' => 'The account could not be updated.', 'errors' => $errors];
        }

        if ($changes === []) {
            return ['success' => true, 'message' => 'Nothing to update.', 'errors' => []];
        }

        Database::transaction(static function () use ($userId, $changes, $actorId, $user): void {
            self::users()->update($userId, $changes);

            AuditService::log(
                'user.updated',
                'user',
                (string) $userId,
                'Updated account ' . ($user['email'] ?? ''),
                ['fields' => array_keys($changes)],
                'notice'
            );
        });

        return ['success' => true, 'message' => 'The account has been updated.', 'errors' => []];
    }

    /**
     * Activate, suspend or disable an account.
     *
     * @return array{success:bool,message:string}
     */
    public static function setStatus(int $userId, string $status, ?int $actorId = null): array
    {
        if (!in_array($status, ['active', 'suspended', 'inactive'], true)) {
            return ['success' => false, 'message' => 'Unknown account status.'];
        }

        $user = self::users()->find($userId);

        if ($user === null) {
            return ['success' => false, 'message' => 'The account does not exist.'];
        }

        if ($status !== 'active') {
            // G5: the last active system owner must keep the system accessible.
            PermissionService::assertSystemOwnerRemains($userId);

            if (self::isLastPermissionAdministrator($userId)) {
                return [
                    'success' => false,
                    'message'  => 'This account is the last active permission administrator. Grant delegation to another account first.',
                ];
            }
        }

        Database::transaction(static function () use ($userId, $status, $user, $actorId): void {
            self::users()->update($userId, ['status' => $status]);

            AuditService::log(
                'user.status_changed',
                'user',
                (string) $userId,
                'Changed status of ' . ($user['email'] ?? '') . ' to ' . $status,
                ['from' => $user['status'], 'to' => $status],
                'notice'
            );
        });

        return ['success' => true, 'message' => 'The account status has been changed to ' . $status . '.'];
    }

    /**
     * G12: only the system owner may designate (or transfer) a system owner.
     */
    public static function designateOwner(int $userId, bool $isOwner, ?int $actorId = null): array
    {
        if (!PermissionService::isOwner($actorId)) {
            return ['success' => false, 'message' => 'Only the system owner can change system ownership.'];
        }

        $user = self::users()->find($userId);

        if ($user === null) {
            return ['success' => false, 'message' => 'The account does not exist.'];
        }

        if (!$isOwner && (int) $user['is_system_owner'] === 1) {
            if (self::users()->countActiveOwners() <= 1) {
                return [
                    'success' => false,
                    'message'  => 'The last active system owner cannot be demoted. Designate another system owner first.',
                ];
            }
        }

        Database::transaction(static function () use ($userId, $isOwner, $user): void {
            self::users()->update($userId, ['is_system_owner' => $isOwner ? 1 : 0]);

            AuditService::log(
                $isOwner ? 'user.owner_designated' : 'user.owner_removed',
                'user',
                (string) $userId,
                ($isOwner ? 'Designated ' : 'Removed ownership from ') . ($user['full_name'] ?? $userId),
                ['is_system_owner' => $isOwner ? 1 : 0],
                'security'
            );
        });

        PermissionService::flush();

        return [
            'success' => true,
            'message' => $isOwner
                ? 'The account has been designated as a system owner.'
                : 'System ownership has been removed from the account.',
        ];
    }

    /**
     * @param array<int,int> $roleIds
     */
    public static function assignRoles(int $userId, array $roleIds, ?int $actorId = null): array
    {
        $user = self::users()->find($userId);

        if ($user === null) {
            return ['success' => false, 'message' => 'The account does not exist.'];
        }

        $roleIds = array_values(array_unique(array_map('intval', $roleIds)));

        foreach ($roleIds as $roleId) {
            if (self::roles()->find($roleId) === null) {
                return ['success' => false, 'message' => 'One of the selected roles does not exist.'];
            }
        }

        Database::transaction(static function () use ($userId, $roleIds, $actorId): void {
            foreach (self::roles()->rolesOfUser($userId) as $role) {
                self::roles()->removeFromUser($userId, (int) $role['id']);
            }

            foreach ($roleIds as $roleId) {
                self::roles()->assignToUser($userId, $roleId, $actorId);
            }

            AuditService::log(
                'user.roles_assigned',
                'user',
                (string) $userId,
                'Assigned roles to ' . ($user['email'] ?? $userId),
                ['role_ids' => $roleIds],
                'notice'
            );
        });

        PermissionService::flush();

        return ['success' => true, 'message' => 'The roles have been assigned.'];
    }

    /**
     * Issue a temporary password and force a change at the next sign-in.
     */
    public static function resetPassword(int $userId, ?int $actorId = null): array
    {
        $user = self::users()->find($userId);

        if ($user === null) {
            return ['success' => false, 'message' => 'The account does not exist.', 'temporary_password' => null];
        }

        $temporary = AuthService::generateTemporaryPassword();

        Database::transaction(static function () use ($userId, $temporary, $user): void {
            self::users()->update($userId, [
                'password_hash'        => AuthService::hash($temporary),
                'must_change_password' => 1,
                'password_changed_at'  => gmdate('Y-m-d H:i:s'),
                'failed_login_count'   => 0,
                'locked_until'         => null,
            ]);

            AuditService::log(
                'user.password_reset',
                'user',
                (string) $userId,
                'Issued a temporary password for ' . ($user['email'] ?? $userId),
                [],
                'security'
            );
        });

        return [
            'success'           => true,
            'message'           => 'A temporary password has been issued. It must be changed at the next sign-in.',
            'temporary_password' => $temporary,
        ];
    }

    /**
     * Change the password of the signed-in user.
     *
     * @return array{success:bool,message:string,errors:array<string,string>}
     */
    public static function changeOwnPassword(int $userId, string $currentPassword, string $newPassword): array
    {
        $user = self::users()->find($userId);

        if ($user === null) {
            return ['success' => false, 'message' => 'The account does not exist.', 'errors' => []];
        }

        if (!password_verify($currentPassword, (string) $user['password_hash'])) {
            AuditService::security(
                'user.password_change_failed',
                'Current password verification failed',
                ['user_id' => $userId]
            );

            return [
                'success' => false,
                'message'  => 'The current password is not correct.',
                'errors'   => ['current_password' => 'The current password is not correct.'],
            ];
        }

        if (password_verify($newPassword, (string) $user['password_hash'])) {
            return [
                'success' => false,
                'message'  => 'The new password must differ from the current password.',
                'errors'   => ['password' => 'The new password must differ from the current password.'],
            ];
        }

        $violations = AuthService::passwordPolicyViolations($newPassword);

        if ($violations !== []) {
            return [
                'success' => false,
                'message'  => implode(' ', $violations),
                'errors'   => ['password' => implode(' ', $violations)],
            ];
        }

        Database::transaction(static function () use ($userId, $newPassword): void {
            self::users()->update($userId, [
                'password_hash'        => AuthService::hash($newPassword),
                'password_changed_at'  => gmdate('Y-m-d H:i:s'),
                'must_change_password' => 0,
            ]);

            AuditService::log(
                'user.password_changed',
                'user',
                (string) $userId,
                'Changed own password',
                [],
                'security'
            );
        });

        \App\Support\Session::markReauthenticated();

        return ['success' => true, 'message' => 'Your password has been changed.', 'errors' => []];
    }

    /**
     * Clear a lockout.
     */
    public static function unlock(int $userId, ?int $actorId = null): array
    {
        $user = self::users()->find($userId);

        if ($user === null) {
            return ['success' => false, 'message' => 'The account does not exist.'];
        }

        Database::transaction(static function () use ($userId, $user): void {
            self::users()->update($userId, [
                'locked_until'       => null,
                'failed_login_count' => 0,
            ]);

            AuditService::log(
                'user.unlocked',
                'user',
                (string) $userId,
                'Cleared the sign-in lockout for ' . ($user['email'] ?? $userId),
                [],
                'security'
            );
        });

        return ['success' => true, 'message' => 'The account has been unlocked.'];
    }

    /**
     * G6 helper: true when no other active account holds "permissions.delegate".
     */
    private static function isLastPermissionAdministrator(int $userId): bool
    {
        if (!PermissionService::has($userId, 'permissions.delegate')) {
            return false;
        }

        return PermissionService::countActiveHoldersOf('permissions.delegate', $userId) === 0;
    }
}
