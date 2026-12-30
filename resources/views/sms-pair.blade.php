<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Connect the school's SMS phone · TaleemERP</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f6f8f7; color: #10231c; }
        main { max-width: 440px; margin: 0 auto; padding: 32px 20px; }
        .card { background: #fff; border: 1px solid #e3e8e6; border-radius: 16px; padding: 24px; }
        h1 { font-size: 22px; margin: 0 0 8px; }
        p, li { line-height: 1.55; font-size: 15px; color: #3b4d46; }
        ol { padding-left: 20px; }
        .code { font: 700 30px/1.2 ui-monospace, monospace; letter-spacing: .12em; text-align: center; margin: 16px 0; color: #0b7a5c; }
        .btn { display: block; text-align: center; background: #0b7a5c; color: #fff; text-decoration: none; padding: 14px; border-radius: 999px; font-weight: 600; margin-top: 16px; }
        small { color: #6b7c75; }
    </style>
</head>
<body>
<main>
    <div class="card">
        <h1>Connect this phone to send SMS</h1>
        <p>This QR code connects the school's own phone, so it can send the school's SMS from its SIM.</p>
        <ol>
            <li>Install and open the <b>TaleemERP SMS</b> app.</li>
            <li>Tap <b>Scan QR code</b> and scan the code on the website again — or type this code:</li>
        </ol>
        @if ($code)
            <div class="code">{{ substr($code, 0, 4) }} {{ substr($code, 4) }}</div>
        @endif
        @if ($appUrl)
            <a class="btn" href="{{ $appUrl }}">Download TaleemERP SMS</a>
        @endif
        <p><small>The code works once, for 10 minutes. If it has expired, press “Connect a phone” on the website for a new one.</small></p>
    </div>
</main>
</body>
</html>
