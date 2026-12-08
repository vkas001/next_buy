<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Controllers;

use Ibiz\Modules\Website\Http\Requests\UpsertWebsiteSettingRequest;
use Ibiz\Modules\Website\Http\Resources\WebsiteSettingResource;
use Ibiz\Modules\Website\Models\WebsiteSetting;
use Ibiz\Modules\Website\Services\WebsiteCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Authenticated management of the company website settings singleton.
 *
 * Routes live under api/company/website/settings and are gated by
 * `permission:website_settings:view|edit`; the active company connection is
 * established by resolve.tenant.scope, so WebsiteSetting reads/writes the
 * company database the request resolved to.
 */
class WebsiteSettingController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $setting = WebsiteSetting::query()->first()
            ?? new WebsiteSetting(WebsiteSetting::defaults());

        return response()->json([
            'success' => true,
            'data' => (new WebsiteSettingResource($setting))->resolve(),
        ]);
    }

    public function update(UpsertWebsiteSettingRequest $request, WebsiteCacheService $cache): JsonResponse
    {
        $setting = WebsiteSetting::query()->first() ?? new WebsiteSetting;

        $setting->fill($request->validated());
        $setting->save();

        $cache->forget((string) tenant()->id, (int) config('tenant.company_id'));

        return response()->json([
            'success' => true,
            'message' => 'Website settings updated successfully.',
            'data' => (new WebsiteSettingResource($setting))->resolve(),
        ]);
    }
}
