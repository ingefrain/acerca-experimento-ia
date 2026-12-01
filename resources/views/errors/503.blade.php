<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light">
    <title>Estamos realizando mejoras · ACERCA</title>
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;min-height:100svh;display:grid;place-items:center;padding:24px;background:#f6f4fc;color:#242033;font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;line-height:1.6}
        main{width:100%;max-width:600px;text-align:center;padding:48px 32px;background:#fff;border:1px solid #e8e2f4;border-radius:28px;box-shadow:0 16px 60px #34215c08}
        .brand{display:block;width:240px;max-width:100%;height:auto;margin:0 auto 40px}
        .symbol{display:grid;place-items:center;width:64px;height:64px;margin:0 auto 24px;border-radius:20px;color:#6d28d9;background:#f0e9ff}
        .symbol svg{width:30px;height:30px}
        h1{font-size:clamp(1.6rem,5vw,2rem);line-height:1.25;letter-spacing:-.025em;margin:0 0 18px;font-weight:750}
        .message{font-size:1.0625rem;margin:0 auto 16px;max-width:410px;color:#4c435e}
        .thanks{font-size:.9375rem;color:#625970;margin:0}
        .accent{height:4px;width:48px;background:#7c3aed;border-radius:4px;margin:32px auto 0}
        @media(max-width:390px){body{padding:16px}main{padding:32px 20px;border-radius:22px}.brand{width:216px;margin-bottom:30px}.message{font-size:1rem}}
    </style>
</head>
<body>
<main aria-labelledby="maintenance-title">
    <img class="brand" src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('assets/brand/logo-acerca.png'))) }}" alt="ACERCA · Acerca tu negocio a tus clientes" width="680" height="220">
    <div class="symbol" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m14 6 4 4M4 20l4-1L20 7a2.8 2.8 0 0 0-4-4L4 15l-1 5Z"/><path d="M4 4h4M6 2v4M18 17h4M20 15v4"/></svg></div>
    <h1 id="maintenance-title">Estamos realizando mejoras</h1>
    <p class="message">Hacemos una pausa momentánea para mejorar tu experiencia</p>
    <p class="thanks">Regresa en unos minutos. ¡Gracias por tu paciencia!</p>
    <div class="accent" aria-hidden="true"></div>
</main>
</body>
</html>
