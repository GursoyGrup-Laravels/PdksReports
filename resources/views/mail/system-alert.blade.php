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
    $accent = $kind === \App\Notifications\SystemAlert::FIXED ? '#15803d' : '#b91c1c';
    $soft = $kind === \App\Notifications\SystemAlert::FIXED ? '#ecfdf3' : '#fdf0f0';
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
                    <td height="5" bgcolor="{{ $accent }}" style="height: 5px; font-size: 0; line-height: 0; background-color: {{ $accent }}; border-radius: 12px 12px 0 0;">&nbsp;</td>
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
                        <p class="text" style="{{ $text }}">{{ __("ui.system_mail_intro_{$kind}") }}</p>
                    </td>
                </tr>
                @foreach ($statuses as $status)
                    <tr>
                        <td style="padding: 0 28px 16px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td width="5" bgcolor="{{ $accent }}" style="width: 5px; font-size: 0; line-height: 0; background-color: {{ $accent }};">&nbsp;</td>
                                    <td class="box" bgcolor="{{ $soft }}" style="{{ $font }} padding: 14px 16px 6px; font-size: 15px; line-height: 22px; color: #333333; background-color: {{ $soft }};">
                                        @if (count($statuses) > 1)
                                            <p style="margin: 0 0 8px; font-size: 16px;"><strong>{{ $status['broken'] ? $status['check']->problem() : $status['check']->fixed() }}</strong></p>
                                        @endif
                                        @if (! in_array($status['check'], [\App\Enums\SystemCheckEnum::ExportQueue, \App\Enums\SystemCheckEnum::Disk], true))
                                            <p style="margin: 0 0 8px;"><strong>{{ __('ui.system_mail_last_success') }}:</strong> {{ $status['last_success_at']?->translatedFormat('d F Y H:i') ?? __('ui.system_mail_never') }}</p>
                                        @endif
                                        @if ($status['broken'])
                                            <p style="margin: 0 0 8px;"><strong>{{ __('ui.system_mail_impact') }}</strong> {{ $status['check']->impact() }}</p>
                                            <p style="margin: 0 0 8px;"><strong>{{ __('ui.system_mail_reason') }}:</strong> {{ $status['reason'] }}</p>
                                            <p style="margin: 0 0 8px;"><strong>{{ __('ui.system_mail_advice') }}</strong> {{ $status['advice'] }}</p>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endforeach
                <tr>
                    <td style="padding: 6px 28px 24px;">
                        <p class="text" style="{{ $text }}"><a href="{{ $panelUrl }}" style="color: #2456a6; font-weight: bold;">{{ __('ui.system_mail_open_panel') }}</a></p>
                        <p style="{{ $muted }} margin-bottom: 0;">{{ __('ui.system_mail_footer') }}</p>
                    </td>
                </tr>
            </table>
            <!--[if mso]></td></tr></table><![endif]-->
        </td>
    </tr>
</table>
</body>
</html>
