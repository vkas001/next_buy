<?php

declare(strict_types=1);

namespace Ibiz\Modules\Website\Http\Controllers;

use Ibiz\Modules\Website\Http\Resources\PublicWebsiteContextResource;
use Ibiz\Modules\Website\Http\Resources\PublicWebsiteSettingResource;
use Ibiz\Modules\Website\Models\WebsiteSetting;
use Ibiz\Modules\Website\Services\WebsiteCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Unauthenticated public website API.
 *
 * The route group is guarded by ResolvePublicWebsite, which has already
 * resolved the request host to a company, initialized tenancy, and activated
 * the company connection — so the CompanyScoped WebsiteSetting query below
 * always reads exactly the resolved company's database.
 */
class PublicWebsiteController extends Controller
{
    public function context(Request $request, WebsiteCacheService $cache): JsonResponse
    {
        $company = $request->attributes->get('website_company');
        $setting = $this->setting();

        $payload = $cache->rememberContext(
            (string) tenant()->id,
            (int) $company->id,
            fn (): array => [
                'realm' => 'company',
                'company' => [
                    'id' => (int) $company->id,
                    'name' => (string) $company->name,
                    'code' => $company->alias ?: ($company->short_name ?: null),
                ],
                'website' => [
                    'active' => (bool) $setting->is_active,
                    'locale' => (string) ($setting->locale ?: 'en'),
                    'timezone' => (string) ($setting->timezone ?: 'Asia/Kathmandu'),
                ],
            ],
        );

        return response()->json([
            'data' => (new PublicWebsiteContextResource($payload))->resolve(),
        ]);
    }

    public function settings(Request $request, WebsiteCacheService $cache): JsonResponse
    {
        $companyId = (int) $request->attributes->get('website_company_id');
        $setting = $this->setting();

        $payload = $cache->rememberSettings(
            (string) tenant()->id,
            $companyId,
            fn (): array => (new PublicWebsiteSettingResource($setting))->resolve(),
        );

        return response()->json([
            'data' => $payload,
        ]);
    }

    protected function setting(): WebsiteSetting
    {
        return WebsiteSetting::query()->first()
            ?? new WebsiteSetting(WebsiteSetting::defaults());
    }
}
