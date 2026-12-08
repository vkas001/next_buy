<?php

declare(strict_types=1);

namespace Tests\Feature\Website;

use Ibiz\Modules\Website\Enums\ContactSubmissionStatus;
use Ibiz\Modules\Website\Models\WebsiteContactSubmission;
use Tests\TenantTestCase;

/**
 * W5 contact submissions: public submit validation/rate limit/generic
 * response, hash-only abuse metadata, and the permission-gated inbox.
 */
class WebsiteContactSubmissionApiTest extends TenantTestCase
{
    use InteractsWithWebsiteCompany;

    private const HOST = 'contact.example.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->installWebsiteModule();
        $this->assignManagementUserToCompany();
        $this->provisionCompanyDatabase($this->company->id);
        $this->registerCompanyDomain(self::HOST);
        $this->createWebsiteSetting();
    }

    protected function tearDown(): void
    {
        $this->cleanupCompanyDatabase();

        parent::tearDown();
    }

    public function test_public_submit_stores_normalized_fields_and_hashes(): void
    {
        $response = $this->postJson('http://'.self::HOST.'/api/public/website/contact-submissions', [
            'form_key' => 'contact',
            'name' => '  Jane Client ',
            'email' => ' JANE@Example.test ',
            'phone' => '+977 1 5555555',
            'subject' => 'Enquiry',
            'message' => 'Please contact me.',
            'consent' => true,
            'source_url' => 'https://example.test/contact',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data', null);

        $submission = $this->onCompany(
            $this->company->id,
            fn (): ?WebsiteContactSubmission => WebsiteContactSubmission::query()->first(),
        );

        $this->assertNotNull($submission);
        $this->assertSame('Jane Client', $submission->name);
        $this->assertSame('jane@example.test', $submission->email);
        $this->assertSame('+977 1 5555555', $submission->phone);
        $this->assertSame(ContactSubmissionStatus::New, $submission->status);
        $this->assertNotNull($submission->consent_at);
        $this->assertNotNull($submission->submitted_at);
        $this->assertNotNull($submission->ip_hash);
        $this->assertNotNull($submission->user_agent_hash);
        $this->assertNotSame('127.0.0.1', $submission->ip_hash);
    }

    public function test_submit_validation_rejects_invalid_payloads(): void
    {
        $base = [
            'name' => 'Jane',
            'email' => 'jane@example.test',
            'message' => 'Hello',
            'consent' => true,
        ];

        // Consent omitted → 422.
        $this->postJson('http://'.self::HOST.'/api/public/website/contact-submissions', [
            'name' => 'Jane',
            'email' => 'jane@example.test',
            'message' => 'Hello',
        ])->assertStatus(422)->assertJsonValidationErrors('consent');

        $this->postJson('http://'.self::HOST.'/api/public/website/contact-submissions', [
            'name' => 'Jane',
            'email' => 'not-an-email',
            'message' => 'Hello',
            'consent' => true,
        ])->assertStatus(422)->assertJsonValidationErrors('email');

        $this->postJson('http://'.self::HOST.'/api/public/website/contact-submissions', array_merge($base, [
            'source_url' => 'http://insecure.example.test/contact',
        ]))->assertStatus(422)->assertJsonValidationErrors('source_url');

        $this->postJson('http://'.self::HOST.'/api/public/website/contact-submissions', array_merge($base, [
            'source_url' => 'javascript:alert(1)',
        ]))->assertStatus(422)->assertJsonValidationErrors('source_url');

        $this->postJson('http://'.self::HOST.'/api/public/website/contact-submissions', array_merge($base, [
            'message' => str_repeat('x', 5001),
        ]))->assertStatus(422)->assertJsonValidationErrors('message');
    }

    public function test_honeypot_submission_is_silently_discarded(): void
    {
        $response = $this->postJson('http://'.self::HOST.'/api/public/website/contact-submissions', [
            'name' => 'Bot',
            'email' => 'bot@example.test',
            'message' => 'Spam',
            'consent' => true,
            'website' => 'http://spam.example.test',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('success', true);

        $this->assertSame(
            0,
            $this->onCompany($this->company->id, fn (): int => WebsiteContactSubmission::query()->count()),
        );
    }

    public function test_submit_endpoint_is_rate_limited(): void
    {
        $payload = [
            'name' => 'Jane',
            'email' => 'jane@example.test',
            'message' => 'Hello',
            'consent' => true,
        ];

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('http://'.self::HOST.'/api/public/website/contact-submissions', $payload)->assertCreated();
        }

        $this->postJson('http://'.self::HOST.'/api/public/website/contact-submissions', $payload)
            ->assertStatus(429);
    }

    public function test_management_inbox_filters_status_and_notes(): void
    {
        $this->postJson('http://'.self::HOST.'/api/public/website/contact-submissions', [
            'name' => 'Jane',
            'email' => 'jane@example.test',
            'message' => 'Hello',
            'consent' => true,
        ])->assertCreated();

        $index = $this->authCompany()->getJson('/api/company/website/contact-submissions');

        $index->assertOk();
        $index->assertJsonCount(1, 'data');
        $index->assertJsonPath('data.0.status', 'new');

        $id = (int) $index->json('data.0.id');

        $this->authCompany()->getJson("/api/company/website/contact-submissions/{$id}")
            ->assertOk()
            ->assertJsonPath('data.email', 'jane@example.test')
            ->assertJsonMissingPath('data.ip_hash');

        $read = $this->authCompany()->putJson("/api/company/website/contact-submissions/{$id}/status", [
            'status' => 'read',
        ]);

        $read->assertOk();
        $read->assertJsonPath('data.status', 'read');
        $this->assertNotNull($read->json('data.read_at'));

        $this->authCompany()->putJson("/api/company/website/contact-submissions/{$id}/status", [
            'status' => 'nonsense',
        ])->assertStatus(422)->assertJsonValidationErrors('status');

        $noted = $this->authCompany()->postJson("/api/company/website/contact-submissions/{$id}/notes", [
            'note' => 'Called the client.',
        ]);

        $noted->assertOk();
        $this->assertStringContainsString('Called the client.', (string) $noted->json('data.internal_notes'));

        $this->authCompany()->getJson('/api/company/website/contact-submissions?status=replied')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_management_inbox_requires_permissions_and_stays_company_scoped(): void
    {
        $this->postJson('http://'.self::HOST.'/api/public/website/contact-submissions', [
            'name' => 'Jane',
            'email' => 'jane@example.test',
            'message' => 'Hello',
            'consent' => true,
        ])->assertCreated();

        [$token] = $this->createUserWithRole($this->accountantRole, 'inbox-no-perms');

        $this->withCompanyToken($token)->getJson('/api/company/website/contact-submissions')->assertForbidden();

        // A submission created under company B's host lives only in company B.
        $companyB = $this->provisionSecondCompany();
        $hostB = 'contact-b.example.test';
        $this->registerCompanyDomain($hostB, $companyB);

        $this->postJson('http://'.$hostB.'/api/public/website/contact-submissions', [
            'name' => 'Bob',
            'email' => 'bob@example.test',
            'message' => 'Hello from B',
            'consent' => true,
        ])->assertCreated();

        $this->assertSame(
            1,
            $this->onCompany($this->company->id, fn (): int => WebsiteContactSubmission::query()->count()),
        );
        $this->assertSame(
            1,
            $this->onCompany((int) $companyB->id, fn (): int => WebsiteContactSubmission::query()->count()),
        );

        $index = $this->authCompany()->getJson('/api/company/website/contact-submissions');

        $index->assertOk();
        $index->assertJsonCount(1, 'data');
        $this->assertSame('Jane', $index->json('data.0.name'));
    }
}
