<?php

declare(strict_types=1);

namespace Ibiz\Modules\Hrm\Http\Resources;

use Illuminate\Http\Request;

/**
 * Employee resource for list responses. Statutory identifiers are sensitive
 * (plan §4.2/§14) and are detail-only, so they are omitted from the paginated
 * employee list and included only by `EmployeeResource` on a single show.
 */
class EmployeeListResource extends EmployeeResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);

        unset($data['pan_number'], $data['ssf_number'], $data['citizenship_number'], $data['national_id']);

        return $data;
    }
}
