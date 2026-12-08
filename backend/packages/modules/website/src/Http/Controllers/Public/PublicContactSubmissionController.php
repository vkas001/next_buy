<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Controllers\Public;

use Ibiz\Modules\Website\Enums\ContactSubmissionStatus;
use Ibiz\Modules\Website\Http\Requests\StoreContactSubmissionRequest;
use Ibiz\Modules\Website\Models\WebsiteContactSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/**
 * Public contact form endpoint (plan §3.5 / §5.2).
 *
 * The response is always the same generic success envelope — it never reveals
 * whether an email or a prior submission exists, and a filled honeypot is
 * silently discarded without persisting. Abuse metadata is stored only as
 * hashes.
 */
class PublicContactSubmissionController extends Controller
{
    public function store(StoreContactSubmissionRequest $request): JsonResponse
    {
        if ($request->filled('website')) {
            return $this->success();
        }

        $data = $request->validated();

        $submission = new WebsiteContactSubmission;
        $submission->fill([
            'form_key' => $data['form_key'] ?? 'contact',
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'subject' => $data['subject'] ?? null,
            'message' => $data['message'],
            'consent_at' => now(),
            'source_url' => $data['source_url'] ?? null,
            'status' => ContactSubmissionStatus::New,
            'submitted_at' => now(),
            'ip_hash' => $this->hash($request->ip()),
            'user_agent_hash' => $this->hash($request->userAgent()),
        ]);

        $submission->save();

        return $this->success();
    }

    protected function success(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Thank you for your message. We will respond as soon as possible.',
        ], 201);
    }

    protected function hash(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return hash_hmac('sha256', $value, (string) (config('app.key') ?: 'ibiz-website'));
    }
}
