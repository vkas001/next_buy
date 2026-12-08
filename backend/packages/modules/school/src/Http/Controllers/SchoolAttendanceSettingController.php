<?php

declare(strict_types=1);

namespace Ibiz\Modules\School\Http\Controllers;

use App\Http\Controllers\Controller;
use Ibiz\Modules\School\Http\Resources\SchoolAttendanceSettingResource;
use Ibiz\Modules\School\Models\SchoolAttendanceSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Student attendance policy (company singleton). `show` returns defaults when
 * nothing is configured yet; `update` upserts the single row.
 */
class SchoolAttendanceSettingController extends Controller
{
    public function show(): JsonResponse
    {
        $settings = SchoolAttendanceSetting::query()->first()
            ?? new SchoolAttendanceSetting([
                'mode' => SchoolAttendanceSetting::MODE_DAILY,
                'grace_minutes' => 0,
                'late_after_minutes' => 10,
                'half_day_below_minutes' => 120,
                'min_present_minutes' => 240,
                'count_late_as_present' => true,
                'period_present_fraction' => 0.50,
            ]);

        return response()->json([
            'success' => true,
            'data' => (new SchoolAttendanceSettingResource($settings))->resolve(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::in(SchoolAttendanceSetting::MODES)],
            'grace_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'late_after_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'half_day_below_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'min_present_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'count_late_as_present' => ['boolean'],
            'period_present_fraction' => ['nullable', 'numeric', 'min:0', 'max:1'],
        ]);

        $settings = SchoolAttendanceSetting::query()->first()
            ?? new SchoolAttendanceSetting;

        $settings->fill($validated)->save();
        $settings->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Attendance settings saved',
            'data' => (new SchoolAttendanceSettingResource($settings))->resolve(),
        ]);
    }
}
