<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Align the users.status column with the values used by the application.
 *
 * The account forms, UserService and UserRepository all use "inactive" for
 * archived accounts, but the original identity migration omitted it from the
 * ENUM. Without this migration, archiving or setting an account to inactive
 * fails at the database layer.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statement(
            "ALTER TABLE users
             MODIFY COLUMN status ENUM('pending','active','inactive','suspended','deactivated') NOT NULL DEFAULT 'pending'"
        );
    }

    public function down(): void
    {
        $this->statement("UPDATE users SET status = 'deactivated' WHERE status = 'inactive'");

        $this->statement(
            "ALTER TABLE users
             MODIFY COLUMN status ENUM('pending','active','suspended','deactivated') NOT NULL DEFAULT 'pending'"
        );
    }
};
