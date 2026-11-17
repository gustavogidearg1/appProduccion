<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Hallazgo {{ $h->tipo }}-{{ $h->numero }} - Comofra SRL</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#eef1f4;color:#202c36;font:14px Arial,sans-serif;line-height:1.5}.acciones{max-width:900px;margin:20px auto;display:flex;gap:12px;align-items:center;flex-wrap:wrap}button{background:#244e69;color:white;border:0;border-radius:6px;padding:12px 18px;cursor:pointer;font:inherit}.informe{max-width:900px;margin:20px auto;padding:36px;background:white}header{display:flex;align-items:center;gap:20px;border-bottom:3px solid #e6a015;padding-bottom:18px}header img{width:80px;height:65px;object-fit:contain}h1{font-size:23px;margin:0}h2{font-size:17px;color:#244e69;margin:22px 0 10px}h3{font-size:17px;margin:12px 0}.subtitulo,small{color:#586571}.datos{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:20px 0}.datos div{border-bottom:1px solid #dde3e8;padding-bottom:8px}dt{font-size:12px;color:#586571}dd{margin:0;font-weight:bold}.texto{white-space:pre-wrap;overflow-wrap:anywhere}.movimiento{border-top:1px solid #dde3e8;padding:14px 0}.foto{margin:12px 0;break-inside:avoid}.foto img{display:block;max-width:100%;width:auto;height:auto;max-height:180px;object-fit:contain}.foto figcaption{font-size:11px;color:#586571}footer{border-top:1px solid #dde3e8;margin-top:24px;padding-top:10px;font-size:11px;color:#586571}
@page{size:A4;margin:15mm}@media print{body{background:white;font-size:11px}.acciones{display:none!important}.informe{max-width:none;margin:0;padding:0}h2,h3{break-after:avoid}.datos,header{break-inside:avoid}.foto img{max-height:45mm}a{color:inherit;text-decoration:none}}@media(max-width:600px){.informe{padding:20px}.acciones{padding:0 16px}.datos{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="acciones"><button type="button" onclick="window.print()">Imprimir / Guardar como PDF</button><span>En la ventana de impresion, elegi tu impresora o Guardar como PDF. Desactiva los encabezados y pies del navegador para ocultar la direccion web.</span></div>
<main class="informe">
<header><img src="{{ asset('logos/ImgLogoCircular-SF-r.png') }}" alt="Logo Comofra"><div><strong>COMOFRA SRL</strong><h1>Informe de hallazgo de calidad</h1><div class="subtitulo">{{ $h->tipo }}-{{ $h->numero }} · {{ \App\Models\HallazgoCalidad::TIPOS[$h->tipo] }}</div></div></header>
<h2>{{ $h->titulo }}</h2>
<dl class="datos">
<div><dt>Estado al emitir</dt><dd>{{ \App\Models\HallazgoCalidad::ESTADOS[$h->estado] }}</dd></div>
<div><dt>Fecha de registro</dt><dd>{{ $h->created_at->format('d/m/Y H:i') }}</dd></div>
<div><dt>Registrado por</dt><dd>{{ $h->autor?->name ?: 'Sin registrar' }}</dd></div>
<div><dt>Responsable</dt><dd>{{ $h->responsable?->name ?: 'Sin asignar' }}</dd></div>
<div><dt>Origen</dt><dd>{{ $h->origen }}</dd></div>
<div><dt>Referencia</dt><dd>{{ $h->plan ? 'Plan #'.$h->plan->numero : 'General de planta' }}{{ $h->unidad ? ' / Chasis '.$h->unidad->chasis : '' }}</dd></div>
</dl>
<h2>Descripcion del hallazgo</h2><div class="texto">{{ $h->descripcion }}</div>
@if($h->causa || $h->contencion || $h->accion)
<h2>Analisis y acciones</h2>
@if($h->causa)<h3>Causa</h3><div class="texto">{{ $h->causa }}</div>@endif
@if($h->contencion)<h3>Contencion inmediata</h3><div class="texto">{{ $h->contencion }}</div>@endif
@if($h->accion)<h3>Accion propuesta</h3><div class="texto">{{ $h->accion }}</div>@endif
<p><strong>Fecha de compromiso:</strong> {{ $h->fecha_compromiso?->format('d/m/Y') ?: 'Sin definir' }}</p>
@endif
@if($h->criterio_eficacia || $h->resultado_eficacia)
<h2>Verificacion de eficacia</h2>
<div class="texto">{{ $h->criterio_eficacia }}</div>
<p><strong>Fecha prevista:</strong> {{ $h->fecha_verificacion_prevista?->format('d/m/Y') ?: 'Sin definir' }}</p>
@if($h->resultado_eficacia)<div class="texto">{{ $h->resultado_eficacia }}</div><p>Verificado por {{ $h->verificador?->name ?: 'Sin registrar' }} · {{ $h->verificado_en?->format('d/m/Y H:i') }}</p>@endif
@endif
<h2>Historial y evidencia fotografica</h2>
@foreach($h->historial as $m)
<section class="movimiento"><strong>{{ $m->created_at->format('d/m/Y H:i') }} · {{ $m->usuario?->name ?: 'Sin registrar' }} · {{ \App\Models\HallazgoCalidad::ESTADOS[$m->estado_nuevo] ?? $m->estado_nuevo }}</strong>
@if($m->accion !== 'registro')<div class="texto">{{ $m->detalle }}</div>@endif
@if($m->foto)
@if(\Illuminate\Support\Facades\Storage::disk('local')->exists($m->foto))
<figure class="foto"><img src="{{ route('hallazgos.foto', [$h, $m]) }}" alt="Evidencia adjunta al hallazgo {{ $h->tipo }}-{{ $h->numero }}"><figcaption>Foto adjunta al registro del {{ $m->created_at->format('d/m/Y H:i') }}</figcaption></figure>
@else<p>La foto adjunta no esta disponible.</p>@endif
@endif
</section>
@endforeach
<footer>Comofra SRL · Calidad · {{ $h->tipo }}-{{ $h->numero }} · Emitido el {{ now()->format('d/m/Y H:i') }}. El informe refleja el estado registrado al momento de su emision.</footer>
</main>
</body>
</html>
