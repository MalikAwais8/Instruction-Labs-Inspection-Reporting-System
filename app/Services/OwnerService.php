<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RoleRepository;
use App\Models\UserRepository;
use App\Support\Database;

/**
 * Creation of the first system owner.
 *
 * The owner is the only account that may designate further owners
 * (system.owner.manage) and the only source of owner-only permission grants.
 */
final class OwnerService
{
    public const DEFAULT_EMAIL = 'muhammad.awais@cust.edu.pk';

    /**
     * Create the initial owner if it does not exist yet.
     *
     * @return array{created:bool,user_id:?int,password:?string,message:string}
     */
    public static function ensureOwner(
        string $email,
        string $fullName = 'System Administrator',
        ?string $password = null,
        string $roleCode = 'system_administrator'
    ): array {
        $email = UserRepository::normalizeEmail($email);
        $users = new UserRepository();

        $existing = $users->findByEmail($email);

        if ($existing !== null) {
            return [
                'created'  => false,
                'user_id'  => (int) $existing['id'],
                'password' => null,
                'message'  => 'The account ' . $email . ' already exists - the owner was not changed.',
            ];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['created' => false, 'user_id' => null, 'password' => null, 'message' => 'The e-mail address is not valid.'];
        }

        if (!SettingService::isAllowedEmailDomain($email)) {
            $domains = implode(', ', SettingService::allowedEmailDomains());

            return [
                'created'  => false,
                'user_id'  => null,
                'password' => null,
                'message'  => 'Only approved university domains may be used (' . $domains . ').',
            ];
        }

        $generated = false;

        if ($password === null || $password === '') {
            $password = AuthService::generateTemporaryPassword();
            $generated = true;
        }

        $violations = AuthService::passwordPolicyViolations($password);

        if ($violations !== []) {
            return [
                'created'  => false,
                'user_id'  => null,
                'password' => null,
                'message'  => 'The password does not satisfy the password policy: ' . implode(' ', $violations),
            ];
        }

        $userId = Database::transaction(static function () use ($users, $email, $fullName, $password, $roleCode): int {
            $userId = $users->create([
                'full_name'            => $fullName !== '' ? $fullName : 'System Administrator',
                'email'                => $email,
                'password_hash'        => AuthService::hash($password),
                'password_changed_at'  => gmdate('Y-m-d H:i:s'),
                'must_change_password' => 1,
                'status'               => 'active',
                'is_system_owner'      => 1,
                'timezone'             => SettingService::timezone(),
                'language'             => 'en',
                'email_verified_at'    => gmdate('Y-m-d H:i:s'),
                'note'                 => 'Initial system owner created by the installer.',
            ]);

            $roles = new RoleRepository();
            $role = $roles->findByCode($roleCode);

            if ($role !== null) {
                $roles->assignToUser($userId, (int) $role['id']);
            }

            AuditService::log(
                'user.created',
                'user',
                (string) $userId,
                'Created the initial system owner ' . $email,
                ['email' => $email, 'is_system_owner' => true],
                'security',
                ['id' => $userId, 'name' => $fullName]
            );

            return $userId;
        });

        PermissionService::flush();

        return [
            'created'  => true,
            'user_id'  => $userId,
            'password' => $generated ? $password : null,
            'message'  => 'The system owner ' . $email . ' has been created.',
        ];
    }
}
