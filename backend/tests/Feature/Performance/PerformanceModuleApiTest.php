<?php

declare(strict_types=1);

namespace Tests\Feature\Performance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Company-tier performance (PMS) API (plan §16 H10): goal CRUD with derived
 * progress, review cycles with participants, reviews (self/manager/peer) with
 * submission, continuous feedback / PIP lifecycle, and the appraisal ->
 * increment matrix (score band -> %/amount, data record only).
 */
class PerformanceModuleApiTest extends PerformanceTestCase
{
    use InteractsWithPerformanceCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->installPerformanceModule();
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
            'performance.goals.index',
            'performance.goals.store',
            'performance.review-cycles.close',
            'performance.review-cycles.participants.store',
            'performance.reviews.submit',
            'performance.reviews.recommend-increment',
            'performance.feedback.close-pip',
            'performance.increment-mappings.resolve',
        ];

        foreach ($expected as $name) {
            $this->assertTrue(Route::getRoutes()->hasNamedRoute($name), "Expected route [{$name}].");
        }

        $submit = Route::getRoutes()->getByName('performance.reviews.submit');
        $this->assertNotNull($submit);
        $this->assertSame('api/company/performance/reviews/{id}/submit', $submit->uri());
        $this->assertContains('module.enabled:performance', $submit->gatherMiddleware());
        $this->assertContains('ensure.token.tenant.matches', $submit->gatherMiddleware());
        $this->assertContains('permission:performance:review:submit', $submit->gatherMiddleware());

        foreach ([
            'perf_core_marker',
            'perf_goals',
            'perf_review_cycles',
            'perf_review_cycle_participants',
            'perf_reviews',
            'perf_feedback',
            'perf_increment_mappings',
        ] as $table) {
            $this->assertTrue(Schema::connection('company')->hasTable($table), "Expected table [{$table}].");
        }
    }

    public function test_goal_crud_with_derived_progress(): void
    {
        $goalId = (int) DB::connection('company')->table('hrm_employees')->insertGetId([
            'employee_code' => 'EMP-0001',
            'first_name' => 'Alice',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $create = $this->authCompany()->postJson('/api/company/performance/goals', [
            'employee_id' => $goalId,
            'title' => 'Grow revenue 20%',
            'type' => 'okr',
            'period' => '2026-Q1',
            'target_value' => 100,
            'actual_value' => 50,
            'unit' => 'percent',
        ]);

        $create->assertCreated();
        $create->assertJsonPath('data.title', 'Grow revenue 20%');
        $create->assertJsonPath('data.type', 'okr');
        $this->assertEquals(50.0, $create->json('data.progress_percent'));
        $id = (int) $create->json('data.id');

        $this->authCompany()->getJson('/api/company/performance/goals?employee_id='.$goalId)
            ->assertOk()
            ->assertJsonPath('data.0.id', $id);

        $this->authCompany()->putJson("/api/company/performance/goals/{$id}", [
            'title' => 'Grow revenue 20%',
            'target_value' => 100,
            'actual_value' => 120,
        ])->assertOk();

        $this->assertEquals(100.0, $this->authCompany()
            ->getJson("/api/company/performance/goals/{$id}")
            ->json('data.progress_percent'));

        $this->authCompany()->deleteJson("/api/company/performance/goals/{$id}")->assertOk();
        $this->authCompany()->getJson("/api/company/performance/goals/{$id}")->assertNotFound();
    }

    public function test_review_cycle_participants_and_close(): void
    {
        $cycle = $this->authCompany()->postJson('/api/company/performance/review-cycles', [
            'name' => 'FY2082 H1 Appraisal',
            'period_from' => '2026-01-01',
            'period_to' => '2026-06-30',
            'status' => 'open',
        ]);

        $cycle->assertCreated();
        $cycle->assertJsonPath('data.status', 'open');
        $cycleId = (int) $cycle->json('data.id');

        // Enrol a self participant and a manager participant.
        foreach ([['self', null], ['manager', 9002]] as [$type, $reviewer]) {
            $this->authCompany()->postJson("/api/company/performance/review-cycles/{$cycleId}/participants", [
                'employee_id' => 9001,
                'reviewer_employee_id' => $reviewer,
                'review_type' => $type,
            ])->assertCreated()->assertJsonPath('data.review_type', $type);
        }

        // Duplicate enrolment is rejected.
        $this->authCompany()->postJson("/api/company/performance/review-cycles/{$cycleId}/participants", [
            'employee_id' => 9001,
            'review_type' => 'self',
        ])->assertStatus(422);

        $this->authCompany()->getJson("/api/company/performance/review-cycles/{$cycleId}/participants")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->authCompany()->postJson("/api/company/performance/review-cycles/{$cycleId}/close")
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        // Adding to a closed cycle is rejected.
        $this->authCompany()->postJson("/api/company/performance/review-cycles/{$cycleId}/participants", [
            'employee_id' => 9003,
            'review_type' => 'peer',
        ])->assertStatus(422);
    }

    public function test_review_submit_flow(): void
    {
        $reviewId = (int) $this->authCompany()->postJson('/api/company/performance/reviews', [
            'employee_id' => 9001,
            'reviewer_employee_id' => 9002,
            'review_type' => 'manager',
            'score' => 82,
            'comments' => 'Strong quarter.',
        ])->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');

        $submit = $this->authCompany()->postJson("/api/company/performance/reviews/{$reviewId}/submit");
        $submit->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->assertNotNull($submit->json('data.submitted_at'));

        // Submitting twice is rejected.
        $this->authCompany()->postJson("/api/company/performance/reviews/{$reviewId}/submit")
            ->assertStatus(422);
    }

    public function test_feedback_and_pip_lifecycle(): void
    {
        $pipId = (int) $this->authCompany()->postJson('/api/company/performance/feedback', [
            'employee_id' => 9001,
            'author_employee_id' => 9002,
            'type' => 'pip',
            'content' => '30-day improvement plan.',
            'is_pip' => true,
            'pip_status' => 'active',
            'pip_due_on' => '2026-11-01',
        ])->assertCreated()->assertJsonPath('data.pip_status', 'active')->json('data.id');

        $this->authCompany()->postJson("/api/company/performance/feedback/{$pipId}/close-pip")
            ->assertOk()
            ->assertJsonPath('data.pip_status', 'closed');

        // A non-PIP feedback record cannot be "closed".
        $noteId = (int) $this->authCompany()->postJson('/api/company/performance/feedback', [
            'employee_id' => 9001,
            'content' => 'Great demo.',
        ])->assertCreated()->json('data.id');

        $this->authCompany()->postJson("/api/company/performance/feedback/{$noteId}/close-pip")
            ->assertStatus(422);
    }

    public function test_increment_matrix_resolution_and_recommendation(): void
    {
        foreach ([
            ['Below', 0, 59, 0, null],
            ['Meets', 60, 79, 5, null],
            ['Exceeds', 80, 100, 10, 100000],
        ] as [$name, $min, $max, $percent, $amount]) {
            $this->authCompany()->postJson('/api/company/performance/increment-mappings', [
                'name' => $name,
                'min_score' => $min,
                'max_score' => $max,
                'increment_percent' => $percent,
                'increment_amount_minor' => $amount,
            ])->assertCreated();
        }

        $resolved = $this->authCompany()->postJson('/api/company/performance/increment-mappings/resolve', [
            'score' => 85,
        ]);

        $resolved->assertOk();
        $resolved->assertJsonPath('data.name', 'Exceeds');
        $this->assertEquals(10.0, $resolved->json('data.increment_percent'));
        $this->assertSame(100000, $resolved->json('data.increment_amount_minor'));

        $reviewId = (int) $this->authCompany()->postJson('/api/company/performance/reviews', [
            'employee_id' => 9001,
            'score' => 85,
        ])->json('data.id');

        $recommendation = $this->authCompany()->postJson(
            "/api/company/performance/reviews/{$reviewId}/recommend-increment"
        );

        $recommendation->assertOk();
        $this->assertEquals(10.0, $recommendation->json('data.increment_percent'));
        $this->assertSame(100000, $recommendation->json('data.increment_amount_minor'));
    }

    public function test_recommendation_is_rejected_when_no_band_covers_the_score(): void
    {
        $reviewId = (int) $this->authCompany()->postJson('/api/company/performance/reviews', [
            'employee_id' => 9001,
            'score' => 85,
        ])->json('data.id');

        $this->authCompany()->postJson("/api/company/performance/reviews/{$reviewId}/recommend-increment")
            ->assertStatus(422)
            ->assertJsonValidationErrors('score');
    }
}
