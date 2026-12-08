<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Controllers;

use Ibiz\Modules\Website\Enums\ContactSubmissionStatus;
use Ibiz\Modules\Website\Enums\ContentStatus;
use Ibiz\Modules\Website\Models\WebsiteCategory;
use Ibiz\Modules\Website\Models\WebsiteContactSubmission;
use Ibiz\Modules\Website\Models\WebsitePost;
use Ibiz\Modules\Website\Models\WebsiteProject;
use Ibiz\Modules\Website\Models\WebsiteTag;
use Ibiz\Modules\Website\Models\WebsiteTestimonial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Website analytics dashboard (company tier).
 *
 * The counts and recent rows are computed in a handful of aggregate queries
 * instead of fanning out to one list request per resource. Each metric is
 * gated by the same `website_<resource>:view` permission its list endpoint
 * uses, so a dashboard load can never disclose counts for a resource the
 * caller may not view — denied metrics come back as `null` (counts) or an
 * empty list (recent rows).
 */
class WebsiteDashboardController extends Controller
{
    private const DEFAULT_RECENT = 6;

    private const MAX_RECENT = 20;

    public function index(Request $request): JsonResponse
    {
        $recent = (int) $request->input('recent', self::DEFAULT_RECENT);

        if ($recent < 1) {
            $recent = self::DEFAULT_RECENT;
        }

        $recent = min($recent, self::MAX_RECENT);

        $user = $request->user();
        $can = static fn (string $permission): bool => $user !== null && $user->can($permission);

        return response()->json([
            'success' => true,
            'data' => [
                'counts' => $this->counts($can),
                'recent_posts' => $can('website_post:view') ? $this->recentPosts($recent) : [],
                'recent_submissions' => $can('website_contact_submission:view')
                    ? $this->recentSubmissions($recent)
                    : [],
            ],
        ]);
    }

    /**
     * @param  callable(string): bool  $can
     * @return array<string, int|null>
     */
    private function counts(callable $can): array
    {
        $counts = [
            'posts' => null,
            'published_posts' => null,
            'draft_posts' => null,
            'projects' => null,
            'published_projects' => null,
            'blog_categories' => null,
            'project_categories' => null,
            'tags' => null,
            'testimonials' => null,
            'published_testimonials' => null,
            'contact_submissions' => null,
            'new_contact_submissions' => null,
        ];

        if ($can('website_post:view')) {
            $row = WebsitePost::query()
                ->selectRaw(
                    'COUNT(*) AS total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS published, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS draft',
                    [ContentStatus::Published->value, ContentStatus::Draft->value],
                )
                ->first();

            $counts['posts'] = (int) ($row->total ?? 0);
            $counts['published_posts'] = (int) ($row->published ?? 0);
            $counts['draft_posts'] = (int) ($row->draft ?? 0);
        }

        if ($can('website_project:view')) {
            $row = WebsiteProject::query()
                ->selectRaw(
                    'COUNT(*) AS total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS published',
                    [ContentStatus::Published->value],
                )
                ->first();

            $counts['projects'] = (int) ($row->total ?? 0);
            $counts['published_projects'] = (int) ($row->published ?? 0);
        }

        if ($can('website_category:view')) {
            $byType = WebsiteCategory::query()
                ->selectRaw('content_type, COUNT(*) AS total')
                ->groupBy('content_type')
                ->pluck('total', 'content_type');

            $counts['blog_categories'] = (int) ($byType[WebsiteCategory::TYPE_BLOG] ?? 0);
            $counts['project_categories'] = (int) ($byType[WebsiteCategory::TYPE_PROJECT] ?? 0);
        }

        if ($can('website_tag:view')) {
            $counts['tags'] = WebsiteTag::query()->count();
        }

        if ($can('website_testimonial:view')) {
            $row = WebsiteTestimonial::query()
                ->selectRaw(
                    'COUNT(*) AS total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS published',
                    [ContentStatus::Published->value],
                )
                ->first();

            $counts['testimonials'] = (int) ($row->total ?? 0);
            $counts['published_testimonials'] = (int) ($row->published ?? 0);
        }

        if ($can('website_contact_submission:view')) {
            $row = WebsiteContactSubmission::query()
                ->selectRaw(
                    'COUNT(*) AS total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS new_total',
                    [ContactSubmissionStatus::New->value],
                )
                ->first();

            $counts['contact_submissions'] = (int) ($row->total ?? 0);
            $counts['new_contact_submissions'] = (int) ($row->new_total ?? 0);
        }

        return $counts;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentPosts(int $recent): array
    {
        return WebsitePost::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($recent)
            ->get()
            ->map(static fn (WebsitePost $post): array => [
                'id' => $post->id,
                'slug' => $post->slug,
                'title' => $post->title,
                'status' => $post->status?->value,
                'published_at' => $post->published_at?->toISOString(),
                'author_name' => $post->author_name,
                'created_at' => $post->created_at?->toISOString(),
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentSubmissions(int $recent): array
    {
        return WebsiteContactSubmission::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($recent)
            ->get()
            ->map(static fn (WebsiteContactSubmission $submission): array => [
                'id' => $submission->id,
                'name' => $submission->name,
                'email' => $submission->email,
                'subject' => $submission->subject,
                'status' => $submission->status?->value,
                'submitted_at' => $submission->submitted_at?->toISOString(),
                'created_at' => $submission->created_at?->toISOString(),
            ])
            ->all();
    }
}
