<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#1D4ED8">
<title>@yield('title', 'Control de equipos')</title>
{{-- Pantallas del operador en el celular: sin menú ni dependencias externas, para que carguen rápido con poca señal. --}}
<style>
*{box-sizing:border-box}
html,body{margin:0;height:100%}
body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#F3F4F6;color:#111827;font-size:16px;-webkit-tap-highlight-color:transparent}
.m-app{max-width:520px;margin:0 auto;min-height:100%;min-height:100dvh;display:flex;flex-direction:column}
.m-cab{padding:16px 20px 8px}
.m-cab small{color:#4B5563;font-size:14px}
.m-cab h1{margin:4px 0 0;font-size:26px;font-weight:800;letter-spacing:-.01em}
.m-cuerpo{flex:1;padding:8px 16px 16px;display:flex;flex-direction:column;gap:12px}
.m-pie{position:sticky;bottom:0;padding:12px 16px calc(16px + env(safe-area-inset-bottom));background:#F3F4F6;border-top:1px solid #E5E7EB;display:flex;flex-direction:column;gap:8px}
.m-tarjeta{background:#fff;border:1px solid #E5E7EB;border-radius:16px;padding:16px;display:flex;flex-direction:column;gap:12px}
.m-fila{display:flex;justify-content:space-between;align-items:flex-start;gap:8px}
.m-nombre{font-size:18px;font-weight:700}
.m-sub{font-size:13px;color:#4B5563}
.m-chip{flex-shrink:0;padding:4px 10px;border-radius:999px;font-size:13px;font-weight:700;white-space:nowrap}
.c-pend{background:#DBEAFE;color:#1E3A8A}.c-medias{background:#FEF3C7;color:#92400E}.c-hecho{background:#DCFCE7;color:#166534}.c-no{background:#FEE2E2;color:#991B1B}
.m-btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;min-height:56px;border:0;border-radius:14px;background:#1D4ED8;color:#fff;font:inherit;font-size:18px;font-weight:700;text-decoration:none;cursor:pointer;padding:8px 16px;text-align:center}
.m-btn:disabled{background:#E5E7EB;color:#4B5563;cursor:not-allowed}
.m-btn-sec{background:#fff;color:#374151;border:1px solid #D1D5DB;min-height:44px;font-size:15px;font-weight:600;border-radius:12px}
.m-btn-aviso{background:#fff;color:#9A3412;border:2px solid #C2410C}
.m-btn-oscuro{background:#111827}
.m-link{color:#1D4ED8;font-weight:600;text-align:center;padding:10px;display:block}
.m-alerta{border-radius:12px;padding:12px 14px;font-size:15px;line-height:1.4}
.a-ok{background:#DCFCE7;color:#14532D}.a-warn{background:#FEF3C7;color:#78350F}.a-err{background:#FEE2E2;color:#7F1D1D}
.m-campo{display:flex;flex-direction:column;gap:6px;font-size:15px;font-weight:600}
.m-campo input,.m-campo textarea,.m-campo select{font:inherit;font-weight:400;font-size:17px;padding:12px 14px;border:1px solid #9CA3AF;border-radius:12px;background:#fff;width:100%}
.m-campo textarea{resize:vertical}
button:focus-visible,a:focus-visible,input:focus-visible,textarea:focus-visible,select:focus-visible{outline:3px solid #2563EB;outline-offset:2px}
[tabindex="-1"]:focus{outline:none}
.oculto{display:none!important}
</style>
@stack('estilos')
</head>
<body>
<div class="m-app">
@yield('content')
</div>
@stack('scripts')
</body>
</html>
