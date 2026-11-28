<?php

declare(strict_types=1);

use App\Support\Database;
use App\Support\Migration;

/**
 * Report lifecycle: soft-deletable generation history and source-linked shares.
 *
 * Every share gets a source generation record so deleting a generated report
 * can immediately hide every share created from it. Rows are never physically
 * deleted here; deleted_at marks them as absent from the application while the
 * historical record remains in the database.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statements([
            // MySQL will not drop and re-add a constraint with the same name in
            // one ALTER statement, so each FK change is its own statement.
            'ALTER TABLE report_generations DROP FOREIGN KEY fk_report_generations_user',

            'ALTER TABLE report_generations
                MODIFY generated_by BIGINT UNSIGNED NULL,
                MODIFY format ENUM(\'pdf\',\'csv\',\'xlsx\',\'json\',\'share\') NOT NULL DEFAULT \'pdf\',
                ADD COLUMN generated_by_name VARCHAR(190) NULL AFTER generated_by,
                ADD COLUMN deleted_at DATETIME(6) NULL AFTER duration_ms,
                ADD COLUMN deleted_by BIGINT UNSIGNED NULL AFTER deleted_at,
                ADD COLUMN delete_reason VARCHAR(255) NULL AFTER deleted_by,
                ADD KEY idx_report_generations_deleted (deleted_at, generated_at)',

            'ALTER TABLE report_generations
                ADD CONSTRAINT fk_report_generations_user FOREIGN KEY (generated_by) REFERENCES users (id) ON DELETE SET NULL,
                ADD CONSTRAINT fk_report_generations_deleter FOREIGN KEY (deleted_by) REFERENCES users (id) ON DELETE SET NULL',

            'ALTER TABLE report_shares DROP FOREIGN KEY fk_report_shares_creator',

            'ALTER TABLE report_shares
                MODIFY created_by BIGINT UNSIGNED NULL,
                ADD COLUMN created_by_name VARCHAR(190) NULL AFTER created_by,
                ADD COLUMN deleted_at DATETIME(6) NULL AFTER last_viewed_at,
                ADD COLUMN deleted_by BIGINT UNSIGNED NULL AFTER deleted_at,
                ADD COLUMN delete_reason VARCHAR(255) NULL AFTER deleted_by,
                ADD KEY idx_report_shares_deleted (deleted_at, created_at)',

            'ALTER TABLE report_shares
                ADD CONSTRAINT fk_report_shares_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
                ADD CONSTRAINT fk_report_shares_deleter FOREIGN KEY (deleted_by) REFERENCES users (id) ON DELETE SET NULL',
        ]);

        // Preserve the displayed author even after a user account is removed.
        Database::execute(
            'UPDATE report_generations g
             LEFT JOIN users u ON u.id = g.generated_by
             SET g.generated_by_name = u.full_name
             WHERE g.generated_by_name IS NULL'
        );
        Database::execute(
            'UPDATE report_shares s
             LEFT JOIN users u ON u.id = s.created_by
             SET s.created_by_name = u.full_name
             WHERE s.created_by_name IS NULL'
        );

        // Older shares were created independently of generation history. Give
        // them a source generation so "delete the generated report" always
        // revokes every share built from that report.
        $legacyShares = Database::fetchAll(
            'SELECT id, report_type, title, filters, created_by, created_by_name, created_at
             FROM report_shares
             WHERE report_generation_id IS NULL
             ORDER BY id ASC'
        );

        foreach ($legacyShares as $share) {
            $filters = json_decode((string) ($share['filters'] ?? '{}'), true);
            if (!is_array($filters)) {
                $filters = [];
            }

            $generationId = Database::insert(
                'INSERT INTO report_generations
                    (report_type, format, filters, filters_hash, title, row_count, summary, generated_by, generated_by_name, generated_at)
                 VALUES
                    (:report_type, \'share\', :filters, :filters_hash, :title, 0, :summary, :generated_by, :generated_by_name, :generated_at)',
                [
                    'report_type'      => (string) ($share['report_type'] ?? 'weekly'),
                    'filters'          => json_encode($filters),
                    'filters_hash'     => hash('sha256', (string) json_encode($filters)),
                    'title'            => (string) ($share['title'] ?? 'Shared Report'),
                    'summary'          => json_encode(['filters' => $filters]),
                    'generated_by'     => $share['created_by'] !== null ? (int) $share['created_by'] : null,
                    'generated_by_name' => $share['created_by_name'] ?? null,
                    'generated_at'     => $share['created_at'],
                ]
            );

            Database::execute(
                'UPDATE report_shares SET report_generation_id = :generation_id WHERE id = :id',
                ['generation_id' => $generationId, 'id' => (int) $share['id']]
            );
        }
    }

    public function down(): void
    {
        $this->statements([
            'ALTER TABLE report_shares
                DROP FOREIGN KEY fk_report_shares_deleter,
                DROP FOREIGN KEY fk_report_shares_creator',

            'ALTER TABLE report_shares
                DROP KEY idx_report_shares_deleted,
                DROP COLUMN delete_reason,
                DROP COLUMN deleted_by,
                DROP COLUMN deleted_at,
                DROP COLUMN created_by_name,
                MODIFY created_by BIGINT UNSIGNED NOT NULL',

            'ALTER TABLE report_shares
                ADD CONSTRAINT fk_report_shares_creator FOREIGN KEY (created_by) REFERENCES users (id)',

            'ALTER TABLE report_generations
                DROP FOREIGN KEY fk_report_generations_deleter,
                DROP FOREIGN KEY fk_report_generations_user',

            'ALTER TABLE report_generations
                DROP KEY idx_report_generations_deleted,
                DROP COLUMN delete_reason,
                DROP COLUMN deleted_by,
                DROP COLUMN deleted_at,
                DROP COLUMN generated_by_name,
                MODIFY format ENUM(\'pdf\',\'csv\',\'xlsx\',\'json\') NOT NULL DEFAULT \'pdf\',
                MODIFY generated_by BIGINT UNSIGNED NOT NULL',

            'ALTER TABLE report_generations
                ADD CONSTRAINT fk_report_generations_user FOREIGN KEY (generated_by) REFERENCES users (id)',
        ]);
    }
};
