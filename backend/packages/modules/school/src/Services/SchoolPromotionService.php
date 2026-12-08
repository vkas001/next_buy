<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Services;

use Ibiz\Modules\School\Models\SchoolAcademicYear;
use Ibiz\Modules\School\Models\SchoolClass;
use Ibiz\Modules\School\Models\SchoolSection;
use Ibiz\Modules\School\Models\SchoolStudentEnrollment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Guided promotion / rollover. Copies every active enrollment of a source year
 * into a target year, mapping class N → the next class by sort_order and
 * cloning the section name where it does not exist yet; students with no next
 * class are graduated. The old enrollments are marked `promoted`/`graduated`
 * and each student's active-year shortcut columns are updated to the new
 * section + roll number.
 */
class SchoolPromotionService
{
    /**
     * @return array{promoted: int, graduated: int, sections_created: int}
     */
    public function promote(SchoolAcademicYear $source, SchoolAcademicYear $target): array
    {
        return DB::connection('company')->transaction(function () use ($source, $target): array {
            $enrollments = SchoolStudentEnrollment::query()
                ->with(['student', 'section'])
                ->where('academic_year_id', $source->id)
                ->where('status', SchoolStudentEnrollment::STATUS_ACTIVE)
                ->get();

            $classes = SchoolClass::query()->orderBy('sort_order')->orderBy('id')->get();
            $nextClassByCurrent = $this->nextClassMap($classes);

            $promoted = 0;
            $graduated = 0;
            $sectionsCreated = 0;
            $rollCounters = [];

            foreach ($enrollments as $enrollment) {
                $student = $enrollment->student;
                if ($student === null) {
                    continue;
                }

                $currentClassId = $enrollment->section?->class_id;
                $nextClassId = $currentClassId !== null ? ($nextClassByCurrent[$currentClassId] ?? null) : null;

                if ($nextClassId === null) {
                    $enrollment->update([
                        'status' => SchoolStudentEnrollment::STATUS_GRADUATED,
                        'left_on' => $source->end_date,
                    ]);
                    $student->update(['is_active' => false]);
                    $graduated++;

                    continue;
                }

                $targetSection = $this->targetSection($nextClassId, $enrollment->section, $sectionsCreated);
                $key = $targetSection->id;
                $rollCounters[$key] = ($rollCounters[$key] ?? 0) + 1;

                SchoolStudentEnrollment::query()->updateOrCreate(
                    [
                        'student_id' => $student->id,
                        'academic_year_id' => $target->id,
                    ],
                    [
                        'section_id' => $targetSection->id,
                        'roll_no' => (string) $rollCounters[$key],
                        'status' => SchoolStudentEnrollment::STATUS_ACTIVE,
                        'joined_on' => $target->start_date,
                    ],
                );

                $enrollment->update([
                    'status' => SchoolStudentEnrollment::STATUS_PROMOTED,
                    'left_on' => $source->end_date,
                ]);

                $student->update([
                    'class_id' => $nextClassId,
                    'section_id' => $targetSection->id,
                    'roll_no' => (string) $rollCounters[$key],
                ]);

                $promoted++;
            }

            return [
                'promoted' => $promoted,
                'graduated' => $graduated,
                'sections_created' => $sectionsCreated,
            ];
        });
    }

    /**
     * @param  Collection<int, SchoolClass>  $classes
     * @return array<int, int|null> class_id → next class_id
     */
    private function nextClassMap($classes): array
    {
        $ordered = $classes->values();
        $map = [];
        foreach ($ordered as $index => $class) {
            $map[(int) $class->id] = $ordered->get($index + 1)?->id;
        }

        return $map;
    }

    private function targetSection(int $classId, ?SchoolSection $sourceSection, int &$created): SchoolSection
    {
        $name = $sourceSection?->name ?? 'A';

        $section = SchoolSection::query()
            ->where('class_id', $classId)
            ->where('name', $name)
            ->first();

        if ($section === null) {
            $section = SchoolSection::query()->create([
                'class_id' => $classId,
                'name' => $name,
                'capacity' => $sourceSection?->capacity ?? 0,
                'is_active' => true,
            ]);
            $created++;
        }

        return $section;
    }
}
