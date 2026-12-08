<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\LoginAlert;
use App\Notifications\TwoFactorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EmailThemeTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('themeProvider')]
    public function test_renders_ibiz_brand_markers_for_each_theme(string $theme, string $accentHex): void
    {
        $html = View::make('emails.auth-notification', [
            'theme' => $theme,
            'title' => 'Sample Title',
            'greeting' => 'Hello Tester,',
            'intro' => 'An intro line for the preheader.',
            'lines' => ['Body line one.'],
            'meta' => ['Time' => '2026-08-23 10:00:00', 'Device' => 'Test Browser'],
            'footer_note' => 'Stay safe.',
        ])->render();

        $this->assertStringContainsString('The Business Operating System', $html);
        $this->assertStringContainsString('infinity', $html);
        $this->assertStringContainsString('BiZ', $html);
        $this->assertStringContainsString($accentHex, $html);
        $this->assertStringContainsString('iBIZ OS', $html);
        $this->assertStringContainsString('An intro line for the preheader.', $html);
        $this->assertStringContainsString('Sample Title', $html);
        // Boot-screen-flavoured dark header gradient.
        $this->assertStringContainsString('#0f172a', $html);
    }

    public static function themeProvider(): array
    {
        return [
            ['info', '#005fb8'],
            ['success', '#15803d'],
            ['warning', '#b45309'],
            ['danger', '#be123c'],
        ];
    }

    public function test_two_factor_code_renders_dedicated_code_block(): void
    {
        $html = View::make('emails.auth-notification', [
            'theme' => 'info',
            'title' => 'Two-Factor Verification',
            'greeting' => 'Hello,',
            'intro' => 'Use the code below.',
            'lines' => [],
            'code' => '482913',
        ])->render();

        $this->assertStringContainsString('482913', $html);
        $this->assertStringContainsString('letter-spacing:0.3em', $html);
        $this->assertStringContainsString('Verification code', $html);
    }

    public function test_two_factor_notification_passes_code_view_var(): void
    {
        $user = User::factory()->create();

        $message = (new TwoFactorCode('482913'))->toMail($user);

        $this->assertSame('emails.auth-notification', $message->view);
        $this->assertSame('482913', $message->viewData['code'] ?? null);
    }

    public function test_login_alert_notification_uses_the_themed_view(): void
    {
        $user = User::factory()->create();

        $notification = new LoginAlert('127.0.0.1', 'Test Browser', now());
        $message = $notification->toMail($user);

        $this->assertInstanceOf(MailMessage::class, $message);
        $view = $message->view ?? null;
        $this->assertSame('emails.auth-notification', $view);
        $this->assertStringContainsStringIgnoringCase('login', (string) $message->subject);
    }
}
