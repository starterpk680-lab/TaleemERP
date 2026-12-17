{{-- One design for every platform email (App\Core\Mail\EmailTemplates). Inline styles and tables:
     the only layout that looks the same in Gmail, Outlook, Apple Mail and phone apps.
     Pictures are PNG (public/images/email, drawn by tools/email_art.py): mail apps do not show SVG. --}}
@php
    $c = $brand['primary'];
    $font = "'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
    $img = fn (string $name) => $brand['url'].'/images/email/'.$name.'.png';
@endphp
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $subject }}</title>
    <style>
        @media only screen and (max-width: 620px) {
            .container { width: 100% !important; }
            .px { padding-left: 22px !important; padding-right: 22px !important; }
            .tagline { display: none !important; }
            .title { font-size: 24px !important; }
            .btn a { display: block !important; }
        }
        a { color: {{ $c }}; }
    </style>
</head>
<body style="margin:0; padding:0; background:#f1f6f4; -webkit-text-size-adjust:100%; -ms-text-size-adjust:100%;">
    {{-- Inbox preview line (hidden in the email itself). --}}
    <div style="display:none; max-height:0; overflow:hidden; mso-hide:all; font-size:1px; line-height:1px; color:#f1f6f4;">{{ $preheader }}&#8199;&#65279;&#847;&#8199;&#65279;&#847;&#8199;&#65279;&#847;&#8199;&#65279;&#847;</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f1f6f4;">
        <tr>
            <td align="center" style="padding:28px 12px;">
                <table role="presentation" class="container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px; max-width:600px; background:#ffffff; border-radius:18px; overflow:hidden; border:1px solid #e4ece8;">
                    {{-- Header: logo + tagline --}}
                    <tr>
                        <td class="px" style="padding:26px 36px 6px 36px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
                                <td style="vertical-align:middle;">
                                    <a href="{{ $brand['url'] }}" style="text-decoration:none;">
                                        @if ($brand['logo'])
                                            <img src="{{ $brand['logo'] }}" alt="{{ $brand['name'] }}" height="34" style="display:block; height:34px; width:auto; border:0;">
                                        @else
                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
                                                <td style="vertical-align:middle;"><img src="{{ $brand['icon'] }}" alt="" width="34" height="34" style="display:block; width:34px; height:34px; border:0; border-radius:9px;"></td>
                                                <td style="vertical-align:middle; padding-left:10px; font-family:{!! $font !!}; font-size:20px; font-weight:700; color:#0f172a; letter-spacing:-0.3px;">{{ $brand['name'] }}</td>
                                            </tr></table>
                                        @endif
                                    </a>
                                </td>
                                @if ($brand['tagline'])
                                    <td class="tagline" align="right" style="vertical-align:middle; font-family:{!! $font !!}; font-size:13px; color:#7c8a99;">{{ $brand['tagline'] }}</td>
                                @endif
                            </tr></table>
                        </td>
                    </tr>

                    {{-- Illustration --}}
                    @if ($art)
                        <tr>
                            <td align="center" style="padding:14px 36px 0 36px;">
                                <img src="{{ $img($art) }}" alt="" width="280" height="160" style="display:block; width:280px; max-width:100%; height:auto; border:0;">
                            </td>
                        </tr>
                    @endif

                    {{-- Title + subtitle --}}
                    <tr>
                        <td class="px" align="center" style="padding:{{ $art ? '14px' : '24px' }} 44px 0 44px; font-family:{!! $font !!}; text-align:center;">
                            @if ($heading)
                                <h1 class="title" style="margin:0; font-size:28px; line-height:1.25; font-weight:800; color:#0f172a; letter-spacing:-0.4px;">{{ $heading }}</h1>
                            @endif
                            @if ($subtitle)
                                <p style="margin:12px 0 0 0; font-size:17px; line-height:1.55; color:#5b6b80;">{{ $subtitle }}</p>
                            @endif
                        </td>
                    </tr>

                    {{-- Body --}}
                    <tr>
                        <td class="px" style="padding:24px 44px 8px 44px; font-family:{!! $font !!}; font-size:15px; line-height:1.65; color:#334155;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="border-top:1px solid #e9efec; font-size:0; line-height:0; height:1px;">&nbsp;</td></tr></table>

                            @if ($section)
                                <h2 style="margin:22px 0 0 0; font-size:19px; line-height:1.3; font-weight:700; color:#0f172a; text-align:center;">{{ $section }}</h2>
                            @endif
                            <div style="height:16px; line-height:16px; font-size:16px;">&nbsp;</div>
                            @if ($greeting)
                                <p style="margin:0 0 14px 0;">{{ $greeting }}</p>
                            @endif
                            @foreach ($lines as $line)
                                <p style="margin:0 0 14px 0;">{!! $line !!}</p>
                            @endforeach

                            @if ($facts)
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 18px 0; background:#f4f8f6; border-radius:12px;">
                                    @foreach ($facts as $label => $value)
                                        <tr>
                                            <td style="padding:11px 16px; font-size:13px; color:#5b6b80; width:38%; vertical-align:top; {{ $loop->first ? '' : 'border-top:1px solid #e4ece8;' }}">{{ $label }}</td>
                                            <td style="padding:11px 16px; font-size:14px; color:#0f172a; font-weight:600; vertical-align:top; word-break:break-word; {{ $loop->first ? '' : 'border-top:1px solid #e4ece8;' }}">{{ $value }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            @endif

                            @if ($button)
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:10px 0 22px 0;"><tr><td align="center">
                                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn"><tr>
                                        <td align="center" bgcolor="{{ $c }}" style="border-radius:999px; background:{{ $c }};">
                                            <a href="{{ $button[1] }}" target="_blank" style="display:inline-block; padding:15px 34px; font-family:{!! $font !!}; font-size:16px; font-weight:600; color:{{ $brand['on_primary'] }}; text-decoration:none; border-radius:999px;">{{ $button[0] }}&nbsp;&nbsp;&rarr;</a>
                                        </td>
                                    </tr></table>
                                </td></tr></table>
                            @endif

                            @foreach ($after as $line)
                                <p style="margin:0 0 14px 0;">{!! $line !!}</p>
                            @endforeach

                            @if ($note)
                                <p style="margin:6px 0 0 0; font-size:13px; color:#64748b;">{{ $note }}</p>
                            @endif
                        </td>
                    </tr>

                    {{-- Need help? (school emails) --}}
                    @if ($audience !== 'team' && ($brand['support'] || $brand['whatsapp']))
                        <tr>
                            <td class="px" style="padding:10px 44px 6px 44px;">
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#eef7f3; border-radius:14px;">
                                    <tr>
                                        <td width="64" align="center" style="padding:18px 0 18px 18px; vertical-align:middle;">
                                            <img src="{{ $img('help') }}" alt="" width="40" height="40" style="display:block; width:40px; height:40px; border:0;">
                                        </td>
                                        <td style="padding:16px 20px 16px 14px; vertical-align:middle; font-family:{!! $font !!}; border-left:1px solid #d3e7dd;">
                                            <p style="margin:0; font-size:15px; font-weight:700; color:#0f172a;">Need help?</p>
                                            <p style="margin:3px 0 0 0; font-size:14px; line-height:1.5; color:#475569;">Just reply to this email — our team is happy to help.</p>
                                            <p style="margin:6px 0 0 0; font-size:14px; font-weight:600;">
                                                @if ($brand['support'])<a href="mailto:{{ $brand['support'] }}" style="color:{{ $c }}; text-decoration:none;">{{ $brand['support'] }} &rarr;</a>@endif
                                                @if ($brand['whatsapp'])<span style="color:#94a3b8;">{{ $brand['support'] ? ' · ' : '' }}</span><a href="https://wa.me/{{ $brand['whatsapp'] }}" style="color:{{ $c }}; text-decoration:none;">WhatsApp</a>@endif
                                            </p>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    @endif

                    {{-- Sign-off --}}
                    <tr>
                        <td class="px" align="center" style="padding:22px 44px 4px 44px; font-family:{!! $font !!}; font-size:14px; line-height:1.6; color:#5b6b80; text-align:center;">
                            @if ($audience === 'team')
                                Sent to the super admins of {{ $brand['name'] }}.
                            @else
                                Best regards,<br><strong style="color:#0f172a;">The {{ $brand['name'] }} Team</strong>
                            @endif
                        </td>
                    </tr>

                    {{-- Small print --}}
                    <tr>
                        <td class="px" align="center" style="padding:14px 44px 0 44px; font-family:{!! $font !!}; font-size:12px; line-height:1.6; color:#94a3b8; text-align:center;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="border-top:1px solid #e9efec; font-size:0; line-height:0; height:1px;">&nbsp;</td></tr></table>
                            @if ($brand['social'])
                                <p style="margin:14px 0 0 0;">
                                    @foreach ($brand['social'] as $label => $href)
                                        <a href="{{ $href }}" style="color:#64748b; text-decoration:none; font-weight:600;">{{ $label }}</a>@if (! $loop->last)<span style="color:#cbd5e1;">&nbsp;&nbsp;·&nbsp;&nbsp;</span>@endif
                                    @endforeach
                                </p>
                            @endif
                            <p style="margin:10px 0 0 0;">
                                @if ($audience !== 'team')You are receiving this email because of your account with {{ $brand['name'] }}.<br>@endif
                                <a href="{{ $brand['url'] }}" style="color:#64748b; text-decoration:none;">{{ $brand['host'] }}</a>{{ $brand['address'] ? ' · '.$brand['address'] : '' }}
                            </p>
                            @if ($button)
                                <p style="margin:10px 0 0 0; font-size:11px; color:#a3b1bf;">Button not working? Copy this link into your browser:<br><a href="{{ $button[1] }}" style="color:#7c8a99; word-break:break-all;">{{ $button[1] }}</a></p>
                            @endif
                        </td>
                    </tr>

                    {{-- Wave --}}
                    <tr>
                        <td style="padding:18px 0 0 0; line-height:0; font-size:0;">
                            <img src="{{ $img('wave') }}" alt="" width="600" height="56" style="display:block; width:100%; max-width:600px; height:auto; border:0;">
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
