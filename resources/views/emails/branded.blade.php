{{-- One design for every platform email (App\Core\Mail\EmailTemplates). Inline styles and tables:
     the only layout that looks the same in Gmail, Outlook, Apple Mail and phone apps. --}}
@php($c = $brand['primary'])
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
        @media only screen and (max-width: 600px) {
            .container { width: 100% !important; }
            .px { padding-left: 20px !important; padding-right: 20px !important; }
            .btn a { display: block !important; }
        }
        a { color: {{ $c }}; }
    </style>
</head>
<body style="margin:0; padding:0; background:#f3f5f8; -webkit-text-size-adjust:100%; -ms-text-size-adjust:100%;">
    {{-- Inbox preview line (hidden in the email itself). --}}
    <div style="display:none; max-height:0; overflow:hidden; mso-hide:all; font-size:1px; line-height:1px; color:#f3f5f8;">{{ $preheader }}&#8199;&#65279;&#847;&#8199;&#65279;&#847;&#8199;&#65279;&#847;&#8199;&#65279;&#847;</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f3f5f8;">
        <tr>
            <td align="center" style="padding:32px 12px;">
                <table role="presentation" class="container" width="560" cellpadding="0" cellspacing="0" border="0" style="width:560px; max-width:560px;">
                    {{-- Logo --}}
                    <tr>
                        <td style="padding:0 4px 18px 4px;">
                            <a href="{{ $brand['url'] }}" style="text-decoration:none;">
                                @if ($brand['logo'])
                                    <img src="{{ $brand['logo'] }}" alt="{{ $brand['name'] }}" height="36" style="display:block; height:36px; width:auto; border:0;">
                                @else
                                    <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
                                        <td style="vertical-align:middle;"><img src="{{ $brand['icon'] }}" alt="" width="34" height="34" style="display:block; width:34px; height:34px; border:0; border-radius:8px;"></td>
                                        <td style="vertical-align:middle; padding-left:10px; font-family:Segoe UI, Roboto, Helvetica, Arial, sans-serif; font-size:19px; font-weight:700; color:#0f172a; letter-spacing:-0.2px;">{{ $brand['name'] }}</td>
                                    </tr></table>
                                @endif
                            </a>
                        </td>
                    </tr>

                    {{-- Card --}}
                    <tr>
                        <td style="background:#ffffff; border:1px solid #e3e8ef; border-radius:12px; border-top:4px solid {{ $c }};">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td class="px" style="padding:32px 36px; font-family:Segoe UI, Roboto, Helvetica, Arial, sans-serif; font-size:15px; line-height:1.6; color:#334155;">
                                        @if ($heading)
                                            <h1 style="margin:0 0 16px 0; font-size:21px; line-height:1.3; font-weight:700; color:#0f172a;">{{ $heading }}</h1>
                                        @endif
                                        @if ($greeting)
                                            <p style="margin:0 0 14px 0;">{{ $greeting }}</p>
                                        @endif
                                        @foreach ($lines as $line)
                                            <p style="margin:0 0 14px 0;">{!! $line !!}</p>
                                        @endforeach

                                        @if ($facts)
                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0 18px 0; background:#f6f8fa; border-radius:8px;">
                                                @foreach ($facts as $label => $value)
                                                    <tr>
                                                        <td style="padding:9px 14px; font-size:13px; color:#5b6b80; width:38%; vertical-align:top; {{ $loop->first ? '' : 'border-top:1px solid #e3e8ef;' }}">{{ $label }}</td>
                                                        <td style="padding:9px 14px; font-size:14px; color:#0f172a; font-weight:600; vertical-align:top; word-break:break-word; {{ $loop->first ? '' : 'border-top:1px solid #e3e8ef;' }}">{{ $value }}</td>
                                                    </tr>
                                                @endforeach
                                            </table>
                                        @endif

                                        @if ($button)
                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="btn" style="margin:8px 0 22px 0;">
                                                <tr>
                                                    <td align="center" bgcolor="{{ $c }}" style="border-radius:8px; background:{{ $c }};">
                                                        <a href="{{ $button[1] }}" target="_blank" style="display:inline-block; padding:13px 26px; font-family:Segoe UI, Roboto, Helvetica, Arial, sans-serif; font-size:15px; font-weight:600; color:{{ $brand['on_primary'] }}; text-decoration:none; border-radius:8px;">{{ $button[0] }}</a>
                                                    </td>
                                                </tr>
                                            </table>
                                        @endif

                                        @foreach ($after as $line)
                                            <p style="margin:0 0 14px 0;">{!! $line !!}</p>
                                        @endforeach

                                        @if ($note)
                                            <p style="margin:18px 0 0 0; font-size:13px; color:#64748b;">{{ $note }}</p>
                                        @endif

                                        @if ($button)
                                            <p style="margin:22px 0 0 0; padding-top:16px; border-top:1px solid #eef2f6; font-size:12px; line-height:1.5; color:#94a3b8;">
                                                Button not working? Copy this link into your browser:<br>
                                                <a href="{{ $button[1] }}" style="color:#64748b; word-break:break-all;">{{ $button[1] }}</a>
                                            </p>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td class="px" style="padding:20px 12px 0 12px; font-family:Segoe UI, Roboto, Helvetica, Arial, sans-serif; font-size:12px; line-height:1.6; color:#94a3b8; text-align:center;">
                            @if ($audience === 'team')
                                Sent to the super admins of {{ $brand['name'] }}.
                            @else
                                You are receiving this email because of your account with {{ $brand['name'] }}.
                                @if ($brand['support'])
                                    <br>Questions? Reply to this email or write to <a href="mailto:{{ $brand['support'] }}" style="color:#64748b;">{{ $brand['support'] }}</a>{{ $brand['phone'] ? ' · '.$brand['phone'] : '' }}
                                @endif
                            @endif
                            <br><a href="{{ $brand['url'] }}" style="color:#64748b; text-decoration:none;">{{ $brand['host'] }}</a>{{ $brand['address'] ? ' · '.$brand['address'] : '' }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
