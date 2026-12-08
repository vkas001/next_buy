{{-- iBIZ OS transactional mail — table-based, client-safe, no external assets --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? config('app.name') }}</title>
</head>
@php
    $theme = $theme ?? 'info';
    $themes = [
        'info'    => ['#005fb8', '#eaf2fc'],
        'success' => ['#15803d', '#e7f6ec'],
        'warning' => ['#b45309', '#fdf3e3'],
        'danger'  => ['#be123c', '#fdecef'],
    ];
    [$accent] = $themes[$theme] ?? $themes['info'];
@endphp
<body style="margin:0;padding:0;background:#f1f5f9;font-family:'Segoe UI',Helvetica,Arial,sans-serif;color:#0f172a;-webkit-font-smoothing:antialiased;">
    {{-- Inbox preheader --}}
    <div style="display:none;max-height:0;overflow:hidden;mso-hide:all;">{{ $intro ?? ($title ?? '') }}</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:28px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="640" cellpadding="0" cellspacing="0" style="max-width:640px;width:100%;background:#ffffff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;box-shadow:0 10px 30px rgba(15,23,42,.08);">

                    {{-- Header — mirrors the OS boot screen --}}
                    <tr>
                        <td style="background:#0f172a;background-image:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);padding:24px 32px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td style="font-family:'Segoe UI',Helvetica,Arial,sans-serif;">
                                        <span style="font-size:21px;font-weight:700;color:#ffffff;letter-spacing:-0.02em;">infinity</span><span style="font-size:21px;font-weight:700;color:#8ab4f8;">BiZ</span>
                                        <span style="display:inline-block;margin-left:10px;padding-left:12px;border-left:1px solid rgba(255,255,255,0.25);font-size:9px;letter-spacing:0.32em;text-transform:uppercase;color:#94a3b8;vertical-align:middle;">The Business<br>Operating System</span>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr><td style="height:4px;background:{{ $accent }};font-size:0;line-height:0;">&nbsp;</td></tr>

                    {{-- Title --}}
                    <tr>
                        <td style="padding:26px 32px 0 32px;">
                            <p style="margin:0 0 6px 0;font-size:11px;font-weight:600;letter-spacing:0.18em;text-transform:uppercase;color:#64748b;">{{ config('app.name') }}</p>
                            <h1 style="margin:0;font-size:21px;line-height:1.25;font-weight:700;color:{{ $accent }};">{{ $title ?? 'Notification' }}</h1>
                        </td>
                    </tr>

                    {{-- Body --}}
                    <tr>
                        <td style="padding:16px 32px 30px 32px;">
                            @if(!empty($greeting))
                                <p style="margin:0 0 12px 0;font-size:15px;font-weight:600;color:#0f172a;">{{ $greeting }}</p>
                            @endif

                            @if(!empty($intro))
                                <p style="margin:0 0 14px 0;font-size:14px;line-height:1.65;color:#334155;">{{ $intro }}</p>
                            @endif

                            @if(!empty($lines) && is_array($lines))
                                @foreach($lines as $line)
                                    <p style="margin:0 0 10px 0;font-size:14px;line-height:1.65;color:#334155;">{{ $line }}</p>
                                @endforeach
                            @endif

                            {{-- Verification code block (TwoFactorCode) --}}
                            @if(!empty($code))
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0;">
                                    <tr>
                                        <td align="center" style="background:#eaf2fc;border:1px solid #bfd8f5;border-radius:12px;padding:18px 16px;">
                                            <div style="font-family:'Cascadia Code',Consolas,'Courier New',monospace;font-size:30px;font-weight:700;letter-spacing:0.3em;color:#00488d;">{{ $code }}</div>
                                            <div style="margin-top:6px;font-size:10px;letter-spacing:0.22em;text-transform:uppercase;color:#64748b;">Verification code</div>
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            @if(!empty($meta) && is_array($meta))
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0 4px 0;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                                    @foreach($meta as $label => $value)
                                        <tr>
                                            <td style="padding:10px 14px;border-bottom:1px solid #eef2f7;width:34%;font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:0.06em;">{{ $label }}</td>
                                            <td style="padding:10px 14px;border-bottom:1px solid #eef2f7;font-size:13px;color:#0f172a;word-break:break-word;">{{ $value }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            @endif

                            @if(!empty($footer_note))
                                <p style="margin:18px 0 0 0;font-size:13px;line-height:1.6;color:#64748b;">{{ $footer_note }}</p>
                            @endif
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td style="padding:16px 32px;border-top:1px solid #e2e8f0;background:#f8fafc;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td style="font-size:11px;color:#94a3b8;">&copy; {{ date('Y') }} {{ config('app.name') }} &middot; The Business Operating System</td>
                                    <td align="right" style="font-size:9px;letter-spacing:0.18em;text-transform:uppercase;color:#cbd5e1;">Security&nbsp;notification</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
