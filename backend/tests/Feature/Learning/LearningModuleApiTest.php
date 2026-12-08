<?php

declare(strict_types=1);

namespace Tests\Feature\Learning;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Company-tier learning / LMS API (plan §16 H11): the course catalogue with
 * modules + lessons, employee enrollments with progress/completion, the skill
 * matrix, certifications with renewal, and assessments that auto-issue a
 * certificate on a pass.
 */
class LearningModuleApiTest extends LearningTestCase
{
    use InteractsWithLearningCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installLearningModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_routes_and_tables_are_registered(): void
    {
        $expected = [
            'learning.courses.index',
            'learning.course-modules.store',
            'learning.lessons.store',
            'learning.enrollments.progress',
            'learning.skill-matrix.store',
            'learning.certifications.renew',
            'learning.assessments.result',
        ];

        foreach ($expected as $name) {
            $this->assertTrue(Route::getRoutes()->hasNamedRoute($name), "Expected route [{$name}].");
        }

        $result = Route::getRoutes()->getByName('learning.assessments.result');
        $this->assertNotNull($result);
        $this->assertSame('api/company/learning/assessments/{id}/result', $result->uri());
        $this->assertContains('module.enabled:learning', $result->gatherMiddleware());
        $this->assertContains('ensure.token.tenant.matches', $result->gatherMiddleware());
        $this->assertContains('permission:learning:assessment:result', $result->gatherMiddleware());

        foreach ([
            'learn_core_marker',
            'learn_courses',
            'learn_course_modules',
            'learn_lessons',
            'learn_enrollments',
            'learn_skill_matrix',
            'learn_certifications',
            'learn_assessments',
        ] as $table) {
            $this->assertTrue(Schema::connection('company')->hasTable($table), "Expected table [{$table}].");
        }
    }

    public function test_course_with_modules_and_lessons(): void
    {
        $course = $this->authCompany()->postJson('/api/company/learning/courses', [
            'code' => 'SAFE-101',
            'title' => 'Workplace Safety',
            'category' => 'Compliance',
            'delivery_mode' => 'blended',
            'duration_hours' => 8,
            'validity_months' => 12,
        ]);

        $course->assertCreated();
        $course->assertJsonPath('data.code', 'SAFE-101');
        $course->assertJsonPath('data.delivery_mode', 'blended');
        $this->assertSame(12, $course->json('data.validity_months'));
        $courseId = (int) $course->json('data.id');

        $module = $this->authCompany()->postJson('/api/company/learning/course-modules', [
            'course_id' => $courseId,
            'title' => 'Hazards & PPE',
            'sort_order' => 1,
        ]);
        $module->assertCreated();
        $moduleId = (int) $module->json('data.id');

        $this->authCompany()->postJson('/api/company/learning/lessons', [
            'module_id' => $moduleId,
            'title' => 'Identifying hazards',
            'content_type' => 'video',
            'content_url' => 'https://cdn.example.test/safety/1.mp4',
            'duration_minutes' => 15,
        ])->assertCreated()->assertJsonPath('data.content_type', 'video');

        // Modules are listed in curriculum order for the course.
        $this->authCompany()->getJson('/api/company/learning/course-modules?course_id='.$courseId)
            ->assertOk()
            ->assertJsonPath('data.0.id', $moduleId);
    }

