<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SequenceRepository;

/**
 * Human readable reference numbers (INS-2026-00001, DMG-2026-00001, ...).
 */
final class SequenceService
{
    /** @var array<string,int> */
    private static array $counters = [];

    public const SEQUENCES = [
        'inspection' => 'INS',
        'damage'     => 'DMG',
        'issue'      => 'ISS',
        'report'     => 'RPT',
        'request'    => 'REQ',
    ];

    /**
     * Allocate the next reference number.
     *
     * The counter is incremented inside the caller's transaction so the
     * reference and the record it belongs to are committed together.
     */
    public static function next(string $entity, ?int $year = null): string
    {
        $prefix = self::SEQUENCES[$entity] ?? strtoupper(substr($entity, 0, 3));
        $year = $year ?? (int) gmdate('Y');
        $name = $prefix . '_' . $year;

        $value = self::counter()->next($name);

        return sprintf('%s-%d-%05d', $prefix, $year, $value);
    }

    private static function counter(): SequenceRepository
    {
        static $repository = null;

        if ($repository === null) {
            $repository = new SequenceRepository();
        }

        return $repository;
    }
}
