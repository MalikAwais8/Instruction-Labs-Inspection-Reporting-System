<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ReportGenerationRepository;
use App\Models\ReportShareRepository;
use App\Support\Database;
use App\Support\HttpException;

/**
 * Permission-aware, audited soft deletion for generated reports and shares.
 *
 * Deleting a generation also hides every share created from it, so recipients
 * lose access immediately. Deleting a share leaves the source generation in
 * the history. No row is physically removed.
 */
final class ReportLifecycleService
{
    public function __construct(
        private ReportGenerationRepository $generations = new ReportGenerationRepository(),
        private ReportShareRepository $shares = new ReportShareRepository()
    ) {
    }

    /**
     * @return array{generation:int,shares:int}
     */
    public function deleteGeneration(int $generationId, ?int $actorId, bool $deleteAny): array
    {
        return Database::transaction(function () use ($generationId, $actorId, $deleteAny): array {
            $generation = $this->generations->findActive($generationId);
            if ($generation === null) {
                throw new HttpException(404, 'Generated report not found.');
            }

            if (!$deleteAny) {
                $owner = (int) ($generation['generated_by'] ?? 0);
                if ($actorId === null || $owner !== $actorId) {
                    throw new HttpException(403, 'You can only delete your own generated reports.');
                }
            }

            $reason = $deleteAny ? 'Deleted by administrator' : 'Deleted by report owner';
            $shares = $this->shares->softDeleteForGeneration($generationId, $actorId, 'Source generated report deleted');
            $deleted = $this->generations->softDelete($generationId, $actorId, $reason);

            if ($deleted === 0) {
                throw new HttpException(409, 'This generated report was already deleted.');
            }

            AuditService::log(
                $deleteAny ? 'reports.generation.deleted_any' : 'reports.generation.deleted_own',
                'report_generation',
                (string) $generationId,
                'Deleted generated report ' . ($generation['title'] ?? ('#' . $generationId)),
                [
                    'generation'     => $generation,
                    'shares_deleted' => $shares,
                    'reason'         => $reason,
                ],
                $deleteAny ? 'notice' : 'info'
            );

            return ['generation' => $deleted, 'shares' => $shares];
        });
    }

    public function deleteShare(int $shareId, ?int $actorId, bool $deleteAny): void
    {
        Database::transaction(function () use ($shareId, $actorId, $deleteAny): void {
            $share = $this->shares->find($shareId);
            if ($share === null) {
                throw new HttpException(404, 'Report share not found.');
            }

            if (!$deleteAny) {
                $owner = (int) ($share['created_by'] ?? 0);
                if ($actorId === null || $owner !== $actorId) {
                    throw new HttpException(403, 'You can only delete your own report shares.');
                }
            }

            $reason = $deleteAny ? 'Deleted by administrator' : 'Deleted by share owner';
            $deleted = $this->shares->softDelete($shareId, $actorId, $reason);

            if ($deleted === 0) {
                throw new HttpException(409, 'This report share was already deleted.');
            }

            AuditService::log(
                $deleteAny ? 'reports.share.deleted_any' : 'reports.share.deleted_own',
                'report_share',
                (string) $shareId,
                'Deleted report share ' . ($share['reference_code'] ?? ('#' . $shareId)),
                ['share' => $share, 'reason' => $reason],
                $deleteAny ? 'notice' : 'info'
            );
        });
    }
}
