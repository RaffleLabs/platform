<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title')</title>
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:grid;place-items:center;background:#09090b;color:#ededef;font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;-webkit-font-smoothing:antialiased;overflow:hidden}
        .glow{position:fixed;inset:auto;width:520px;height:520px;border-radius:50%;background:radial-gradient(circle,rgba(180,240,60,.14),transparent 65%);filter:blur(20px);animation:float 8s ease-in-out infinite}
        main{position:relative;text-align:center;padding:24px;animation:rise .6s cubic-bezier(.2,.7,.2,1) both}
        .code{font-size:96px;line-height:1;font-weight:800;letter-spacing:-.04em;background:linear-gradient(180deg,#fff,#5b5f68);-webkit-background-clip:text;background-clip:text;color:transparent}
        p{margin:14px 0 26px;color:#8b8f98;font-size:15px}
        a{display:inline-flex;align-items:center;height:38px;padding:0 16px;border-radius:10px;background:#b4f03c;color:#0a0a0a;font-weight:600;font-size:14px;text-decoration:none;transition:transform .15s ease,background-color .15s ease,box-shadow .2s ease}
        a:hover{background:#c6f86a;transform:translateY(-1px);box-shadow:0 8px 24px -8px rgba(180,240,60,.5)}
        @keyframes rise{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}
        @keyframes float{50%{transform:translateY(-20px) scale(1.05)}}
        @media (prefers-reduced-motion:reduce){main,.glow{animation:none}}
    </style>
</head>
<body>
    <div class="glow" aria-hidden="true"></div>
    <main>
        <div class="code">@yield('code')</div>
        <p>@yield('message')</p>
        <a href="/">Back to the start</a>
    </main>
</body>
</html>
