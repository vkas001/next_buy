<?php

namespace App\Http\Controllers;

use App\Models\OsPersonalizationSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OsPersonalizationController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $scope = $this->resolveScope($request);
        $row = $this->findSetting($scope);

        return response()->json([
            'data' => $this->toPayload($scope, $row),
            'meta' => ['exists' => $row !== null],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());
        $scope = $this->resolveScope($request);
        $existing = $this->findSetting($scope);
        $settings = $this->mergeSettings($existing?->settings ?? [], $validated);

        $row = OsPersonalizationSetting::query()->updateOrCreate(
            $scope,
            ['settings' => $settings]
        );

        return response()->json([
            'data' => $this->toPayload($scope, $row),
            'meta' => ['exists' => true],
        ]);
    }

    public function reset(Request $request): JsonResponse
    {
        $scope = $this->resolveScope($request);
        $this->findSetting($scope)?->delete();

        return response()->json([
            'data' => $this->toPayload($scope, null),
            'meta' => ['exists' => false],
        ]);
    }

    private function resolveScope(Request $request): array
    {
        return [
            'tenant_id' => (string) ($request->input('tenant_id') ?: (tenancy()->initialized ? tenant('id') : 'central')),
            'user_id' => (string) ($request->user()?->getKey() ?? $request->input('user_id', 'guest')),
            'auth_mode' => (string) ($request->input('auth_mode') ?: (tenancy()->initialized ? 'tenant' : 'central')),
        ];
    }

    private function findSetting(array $scope): ?OsPersonalizationSetting
    {
        return OsPersonalizationSetting::query()->where($scope)->first();
    }

    private function toPayload(array $scope, ?OsPersonalizationSetting $row): array
    {
        $settings = $this->mergeSettings($row?->settings ?? []);

        return array_merge($settings, [
            'id' => $row?->id,
            'tenant_id' => $scope['tenant_id'],
            'user_id' => $scope['user_id'],
            'auth_mode' => $scope['auth_mode'],
            'created_at' => $row?->created_at?->getTimestampMs() ?? now()->getTimestampMs(),
            'updated_at' => $row?->updated_at?->getTimestampMs() ?? now()->getTimestampMs(),
        ]);
    }

    private function defaults(): array
    {
        return [
            // Full frontend OS theme (camelCase), stored verbatim so the desktop
            // shell can round-trip its entire personalization state server-side.
            'os_theme' => [],
            // Desktop icon set (ids, labels, custom icons) — per-user, synced the
            // same way as os_theme so each user gets their own desktop layout.
            'desktop_icons' => [],
            'wallpaper_url' => 'https://images.unsplash.com/photo-1469474968028-56623f02e42e?q=80&w=2400&auto=format&fit=crop',
            'wallpaper_mode' => 'cover',
            'overlay_opacity' => 0.2,
            'theme_mode' => 'light',
            'accent_color' => '#2563EB',
            'ui_density' => 'compact',
            'brightness' => 100,
            'blur' => 0,
            'icon_size' => 64,
            'icon_font_size' => 13,
            'icon_style' => 'hero-outline',
            'icon_positions' => [],
            'widget_positions' => [],
            'window_frames' => [],
            'pinned_apps' => [],
            'hidden_desktop_apps' => [],
            'desktop_app_aliases' => [],
            'window_layout_version' => 1,
            'dash_dock_enabled' => false,
            'taskbar_position' => 'bottom',
            'taskbar_icon_size' => 'medium',
            'taskbar_show_labels' => false,
            'taskbar_show_running_indicators' => true,
            'taskbar_transparency' => 0.72,
            'taskbar_blur' => true,
            'taskbar_menu_layout' => 'windows',
            'taskbar_show_system_tray' => true,
            'taskbar_show_clock' => true,
            'taskbar_auto_hide' => false,
            'taskbar_alignment' => 'center',
            'taskbar_search_style' => 'icon',
            'taskbar_show_pinned_apps' => true,
            'taskbar_show_running_apps' => true,
            'shell_mode' => 'classic',
            'shell_advanced_custom' => false,
            'floating_dock_settings' => [
                'size' => 'medium',
                'showPreviews' => true,
                'autoHide' => false,
                'transparency' => 0.72,
                'blur' => true,
            ],
            'start_menu_settings' => [
                'layout' => 'windows',
                'showPinnedApps' => true,
                'showRecentApps' => true,
                'showCategories' => true,
                'showQuickActions' => true,
                'searchEnabled' => true,
                'width' => 'normal',
                'pinnedApps' => [],
                'positionMode' => 'auto',
                'positionPreset' => 'bottom-center',
                'customPosition' => [
                    'x' => 0,
                    'y' => 0,
                    'xUnit' => 'px',
                    'yUnit' => 'px',
                    'offsetX' => 0,
                    'offsetY' => 0,
                ],
            ],
            'widget_settings' => [
                'enabled' => true,
                'position' => 'right',
                'hideWhenWindowMaximized' => true,
                'opacity' => 1,
                'enabledWidgets' => ['clock', 'weather', 'activity', 'metrics'],
            ],
            'taskbar_business_context' => [
                'enabled' => true,
                'showCompany' => true,
                'showBranch' => true,
                'showFiscalYear' => true,
                'style' => 'compact',
                'position' => 'left',
            ],
            'window_chrome' => [
                'controlStyle' => 'macos',
                'controlPosition' => 'left',
                'titlebarDensity' => 'compact',
                'centerTitle' => true,
                'showWindowIcon' => false,
                'buttonIconMode' => 'hover',
            ],
        ];
    }

    private function mergeSettings(array ...$settings): array
    {
        $defaults = $this->defaults();
        $nestedKeys = ['floating_dock_settings', 'start_menu_settings', 'widget_settings', 'taskbar_business_context', 'window_chrome', 'os_theme'];
        $merged = $defaults;

        foreach ($settings as $settingSet) {
            foreach ($settingSet as $key => $value) {
                if (in_array($key, $nestedKeys, true) && is_array($value)) {
                    $merged[$key] = array_merge(
                        is_array($merged[$key] ?? null) ? $merged[$key] : $defaults[$key],
                        $value
                    );

                    continue;
                }

                $merged[$key] = $value;
            }
        }

        if (isset($merged['start_menu_settings']['customPosition']) && is_array($merged['start_menu_settings']['customPosition'])) {
            $merged['start_menu_settings']['customPosition'] = array_merge(
                $defaults['start_menu_settings']['customPosition'],
                $merged['start_menu_settings']['customPosition']
            );
        }

        return $merged;
    }

    private function rules(): array
    {
        return [
            'os_theme' => ['sometimes', 'array'],
            'desktop_icons' => ['sometimes', 'array'],
            'wallpaper_url' => ['sometimes', 'string', 'max:2048'],
            'wallpaper_mode' => ['sometimes', Rule::in(['cover', 'contain', 'center', 'stretch'])],
            'overlay_opacity' => ['sometimes', 'numeric', 'min:0', 'max:1'],
            'theme_mode' => ['sometimes', Rule::in(['light', 'dark'])],
            'accent_color' => ['sometimes', 'string', 'max:20'],
            'ui_density' => ['sometimes', Rule::in(['compact', 'comfortable'])],
            'brightness' => ['sometimes', 'integer', 'min:50', 'max:150'],
            'blur' => ['sometimes', 'integer', 'min:0', 'max:20'],
            'icon_size' => ['sometimes', 'integer', 'min:32', 'max:128'],
            'icon_font_size' => ['sometimes', 'integer', 'min:8', 'max:24'],
            'icon_style' => ['sometimes', Rule::in(['hero-outline', 'hero-solid', 'lucide', 'lucide-animated'])],
            'icon_positions' => ['sometimes', 'array'],
            'widget_positions' => ['sometimes', 'array'],
            'window_frames' => ['sometimes', 'array'],
            'pinned_apps' => ['sometimes', 'array'],
            'pinned_apps.*' => ['string'],
            'hidden_desktop_apps' => ['sometimes', 'array'],
            'hidden_desktop_apps.*' => ['string'],
            'desktop_app_aliases' => ['sometimes', 'array'],
            'window_layout_version' => ['sometimes', 'integer', 'min:1'],
            'dash_dock_enabled' => ['sometimes', 'boolean'],
            'taskbar_position' => ['sometimes', Rule::in(['bottom', 'top', 'left', 'right'])],
            'taskbar_icon_size' => ['sometimes', Rule::in(['small', 'medium', 'large'])],
            'taskbar_show_labels' => ['sometimes', 'boolean'],
            'taskbar_show_running_indicators' => ['sometimes', 'boolean'],
            'taskbar_transparency' => ['sometimes', 'numeric', 'min:0', 'max:1'],
            'taskbar_blur' => ['sometimes', 'boolean'],
            'taskbar_menu_layout' => ['sometimes', Rule::in(['windows', 'compact', 'grid', 'classic'])],
            'taskbar_show_system_tray' => ['sometimes', 'boolean'],
            'taskbar_show_clock' => ['sometimes', 'boolean'],
            'taskbar_auto_hide' => ['sometimes', 'boolean'],
            'taskbar_alignment' => ['sometimes', Rule::in(['left', 'center'])],
            'taskbar_search_style' => ['sometimes', Rule::in(['hidden', 'icon', 'box'])],
            'taskbar_show_pinned_apps' => ['sometimes', 'boolean'],
            'taskbar_show_running_apps' => ['sometimes', 'boolean'],
            'shell_mode' => ['sometimes', Rule::in(['classic', 'windowsTaskbar', 'hybrid', 'minimal'])],
            'shell_advanced_custom' => ['sometimes', 'boolean'],
            'floating_dock_settings' => ['sometimes', 'array'],
            'start_menu_settings' => ['sometimes', 'array'],
            'widget_settings' => ['sometimes', 'array'],
            'taskbar_business_context' => ['sometimes', 'array'],
            'window_chrome' => ['sometimes', 'array'],
            'window_chrome.controlStyle' => ['sometimes', Rule::in(['macos', 'windows'])],
            'window_chrome.controlPosition' => ['sometimes', Rule::in(['left', 'right'])],
            'window_chrome.titlebarDensity' => ['sometimes', Rule::in(['compact', 'comfortable'])],
            'window_chrome.centerTitle' => ['sometimes', 'boolean'],
            'window_chrome.showWindowIcon' => ['sometimes', 'boolean'],
            'window_chrome.buttonIconMode' => ['sometimes', Rule::in(['hover', 'always'])],
        ];
    }
}
