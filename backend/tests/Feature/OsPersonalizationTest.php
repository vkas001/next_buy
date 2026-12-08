<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class OsPersonalizationTest extends TestCase
{
    use RefreshDatabase;

    private function issueCentralToken(User $user): string
    {
        $result = $user->createToken('auth_token');
        $result->token->forceFill(['tenant_id' => null])->save();

        return $result->accessToken;
    }

    public function test_show_returns_merged_defaults_when_nothing_saved(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->issueCentralToken($user))
            ->getJson('/api/central/os/personalization')
            ->assertOk()
            ->assertJsonPath('meta.exists', false)
            ->assertJsonPath('data.theme_mode', 'light')
            ->assertJsonPath('data.accent_color', '#2563EB')
            ->assertJsonPath('data.os_theme', []);
    }

    public function test_update_persists_full_os_theme_verbatim(): void
    {
        $user = User::factory()->create();

        $payload = [
            'os_theme' => [
                'wallpaper' => 'accent-vivid',
                'themeMode' => 'dark',
                'accentColor' => 'violet',
                'customAccent' => null,
                'gridSize' => 24,
                'soundEvents' => ['export' => false, 'entry' => true, 'audit' => true],
            ],
        ];

        $this->withToken($this->issueCentralToken($user))
            ->putJson('/api/central/os/personalization', $payload)
            ->assertOk()
            ->assertJsonPath('meta.exists', true)
            ->assertJsonPath('data.os_theme.wallpaper', 'accent-vivid')
            ->assertJsonPath('data.os_theme.themeMode', 'dark');

        $this->withToken($this->issueCentralToken($user))
            ->getJson('/api/central/os/personalization')
            ->assertOk()
            ->assertJsonPath('data.os_theme.wallpaper', 'accent-vivid')
            ->assertJsonPath('data.os_theme.themeMode', 'dark')
            ->assertJsonPath('data.os_theme.soundEvents.entry', true);
    }

    public function test_update_merges_into_existing_os_theme(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->issueCentralToken($user))
            ->putJson('/api/central/os/personalization', [
                'os_theme' => ['themeMode' => 'dark', 'wallpaper' => 'slate'],
            ])
            ->assertOk();

        $this->withToken($this->issueCentralToken($user))
            ->putJson('/api/central/os/personalization', [
                'os_theme' => ['accentColor' => 'emerald'],
            ])
            ->assertOk()
            ->assertJsonPath('data.os_theme.themeMode', 'dark')
            ->assertJsonPath('data.os_theme.wallpaper', 'slate')
            ->assertJsonPath('data.os_theme.accentColor', 'emerald');
    }

    public function test_reset_clears_saved_settings(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->issueCentralToken($user))
            ->putJson('/api/central/os/personalization', [
                'os_theme' => ['themeMode' => 'dark'],
            ])
            ->assertOk();

        $this->withToken($this->issueCentralToken($user))
            ->deleteJson('/api/central/os/personalization/reset')
            ->assertOk()
            ->assertJsonPath('meta.exists', false)
            ->assertJsonPath('data.os_theme', []);
    }

    public function test_update_persists_desktop_icons_verbatim(): void
    {
        $user = User::factory()->create();

        $payload = [
            'desktop_icons' => [
                'icons' => ['invoices', 'tenants', 'custom-123'],
                'labels' => ['invoices' => 'Bills'],
                'customs' => [
                    ['id' => 'custom-123', 'label' => 'Portal', 'icon' => 'globe', 'url' => 'https://example.com'],
                ],
            ],
        ];

        $this->withToken($this->issueCentralToken($user))
            ->putJson('/api/central/os/personalization', $payload)
            ->assertOk()
            ->assertJsonPath('meta.exists', true)
            ->assertJsonPath('data.desktop_icons.icons.0', 'invoices')
            ->assertJsonPath('data.desktop_icons.labels.invoices', 'Bills')
            ->assertJsonPath('data.desktop_icons.customs.0.label', 'Portal');

        $this->withToken($this->issueCentralToken($user))
            ->getJson('/api/central/os/personalization')
            ->assertOk()
            ->assertJsonPath('data.desktop_icons.icons', ['invoices', 'tenants', 'custom-123'])
            ->assertJsonPath('data.desktop_icons.customs.0.url', 'https://example.com');
    }

    public function test_update_replaces_desktop_icons_wholesale(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->issueCentralToken($user))
            ->putJson('/api/central/os/personalization', [
                'desktop_icons' => [
                    'icons' => ['invoices', 'tenants'],
                    'labels' => [],
                    'customs' => [],
                ],
            ])
            ->assertOk();

        // Second save drops an icon — numeric arrays must be replaced, not merged.
        $this->withToken($this->issueCentralToken($user))
            ->putJson('/api/central/os/personalization', [
                'desktop_icons' => [
                    'icons' => ['invoices'],
                    'labels' => [],
                    'customs' => [],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.desktop_icons.icons', ['invoices']);
    }

    public function test_desktop_icons_are_scoped_per_user(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();

        Passport::actingAs($first);
        $this->putJson('/api/central/os/personalization', [
            'desktop_icons' => ['icons' => ['invoices'], 'labels' => [], 'customs' => []],
        ])->assertOk();

        Passport::actingAs($second);
        $this->getJson('/api/central/os/personalization')
            ->assertOk()
            ->assertJsonPath('meta.exists', false)
            ->assertJsonPath('data.desktop_icons', []);
    }
}
