<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Etiquetas QR de equipos</title>
<style>
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#E5E7EB;color:#111827}
.barra{padding:16px;display:flex;gap:12px;align-items:center;flex-wrap:wrap}
.barra button,.barra a{font:inherit;font-size:16px;padding:10px 16px;border-radius:10px;border:1px solid #9CA3AF;background:#fff;color:#111827;text-decoration:none;cursor:pointer}
.barra button{background:#1D4ED8;color:#fff;border-color:#1D4ED8}
.hoja{display:grid;grid-template-columns:repeat(auto-fill,minmax(8cm,1fr));gap:12px;padding:0 16px 16px}
.etiqueta{background:#fff;border:3px solid #111827;border-radius:14px;padding:14px;display:flex;flex-direction:column;align-items:center;gap:6px;text-align:center;break-inside:avoid;page-break-inside:avoid}
.marca{font-size:11px;font-weight:700;letter-spacing:.08em;color:#374151}
.nombre{font-size:22px;font-weight:800}
.numero{font-size:14px;color:#374151}
.qr svg{width:5cm;height:5cm;display:block}
.indicacion{font-size:15px;font-weight:700;line-height:1.3}
.pie{font-size:10px;color:#4B5563}
@media print{body{background:#fff}.barra{display:none}.hoja{padding:0;grid-template-columns:repeat(2,1fr)}}
</style>
</head>
<body>
<div class="barra">
<button type="button" onclick="window.print()">Imprimir</button>
<a href="{{ url()->previous() }}">Volver</a>
<span>{{ $maquinas->count() }} {{ $maquinas->count() === 1 ? 'etiqueta' : 'etiquetas' }}. Pegalas donde el operador las vea antes de usar el equipo.</span>
</div>
<div class="hoja">
@forelse($maquinas as $m)
<div class="etiqueta">
<div class="marca">COMOFRA · MANTENIMIENTO</div>
<div class="nombre">{{ $m->nombre }}</div>
<div class="numero">{{ $m->numero }}</div>
<div class="qr" role="img" aria-label="Código QR del control de {{ $m->nombre }}">{!! $m->svg !!}</div>
<div class="indicacion">Escaneá con la cámara para hacer el control</div>
<div class="pie">Si no abre: {{ parse_url(config('app.url'), PHP_URL_HOST) ?: request()->getHost() }} › Control de equipos</div>
</div>
@empty
<p style="padding:16px">No hay equipos con QR. Generalo desde la ficha de cada máquina.</p>
@endforelse
</div>
</body>
</html>