    public function test_enrollment_progress_completes_at_100(): void
    {
        $employeeId = (int) DB::connection('company')->table('hrm_employees')->insertGetId([
            'employee_code' => 'EMP-1001',
            'first_name' => 'Nita',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $courseId = (int) $this->authCompany()->postJson('/api/company/learning/courses', [
            'code' => 'ONB-001',
            'title' => 'Onboarding',
        ])->json('data.id');

        $enrollment = $this->authCompany()->postJson('/api/company/learning/enrollments', [
            'course_id' => $courseId,
            'hrm_employee_id' => $employeeId,
        ]);
        $enrollment->assertCreated();
        $enrollment->assertJsonPath('data.status', 'enrolled');
        $enrollment->assertJsonPath('data.hrm_employee_id', $employeeId);
        $enrollmentId = (int) $enrollment->json('data.id');

        $this->authCompany()->postJson("/api/company/learning/enrollments/{$enrollmentId}/progress", [
            'progress_percent' => 40,
        ])->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.progress_percent', 40);

        $this->authCompany()->postJson("/api/company/learning/enrollments/{$enrollmentId}/progress", [
            'progress_percent' => 100,
        ])->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.progress_percent', 100);

        $this->assertNotNull(
            $this->authCompany()->getJson("/api/company/learning/enrollments/{$enrollmentId}")
                ->json('data.completed_at')
        );
    }

    public function test_skill_matrix_crud(): void
    {
        $skill = $this->authCompany()->postJson('/api/company/learning/skill-matrix', [
            'hrm_employee_id' => 7,
            'skill' => 'Excel',
            'level' => 4,
            'assessed_on' => '2026-10-01',
        ]);

        $skill->assertCreated();
        $skill->assertJsonPath('data.skill', 'Excel');
        $skill->assertJsonPath('data.level', 4);

        // Level must stay within 1..5.
        $this->authCompany()->postJson('/api/company/learning/skill-matrix', [
            'hrm_employee_id' => 7,
            'skill' => 'Excel',
            'level' => 9,
        ])->assertStatus(422);
    }

    public function test_certification_manual_record_and_renewal(): void
    {
        $certification = $this->authCompany()->postJson('/api/company/learning/certifications', [
            'hrm_employee_id' => 3,
            'title' => 'First Aid',
            'issued_on' => '2025-01-15',
            'expires_on' => '2026-01-15',
            'renewal_required' => true,
        ]);

        $certification->assertCreated();
        $certification->assertJsonPath('data.title', 'First Aid');

        $certificationId = (int) $certification->json('data.id');

        $renewed = $this->authCompany()->postJson("/api/company/learning/certifications/{$certificationId}/renew", [
            'expires_on' => '2027-01-15',
        ]);

        $renewed->assertOk();
        $renewed->assertJsonPath('data.status', 'active');
        $renewed->assertJsonPath('data.expires_on', '2027-01-15');
        $this->assertNotNull($renewed->json('data.renewed_on'));
    }

    public function test_assessment_fail_then_pass_issues_certificate_and_completes_enrollment(): void
    {
        $courseId = (int) $this->authCompany()->postJson('/api/company/learning/courses', [
            'code' => 'FOOD-HYG',
            'title' => 'Food Hygiene',
            'validity_months' => 24,
        ])->json('data.id');

        $enrollmentId = (int) $this->authCompany()->postJson('/api/company/learning/enrollments', [
            'course_id' => $courseId,
            'hrm_employee_id' => 11,
        ])->json('data.id');

        $assessmentId = (int) $this->authCompany()->postJson('/api/company/learning/assessments', [
            'course_id' => $courseId,
            'enrollment_id' => $enrollmentId,
            'hrm_employee_id' => 11,
            'title' => 'Food Hygiene Quiz',
            'max_score' => 100,
            'passing_score' => 60,
        ])->json('data.id');

        // Fail: no certificate, enrollment untouched.
        $failed = $this->authCompany()->postJson("/api/company/learning/assessments/{$assessmentId}/result", [
            'score' => 45,
        ]);
        $failed->assertOk();
        $failed->assertJsonPath('data.status', 'failed');
        $this->assertNull($failed->json('data.certification_id'));
        $this->assertNull($failed->json('certification'));

        // Pass: certificate auto-issued with an expiry derived from validity_months.
        $passed = $this->authCompany()->postJson("/api/company/learning/assessments/{$assessmentId}/result", [
            'score' => 82,
        ]);
        $passed->assertOk();
        $passed->assertJsonPath('data.status', 'passed');
        $passed->assertJsonPath('certification.title', 'Food Hygiene Certificate');
        $passed->assertJsonPath('certification.renewal_required', true);

        $certificationId = (int) $passed->json('certification.id');
        $this->assertSame((int) $passed->json('data.certification_id'), $certificationId);
        $this->assertStringStartsWith('CERT-', (string) $passed->json('certification.certificate_no'));

        $this->assertSame(
            now()->addMonths(24)->toDateString(),
            $passed->json('certification.expires_on')
        );

        // The linked enrollment is completed on the pass.
        $this->authCompany()->getJson("/api/company/learning/enrollments/{$enrollmentId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.progress_percent', 100);

        // Re-recording a pass is idempotent: same certificate, no duplicate.
        $again = $this->authCompany()->postJson("/api/company/learning/assessments/{$assessmentId}/result", [
            'score' => 90,
        ]);
        $again->assertOk();
        $this->assertSame($certificationId, (int) $again->json('data.certification_id'));
    }
}
