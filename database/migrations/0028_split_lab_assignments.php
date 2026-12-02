<?php

declare(strict_types=1);

use App\Services\LabSplitService;
use App\Services\SettingService;
use App\Support\Database;
use App\Support\Migration;

/**
 * Split large quick-mode labs across several IT executives.
 *
 * A lab assignment can now own a consecutive PC range. Generated work keeps
 * one requirement per assignment/range, so a split lab can have several open
 * inspection shares in the same period. Legacy rows keep NULL ranges and still
 * behave as whole-lab assignments.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statements([
            'ALTER TABLE user_assignments
                ADD COLUMN pc_start INT NULL AFTER lab_id,
                ADD COLUMN pc_end INT NULL AFTER pc_start',

            'ALTER TABLE inspection_requirements
                ADD COLUMN assignment_id BIGINT UNSIGNED NULL AFTER block_id,
                ADD COLUMN pc_start INT NULL AFTER assigned_exec_id,
                ADD COLUMN pc_end INT NULL AFTER pc_start,
                ADD KEY idx_requirements_assignment (assignment_id),
                ADD CONSTRAINT fk_requirements_assignment
                    FOREIGN KEY (assignment_id) REFERENCES user_assignments (id) ON DELETE SET NULL',

            'ALTER TABLE inspection_requirements
                DROP INDEX uq_requirements_period_lab,
                ADD UNIQUE KEY uq_requirements_period_lab_assignment (period_id, lab_id, assignment_id)',
        ]);

        Database::execute(
            'INSERT INTO system_settings
                (setting_key, setting_value, value_type, category, label, description, is_sensitive, created_at, updated_at)
             VALUES
                (:key, :value, \'int\', \'assignments\', :label, :description, 0, NOW(6), NOW(6))
             ON DUPLICATE KEY UPDATE value_type = VALUES(value_type), category = VALUES(category),
                label = VALUES(label), description = VALUES(description)',
            [
                'key'         => LabSplitService::SETTING_KEY,
                'value'       => (string) LabSplitService::DEFAULT_THRESHOLD,
                'label'       => 'Split lab PC threshold',
                'description' => 'Quick-mode labs with more PCs than this can be split between two or more IT executives. Existing assignments are not changed automatically.',
            ]
        );

        SettingService::flush();
    }

    public function down(): void
    {
        Database::execute(
            'DELETE FROM system_settings WHERE setting_key = :key',
            ['key' => LabSplitService::SETTING_KEY]
        );

        $this->statements([
            'ALTER TABLE inspection_requirements
                DROP FOREIGN KEY fk_requirements_assignment,
                DROP INDEX idx_requirements_assignment,
                DROP INDEX uq_requirements_period_lab_assignment,
                ADD UNIQUE KEY uq_requirements_period_lab (period_id, lab_id)',
            'ALTER TABLE inspection_requirements
                DROP COLUMN assignment_id,
                DROP COLUMN pc_start,
                DROP COLUMN pc_end',
            'ALTER TABLE user_assignments
                DROP COLUMN pc_start,
                DROP COLUMN pc_end',
        ]);

        SettingService::flush();
    }
};
