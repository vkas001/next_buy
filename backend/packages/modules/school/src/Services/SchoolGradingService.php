<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Services;

use Ibiz\Modules\School\Models\SchoolGradingScheme;

/**
 * Grading resolution. Bands are company data (a school may define its own
 * scale); when an examination has no scheme the Nepal default scale is used so
 * report cards still resolve. A percentage outside every band is ungraded (NG).
 */
class SchoolGradingService
{
    /**
     * The default (Nepal) scale used when no scheme is configured — data, not
     * behaviour: a school overrides it by attaching its own scheme.
     *
     * @var array<int, array{min_percent: float, max_percent: float, gpa: float|null, letter: string, remark: string}>
     */
    public const DEFAULT_BANDS = [
        ['min_percent' => 90.0, 'max_percent' => 100.0, 'gpa' => 4.0, 'letter' => 'A+', 'remark' => 'Outstanding'],
        ['min_percent' => 80.0, 'max_percent' => 89.99, 'gpa' => 3.6, 'letter' => 'A', 'remark' => 'Excellent'],
        ['min_percent' => 70.0, 'max_percent' => 79.99, 'gpa' => 3.2, 'letter' => 'B+', 'remark' => 'Very Good'],
        ['min_percent' => 60.0, 'max_percent' => 69.99, 'gpa' => 2.8, 'letter' => 'B', 'remark' => 'Good'],
        ['min_percent' => 50.0, 'max_percent' => 59.99, 'gpa' => 2.4, 'letter' => 'C+', 'remark' => 'Satisfactory'],
        ['min_percent' => 40.0, 'max_percent' => 49.99, 'gpa' => 2.0, 'letter' => 'C', 'remark' => 'Acceptable'],
        ['min_percent' => 35.0, 'max_percent' => 39.99, 'gpa' => 1.6, 'letter' => 'D', 'remark' => 'Partially Acceptable'],
        ['min_percent' => 0.0, 'max_percent' => 34.99, 'gpa' => 0.0, 'letter' => 'NG', 'remark' => 'Not Graded'],
    ];

    /**
     * The bands to grade against: the scheme's own bands, else the default scale.
     *
     * @return array<int, array{min_percent: float, max_percent: float, gpa: float|null, letter: string, remark: string}>
     */
    public function bandsFor(?SchoolGradingScheme $scheme): array
    {
        if ($scheme === null) {
            return self::DEFAULT_BANDS;
        }

        $bands = $scheme->bands()->get()->map(fn ($band): array => [
            'min_percent' => (float) $band->min_percent,
            'max_percent' => (float) $band->max_percent,
            'gpa' => $band->gpa !== null ? (float) $band->gpa : null,
            'letter' => (string) $band->letter,
            'remark' => (string) $band->remark,
        ])->all();

        return $bands !== [] ? $bands : self::DEFAULT_BANDS;
    }

    /**
     * @param  array<int, array<string, mixed>>  $bands
     * @return array{letter: string, gpa: float|null, remark: string}
     */
    public function gradeFor(?float $percentage, array $bands): array
    {
        if ($percentage === null) {
            return ['letter' => 'NG', 'gpa' => null, 'remark' => 'Not Graded'];
        }

        foreach ($bands as $band) {
            if ($percentage >= (float) $band['min_percent'] && $percentage <= (float) $band['max_percent']) {
                return [
                    'letter' => (string) $band['letter'],
                    'gpa' => $band['gpa'] !== null ? (float) $band['gpa'] : null,
                    'remark' => (string) $band['remark'],
                ];
            }
        }

        return ['letter' => 'NG', 'gpa' => null, 'remark' => 'Not Graded'];
    }
}
