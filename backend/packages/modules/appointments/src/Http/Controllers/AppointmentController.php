<?php

declare(strict_types=1);

namespace Ibiz\Modules\Appointments\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\Appointments\Http\Resources\AppointmentResource;
use Ibiz\Modules\Appointments\Models\ApptAppointment;
use Ibiz\Modules\Appointments\Models\ApptDepartment;
use Ibiz\Modules\Appointments\Models\ApptResource;
use Ibiz\Modules\Appointments\Models\ApptSlot;
use Ibiz\Modules\Appointments\Models\ApptVisitType;
use Ibiz\Modules\Appointments\Services\AppointmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Company-tier appointments: list/create, lifecycle transitions, and
 * availability. The lifecycle + conflict checks live in AppointmentService.
 */
class AppointmentController extends Controller
{
    public function __construct(private readonly AppointmentService $service) {}

    public function index(Request $request): JsonResponse
    {
        $query = ApptAppointment::query()->with(['department', 'resource', 'visitType']);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('resource_id')) {
            $query->where('resource_id', (int) $request->input('resource_id'));
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', (int) $request->input('department_id'));
        }

        if ($request->filled('party_profile_id')) {
            $query->where('party_profile_id', (int) $request->input('party_profile_id'));
        }

        if ($request->filled('date')) {
            $query->where('appointment_date', (string) $request->input('date'));
        } elseif ($request->filled('from') || $request->filled('to')) {
            $query->when($request->filled('from'), fn (Builder $q) => $q->where('appointment_date', '>=', (string) $request->input('from')));
            $query->when($request->filled('to'), fn (Builder $q) => $q->where('appointment_date', '<=', (string) $request->input('to')));
        }

        $query->orderByDesc('appointment_date')->orderBy('start_time');

        $perPage = min(200, max(1, (int) $request->input('per_page', 20)));

        return response()->json([
            'success' => true,
            'data' => AppointmentResource::collection($query->paginate($perPage))->resolve(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $appointment = ApptAppointment::query()
            ->with(['department', 'resource', 'visitType'])
            ->findOrFail($id);

        return response()->json(['success' => true, 'data' => (new AppointmentResource($appointment))->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        // Idempotent replay for offline/terminal writes.
        if ($uuid = $request->input('client_uuid')) {
            $existing = ApptAppointment::query()->where('client_uuid', $uuid)->first();
            if ($existing) {
                return response()->json([
                    'success' => true,
                    'message' => 'Appointment already recorded',
                    'data' => (new AppointmentResource($existing->load(['department', 'resource', 'visitType'])))->resolve(),
                ]);
            }
        }

        $validated = $request->validate($this->rules());

        $appointment = $this->service->create($validated);
        $appointment->load(['department', 'resource', 'visitType']);

        return response()->json([
            'success' => true,
            'message' => 'Appointment created successfully',
            'data' => (new AppointmentResource($appointment))->resolve(),
        ], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $appointment = ApptAppointment::query()->findOrFail($id);

        if ($appointment->isTerminal()) {
            return response()->json(['success' => false, 'message' => 'A completed or cancelled appointment cannot be edited.'], 422);
        }

        $validated = $request->validate($this->rules($id, true));

        $appointment->update($validated);
        $appointment->refresh()->load(['department', 'resource', 'visitType']);

        return response()->json([
            'success' => true,
            'message' => 'Appointment updated successfully',
            'data' => (new AppointmentResource($appointment))->resolve(),
        ]);
    }

    public function confirm(string $id): JsonResponse
    {
        return $this->transition($id, ApptAppointment::STATUS_CONFIRMED);
    }

    public function checkIn(string $id): JsonResponse
    {
        return $this->transition($id, ApptAppointment::STATUS_CHECKED_IN);
    }

    public function start(string $id): JsonResponse
    {
        return $this->transition($id, ApptAppointment::STATUS_IN_PROGRESS);
    }

    public function complete(string $id): JsonResponse
    {
        return $this->transition($id, ApptAppointment::STATUS_COMPLETED);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null;

        return $this->transition($id, ApptAppointment::STATUS_CANCELLED, $reason);
    }

    public function availability(Request $request): JsonResponse
    {
        $request->validate([
            'date' => ['required', 'date'],
            'resource_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->service->availability(
                $request->filled('resource_id') ? (int) $request->input('resource_id') : null,
                (string) $request->input('date'),
                $request->filled('department_id') ? (int) $request->input('department_id') : null,
            ),
        ]);
    }

    private function transition(string $id, string $to, ?string $reason = null): JsonResponse
    {
        $appointment = ApptAppointment::query()->findOrFail($id);
        $appointment = $this->service->transition($appointment, $to, $reason);

        return response()->json([
            'success' => true,
            'message' => 'Appointment status updated',
            'data' => (new AppointmentResource($appointment->load(['department', 'resource', 'visitType'])))->resolve(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?int $id = null, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';
        $time = 'regex:/^\d{2}:\d{2}(:\d{2})?$/';

        return [
            'party_profile_id' => ['nullable', 'integer'],
            'subject_type' => ['nullable', 'string', 'max:80'],
            'subject_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer', Rule::exists(ApptDepartment::class, 'id')],
            'resource_id' => ['nullable', 'integer', Rule::exists(ApptResource::class, 'id')],
            'slot_id' => ['nullable', 'integer', Rule::exists(ApptSlot::class, 'id')],
            'visit_type_id' => ['nullable', 'integer', Rule::exists(ApptVisitType::class, 'id')],
            'appointment_date' => [$required, 'date'],
            'start_time' => [$required, $time],
            'end_time' => ['nullable', $time],
            'status' => ['nullable', Rule::in(ApptAppointment::STATUSES)],
            'payment_status' => ['nullable', Rule::in(['unpaid', 'partial', 'paid'])],
            'source' => ['nullable', Rule::in(['walk_in', 'desk', 'phone', 'online', 'terminal'])],
            'is_revisit' => ['boolean'],
            'allow_overbook' => ['boolean'],
            'fee_minor' => ['nullable', 'integer', 'min:0'],
            'discount_minor' => ['nullable', 'integer', 'min:0'],
            'paid_minor' => ['nullable', 'integer', 'min:0'],
            'complaint' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'metadata' => ['nullable', 'array'],
            'client_uuid' => ['nullable', 'string', 'max:80'],
        ];
    }
}
