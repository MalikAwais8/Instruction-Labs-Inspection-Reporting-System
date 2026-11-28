<?php

declare(strict_types=1);

use App\Support\Database;
use App\Support\Migration;

/**
 * Make the phone digit setting genuinely configurable.
 *
 * Migration 0022 installed a fixed "never more than 11" description even
 * though the limit is read from settings. This migration updates only that
 * explanation; administrators choose the limit in Admin -> Settings. The
 * 30-digit ceiling matches the users.phone VARCHAR(30) column.
 */
return new class extends Migration {
    private const KEY = 'general.phone_max_digits';

    private const OLD_DESCRIPTION = 'Maximum number of digits accepted in a phone number (never more than 11).';

    private const NEW_DESCRIPTION = 'Maximum number of digits accepted in a phone number. Increase this limit to accept longer numbers, up to 30 digits.';

    public function up(): void
    {
        $this->setDescription(self::NEW_DESCRIPTION);
    }

    public function down(): void
    {
        $this->setDescription(self::OLD_DESCRIPTION);
    }

    /**
     * Rewrite only the visible explanation, preserving the administrator's
     * value, value type, owner and timestamps. updated_at is written back
     * explicitly because the column has ON UPDATE CURRENT_TIMESTAMP(6).
     */
    private function setDescription(string $description): void
    {
        $row = Database::fetchOne(
            'SELECT updated_at FROM system_settings WHERE setting_key = :key',
            ['key' => self::KEY]
        );

        if ($row === null) {
            return;
        }

        Database::execute(
            'UPDATE system_settings
                SET description = :description, updated_at = :updated_at
              WHERE setting_key = :key',
            [
                'description' => $description,
                'updated_at'  => $row['updated_at'],
                'key'         => self::KEY,
            ]
        );

        \App\Services\SettingService::flush();
    }
};
