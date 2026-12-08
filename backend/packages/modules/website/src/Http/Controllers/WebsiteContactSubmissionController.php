<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Website\Enums\ContactSubmissionStatus;
use Ibiz\Modules\Website\Http\Requests\StoreContactSubmissionNoteRequest;
use Ibiz\Modules\Website\Http\Requests\UpdateContactSubmissionStatusRequest;
use Ibiz\Modules\Website\Http\Resources\WebsiteContactSubmissionResource;
use Ibiz\Modules\Website\Models\WebsiteContactSubmission;
use Ibiz\Modules\Website\Support\WebsiteListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Company-tier contact-submission inbox (plan §5.1 / §3.5).
 *
 * Reads and writes only the active company database (CompanyScoped), so a
 * management user can never see another company's inbox. The public submit
 * endpoint never touches this controller's permission surface.
 */
class WebsiteContactSubmissionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = WebsiteContactSubmission::query();

        if ($request->filled('status')) {
            $status = (string) $request->input('status');

            if (in_array($status, ContactSubmissionStatus::values(), true)) {
                $query->where('status', $status);
            }
        }

        if ($request->filled('form_key')) {
            $query->where('form_key', (string) $request->input('form_key'));
        }

        if (($search = WebsiteListQuery::search($request)) !== null) {
            $needle = '%'.WebsiteListQuery::escapeLike($search).'%';

            $query->where(function (Builder $inner) use ($needle): void {
                $inner->where('name', 'like', $needle)
                    ->orWhere('email', 'like', $needle)
                    ->orWhere('subject', 'like', $needle);
            });
        }

        $query
            ->orderBy(WebsiteListQuery::sortBy($request, ['id', 'submitted_at', 'created_at', 'status'], 'submitted_at'), WebsiteListQuery::sortDirection($request, 'desc'))
            ->orderBy('id', 'desc');

        return WebsiteContactSubmissionResource::collection($query->paginate(WebsiteListQuery::perPage($request)));
    }

    public function show(string $id): WebsiteContactSubmissionResource
    {
        return new WebsiteContactSubmissionResource(WebsiteContactSubmission::findOrFail($id));
    }

    public function updateStatus(UpdateContactSubmissionStatusRequest $request, string $id): WebsiteContactSubmissionResource
    {
        $submission = WebsiteContactSubmission::findOrFail($id);
        $status = ContactSubmissionStatus::from((string) $request->validated('status'));

        $submission->status = $status;

        if ($status !== ContactSubmissionStatus::New && $submission->read_at === null) {
            $submission->read_at = now();
        }

        if ($status === ContactSubmissionStatus::Replied && $submission->replied_at === null) {
            $submission->replied_at = now();
        }

        $submission->save();

        return new WebsiteContactSubmissionResource($submission->refresh());
    }

    public function addNote(StoreContactSubmissionNoteRequest $request, string $id): WebsiteContactSubmissionResource
    {
        $submission = WebsiteContactSubmission::findOrFail($id);

        $note = trim((string) $request->validated('note'));
        $entry = '['.now()->format('Y-m-d H:i').'] '.$note;

        $submission->internal_notes = $submission->internal_notes === null || $submission->internal_notes === ''
            ? $entry
            : $submission->internal_notes."\n".$entry;

        $submission->save();

        return new WebsiteContactSubmissionResource($submission->refresh());
    }
}
