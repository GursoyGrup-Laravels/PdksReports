{{--
    Masaüstü Outlook e-postayı Word motoruyla çizer: max-width, sınıf stilleri ve bağlantıya verilen
    iç boşluk yok sayılır. Bu yüzden düzen tabloyla, stiller satır içinde yazılır.
--}}
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <title>{{ $heading }}</title>
    <style>
        @media (prefers-color-scheme: dark) {
            .page { background-color: #1a1a1a !important; }
            .card { background-color: #2c2c2c !important; }
            .title { color: #ffffff !important; }
            .text { color: #cccccc !important; }
            .box { background-color: #3a3a3a !important; color: #e0e0e0 !important; }
        }
    </style>
</head>
<body style="margin: 0; padding: 0;">
@php
    $font = "font-family: 'Segoe UI', Helvetica, Arial, sans-serif;";
    $text = $font.' margin: 0 0 14px; font-size: 15px; line-height: 24px; color: #555555;';
    $muted = $font.' margin: 0 0 14px; font-size: 13px; line-height: 20px; color: #888888;';
@endphp
<table role="presentation" class="page" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f4f6f9" style="background-color: #f4f6f9;">
    <tr>
        <td align="center" style="padding: 24px 12px;">
            <!--[if mso]><table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
            <table role="presentation" class="card" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="max-width: 560px; background-color: #ffffff; border-radius: 12px;">
                <tr>
                    <td height="5" bgcolor="#2456a6" style="height: 5px; font-size: 0; line-height: 0; background-color: #2456a6; border-radius: 12px 12px 0 0;">&nbsp;</td>
                </tr>
                <tr>
                    <td align="center" style="padding: 26px 28px 0;">
                        <p style="{{ $font }} margin: 0 0 6px; font-size: 13px; font-weight: bold; letter-spacing: 1px; color: #2456a6;">GÜRSOY GRUP · PDKS RAPOR</p>
                        <h1 class="title" style="{{ $font }} margin: 0; padding: 0 0 18px; font-size: 22px; line-height: 30px; color: #1a1a1a;">{{ $heading }}</h1>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 0 28px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr><td height="1" bgcolor="#e6e9ec" style="height: 1px; font-size: 0; line-height: 0; background-color: #e6e9ec;">&nbsp;</td></tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 22px 28px 6px;">
                        <p class="text" style="{{ $text }}">{{ __('ui.hello') }} <strong>{{ $name }}</strong>,</p>
                        <p class="text" style="{{ $text }}">{{ $intro }}</p>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 0 28px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td width="5" bgcolor="#2456a6" style="width: 5px; font-size: 0; line-height: 0; background-color: #2456a6;">&nbsp;</td>
                                <td class="box" bgcolor="#eef3fb" style="{{ $font }} padding: 14px 16px; font-size: 15px; line-height: 22px; color: #333333; background-color: #eef3fb;">{{ __('ui.mail_login_email') }}: <strong>{{ $email }}</strong></td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td align="center" style="padding: 28px;">
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center">
                            <tr>
                                <td align="center" bgcolor="#2456a6" style="background-color: #2456a6; border-radius: 8px; mso-padding-alt: 14px 36px;">
                                    <a class="button" href="{{ $url }}" style="{{ $font }} display: inline-block; padding: 14px 36px; font-size: 16px; font-weight: bold; color: #ffffff; text-decoration: none;"><span style="color: #ffffff;">{{ __('ui.mail_set_password') }}</span></a>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 0 28px 24px;">
                        <p class="text" style="{{ $text }}">{{ __('ui.mail_link_expiry', ['hours' => $hours]) }}</p>
                        <p class="text" style="{{ $text }}">{{ __('ui.mail_panel_address') }}: <a href="{{ $panelUrl }}" style="color: #2456a6;">{{ $panelUrl }}</a></p>
                        <p style="{{ $muted }}">{{ __('ui.mail_ignore') }}</p>
                        <p style="{{ $muted }} margin-bottom: 0; word-break: break-all;">{{ __('ui.mail_button_fallback') }}<br><a href="{{ $url }}" style="color: #888888;">{{ $url }}</a></p>
                    </td>
                </tr>
            </table>
            <!--[if mso]></td></tr></table><![endif]-->
        </td>
    </tr>
</table>
</body>
</html>
