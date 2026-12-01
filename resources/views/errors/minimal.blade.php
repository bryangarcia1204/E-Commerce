<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>@yield('title') — MODA</title>
    <style>
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;
             font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#fafafa;color:#111}
        main{text-align:center;padding:2rem;max-width:32rem}
        .code{font-size:4.5rem;font-weight:700;letter-spacing:-.04em;margin:0}
        h1{font-size:1.25rem;margin:.5rem 0}
        p{color:#555;line-height:1.5}
        a{display:inline-block;margin-top:1.25rem;padding:.7rem 1.4rem;background:#111;color:#fff;
          text-decoration:none;border-radius:.4rem;font-size:.9rem}
    </style>
</head>
<body>
<main>
    <p class="code">@yield('code')</p>
    <h1>@yield('title')</h1>
    <p>@yield('message')</p>
    <a href="{{ url('/') }}">Volver al inicio</a>
</main>
</body>
</html>
