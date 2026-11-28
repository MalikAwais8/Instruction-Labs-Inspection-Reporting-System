<?php

declare(strict_types=1);

use App\Support\Migration;

/**
 * Add administrator-controlled branding and filter settings for PDF reports.
 *
 * Existing values are preserved on re-run; only the catalog metadata is
 * refreshed so the settings remain visible and typed correctly.
 */
return new class extends Migration {
    public function up(): void
    {
        $this->statement(
            "INSERT INTO system_settings
                (setting_key, setting_value, value_type, category, label, description, is_sensitive, created_at, updated_at)
             VALUES
                ('report.pdf_monogram', '', 'string', 'report', 'PDF monogram', 'Dedicated monogram embedded in generated PDF reports.', 0, NOW(6), NOW(6)),
                ('report.pdf_monogram_size', '36', 'int', 'report', 'PDF monogram size (points)', 'Print size of the PDF monogram, between 16 and 96 points.', 0, NOW(6), NOW(6)),
                ('report.pdf_filter_period', '1', 'bool', 'report', 'PDF filter: date range', 'Show the selected reporting period in generated PDFs.', 0, NOW(6), NOW(6)),
                ('report.pdf_filter_block', '0', 'bool', 'report', 'PDF filter: block', 'Show the selected block in generated PDFs.', 0, NOW(6), NOW(6)),
                ('report.pdf_filter_lab', '0', 'bool', 'report', 'PDF filter: lab', 'Show the selected lab in generated PDFs.', 0, NOW(6), NOW(6)),
                ('report.pdf_filter_executive', '0', 'bool', 'report', 'PDF filter: executive', 'Show the selected executive in generated PDFs.', 0, NOW(6), NOW(6)),
                ('report.pdf_filter_status', '0', 'bool', 'report', 'PDF filter: status', 'Show the selected status in generated PDFs.', 0, NOW(6), NOW(6)),
                ('report.pdf_filter_result', '0', 'bool', 'report', 'PDF filter: result', 'Show the selected result in generated PDFs.', 0, NOW(6), NOW(6))
             ON DUPLICATE KEY UPDATE
                value_type = VALUES(value_type),
                category = VALUES(category),
                label = VALUES(label),
                description = VALUES(description),
                is_sensitive = VALUES(is_sensitive)"
        );
    }

    public function down(): void
    {
        $this->statement(
            "DELETE FROM system_settings WHERE setting_key IN (
                'report.pdf_monogram',
                'report.pdf_monogram_size',
                'report.pdf_filter_period',
                'report.pdf_filter_block',
                'report.pdf_filter_lab',
                'report.pdf_filter_executive',
                'report.pdf_filter_status',
                'report.pdf_filter_result'
            )"
        );
    }
};
