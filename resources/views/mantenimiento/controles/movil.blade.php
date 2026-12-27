@extends('layouts.movil')
@section('title', $c->nombre.' · '.$m->nombre)
@php
  $items = collect($contenido['items'] ?? [])->map(fn ($i) => [
      'clave' => $i['clave'], 'texto' => $i['texto'], 'tipo' => $i['tipo'], 'obligatorio' => !empty($i['obligatorio']) || !empty($i['es_ley']),
      'unidad' => $i['unidad'] ?? '', 'min' => $i['min'] ?? null, 'max' => $i['max'] ?? null, 'fallas' => array_values($i['fallas'] ?? []),
      'que' => $i['ayuda_que'] ?? '', 'porque' => $i['ayuda_porque'] ?? '',
  ])->values();
  $servidor = $respuestas->map(fn ($r) => ['respuesta' => $r->respuesta, 'valor' => $r->valor, 'observacion' => $r->observacion, 'foto' => (bool) $r->foto_ruta])->all();
  $config = [
      'clave' => 'mantCtl:'.auth()->id().':'.$m->id.':'.$c->id,
      'id' => $x->id ?? null, 'version' => $x->version ?? null,
      'fecha' => $x->fecha ?? today()->toDateString(), 'hora' => isset($x->hora) && $x->hora ? substr($x->hora, 0, 5) : null,
      'horometro' => $x->horometro ?? null, 'items' => $items, 'servidor' => (object) $servidor,
      'crear' => route('mantenimiento.controles.crear', [$m->id, $c->id]),
      'actualizar' => route('mantenimiento.controles.actualizar', 987654321),
      'token' => route('mantenimiento.controles.token'), 'inicio' => route('mantenimiento.controles'),
      'login' => route('login'),
  ];
@endphp
@push('estilos')
<style>
.c-barra{display:flex;align-items:center;gap:4px;padding:8px 12px 0}
.c-x{width:44px;height:44px;border:0;background:transparent;border-radius:12px;display:flex;align-items:center;justify-content:center;color:#374151;text-decoration:none}
.c-equipo{flex:1;font-weight:700;font-size:16px;line-height:1.2}
.c-estado{font-size:12px;font-weight:600;padding-right:8px;text-align:right}
.c-prog{padding:4px 20px 0}
.c-prog-txt{font-size:14px;font-weight:700;color:#374151}
.c-prog-bar{height:8px;background:#E5E7EB;border-radius:999px;margin-top:6px;overflow:hidden}
.c-prog-bar div{height:100%;background:#1D4ED8;border-radius:999px;transition:width .2s}
.c-pant{flex:1;display:flex;flex-direction:column;min-height:0}
.c-medio{flex:1;padding:24px 20px 8px;display:flex;flex-direction:column;gap:14px}
.c-texto{margin:0;font-size:30px;line-height:1.15;font-weight:800;letter-spacing:-.01em;overflow-wrap:anywhere}
.c-ayuda{background:#EFF6FF;border-radius:14px;padding:14px;display:flex;flex-direction:column;gap:8px;font-size:15px;line-height:1.4;color:#1E3A8A}
.c-abajo{position:sticky;bottom:0;background:#F3F4F6;padding:12px 16px calc(16px + env(safe-area-inset-bottom));display:flex;flex-direction:column;gap:10px}
.c-grande{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.c-bien,.c-mal{height:128px;border:0;border-radius:20px;color:#fff;font:inherit;font-size:26px;font-weight:800;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;cursor:pointer}
.c-bien{background:#15803D}.c-mal{background:#B91C1C}
.c-bien:active,.c-mal:active{transform:scale(.97)}
.c-chicos{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
.c-chips{display:flex;flex-wrap:wrap;gap:8px}
.c-chip{min-height:48px;padding:10px 16px;border-radius:999px;font:inherit;font-size:16px;font-weight:600;border:2px solid #D1D5DB;background:#fff;color:#111827;cursor:pointer}
.c-chip[aria-pressed="true"]{border-color:#B91C1C;background:#B91C1C;color:#fff}
.c-foto{min-height:56px;border:2px dashed #9CA3AF;background:#fff;border-radius:14px;font:inherit;font-size:16px;font-weight:700;color:#374151;display:flex;align-items:center;justify-content:center;gap:10px;cursor:pointer;padding:8px}
.c-foto.lista{border-color:#15803D;color:#166534}
.c-foto img{width:44px;height:44px;object-fit:cover;border-radius:8px}
.c-check{border-radius:14px;border:2px solid #9CA3AF;background:#fff;display:flex;align-items:center;gap:12px;padding:12px 14px;text-align:left;font:inherit;font-size:15px;line-height:1.35;color:#111827;cursor:pointer;width:100%}
.c-caja{width:28px;height:28px;flex-shrink:0;border-radius:8px;border:2px solid #9CA3AF;background:#fff;display:flex;align-items:center;justify-content:center;color:transparent}
.c-check[aria-pressed="true"] .c-caja{border-color:#1D4ED8;background:#1D4ED8;color:#fff}
.c-check[aria-pressed="true"]{border-color:#1D4ED8}
.c-frenar{border-color:#B91C1C;color:#991B1B}
.c-frenar .c-caja{border-color:#B91C1C}
.c-frenar[aria-pressed="true"]{background:#B91C1C;color:#fff;border-color:#B91C1C}
.c-frenar[aria-pressed="true"] .c-caja{background:#fff;border-color:#fff;color:#B91C1C}
.c-res{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
.c-res div{border-radius:14px;padding:10px;text-align:center;font-size:13px;font-weight:600}
.c-res strong{display:block;font-size:26px;font-weight:800}
.c-malo{background:#fff;border:1px solid #FCA5A5;border-radius:14px;padding:12px 14px;text-align:left;display:flex;flex-direction:column;gap:2px;font:inherit;font-size:14px;color:#374151;cursor:pointer;width:100%}
.c-malo strong{font-size:16px;color:#991B1B}
.c-banda{font-size:13px;font-weight:600;padding:8px 16px;display:flex;align-items:center;gap:8px}
</style>
@endpush
@section('content')
<div id="banda-senal" class="c-banda oculto" style="background:#FEF3C7;color:#78350F" role="status">
<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M2 2l20 20M8.5 16.5a5 5 0 0 1 7 0M5 13a10 10 0 0 1 5-2.8M19 13a10 10 0 0 0-2.2-1.6M12 20h.01"/></svg>
<span>Sin señal. Lo marcado queda guardado en este celular.</span>
</div>
<div id="banda-sesion" class="c-banda oculto" style="background:#FEE2E2;color:#7F1D1D" role="alert">
<span>Se cerró tu sesión. Lo marcado sigue guardado en el celular. <a href="{{ route('login') }}" style="color:inherit;font-weight:800">Entrar de nuevo</a></span>
</div>

<div class="c-barra">
<a class="c-x" href="{{ route('mantenimiento.controles') }}" aria-label="Salir a mis controles">
<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></a>
<div class="c-equipo">{{ $m->nombre }}<div class="m-sub" style="font-weight:500">{{ $m->numero }} · {{ $c->nombre }}</div></div>
<span class="c-estado" id="estado-guardado" aria-live="polite"></span>
</div>

@if(!$aviso[0])
<div class="m-cuerpo" style="padding-top:24px">
<div class="m-alerta a-err" role="alert"><strong>No podés hacer este control.</strong>@foreach($aviso[1] as $msg)<br>{{ $msg }}@endforeach</div>
<a class="m-btn" href="{{ route('mantenimiento.controles') }}">Volver a mis controles</a>
</div>
@elseif($items->isEmpty())
<div class="m-cuerpo" style="padding-top:24px"><div class="m-alerta a-warn">Este control no tiene puntos cargados. Avisá a Mantenimiento.</div><a class="m-btn" href="{{ route('mantenimiento.controles') }}">Volver</a></div>
@else
<div class="c-prog" id="progreso"><div class="c-prog-txt" id="prog-txt"></div><div class="c-prog-bar"><div id="prog-bar" style="width:0"></div></div></div>
@if(!empty($aviso[1]))<div class="m-alerta a-warn" style="margin:12px 16px 0" id="aviso-habilitacion">@foreach($aviso[1] as $msg){{ $msg }}@if(!$loop->last)<br>@endif @endforeach</div>@endif

{{-- Un ítem por pantalla --}}
<section class="c-pant" id="p-item" aria-labelledby="item-texto">
<div class="c-medio">
<h1 class="c-texto" id="item-texto" tabindex="-1"></h1>
<div class="m-sub" id="item-prev" style="font-size:14px"></div>
<div class="c-ayuda oculto" id="item-ayuda"></div>
<div id="item-valor" class="oculto">
<label class="m-campo"><span id="valor-label">Valor</span><input id="valor-input" autocomplete="off"></label>
<div class="m-sub" id="valor-rango"></div>
</div>
</div>
<div class="c-abajo">
<div class="c-grande" id="botones-ok">
<button type="button" class="c-bien" id="b-bien"><svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>Bien</button>
<button type="button" class="c-mal" id="b-mal"><svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>Mal</button>
</div>
<button type="button" class="m-btn oculto" id="b-valor" style="min-height:64px;font-size:20px">Seguir</button>
<div class="c-chicos">
<button type="button" class="m-btn m-btn-sec" id="b-atras">Atrás</button>
<button type="button" class="m-btn m-btn-sec" id="b-ayuda" aria-pressed="false" aria-controls="item-ayuda">Ayuda</button>
<button type="button" class="m-btn m-btn-sec" id="b-na">No aplica</button>
</div>
</div>
</section>

{{-- Si es Mal --}}
<section class="c-pant oculto" id="p-mal" aria-labelledby="mal-texto">
<div class="c-medio" style="padding-top:16px">
<div><span class="m-chip c-no" id="mal-etiqueta">MAL</span><h1 class="c-texto" id="mal-texto" style="font-size:24px;margin-top:6px" tabindex="-1"></h1></div>
<div id="mal-fallas-bloque"><div style="font-size:16px;font-weight:700;margin-bottom:8px">¿Qué le pasa? <span style="font-weight:500;color:#4B5563">Tocá una o más</span></div>
<div class="c-chips" id="mal-fallas" role="group" aria-label="Fallas frecuentes"></div></div>
<label class="m-campo oculto" id="mal-otro-campo"><span id="mal-otro-label">Contalo con tus palabras</span><textarea id="mal-otro" rows="2" maxlength="500"></textarea></label>
<input type="file" id="mal-foto-input" accept="image/*" capture="environment" class="oculto">
<button type="button" class="c-foto" id="mal-foto"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg><span id="mal-foto-txt">Sacar foto</span></button>
<button type="button" class="c-check c-frenar" id="mal-frenar" aria-pressed="false">
<span class="c-caja"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
<span><strong style="font-size:17px;display:block">No usar el equipo</strong><span style="font-size:13px">Queda frenado hasta que Mantenimiento lo revise</span></span>
</button>
</div>
<div class="c-abajo">
<button type="button" class="m-btn m-btn-oscuro" id="mal-seguir" style="min-height:64px;font-size:20px" disabled>Elegí qué le pasa</button>
<button type="button" class="m-btn m-btn-sec" id="mal-atras">Atrás</button>
</div>
</section>

{{-- Final y firma --}}
<section class="c-pant oculto" id="p-final" aria-labelledby="final-titulo">
<div class="c-medio" style="padding-top:16px">
<h1 style="margin:0;font-size:24px;font-weight:800" id="final-titulo" tabindex="-1">Revisión terminada</h1>
<div class="c-res"><div style="background:#DCFCE7;color:#14532D"><strong id="n-ok">0</strong>Bien</div><div style="background:#FEE2E2;color:#7F1D1D"><strong id="n-mal">0</strong>Mal</div><div style="background:#E5E7EB;color:#1F2937"><strong id="n-na">0</strong>No aplica</div></div>
<div id="final-faltan" class="oculto"></div>
<div id="final-malos" style="display:flex;flex-direction:column;gap:8px"></div>
<div id="final-frenado" class="m-alerta oculto" style="background:#B91C1C;color:#fff;font-weight:700">El equipo queda frenado: no se usa.</div>
<label class="m-campo">Horómetro <span style="font-weight:500;color:#4B5563;font-size:13px">Opcional.{{ $m->horometro !== null ? ' Último: '.number_format($m->horometro, 1, ',', '.').' h' : '' }}</span>
<input id="horometro" inputmode="decimal" placeholder="Ej: 1520" autocomplete="off"></label>
<button type="button" class="c-check" id="declaro" aria-pressed="false">
<span class="c-caja"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
<span>Declaro que hice este control yo y que lo marcado es lo que vi.</span>
</button>
<div class="m-sub">Se firma como <strong>{{ auth()->user()->name }}</strong>. Fecha, hora y usuario se ponen solos.</div>
<div id="final-errores" class="m-alerta a-err oculto" role="alert"></div>
</div>
<div class="c-abajo">
<button type="button" class="m-btn" id="b-firmar" style="min-height:64px;font-size:20px" disabled>Marcá la declaración para firmar</button>
<button type="button" class="m-btn m-btn-sec" id="final-atras">Volver al último punto</button>
</div>
</section>
@endif
@endsection

@if($aviso[0] && $items->isNotEmpty())
@push('scripts')
<script>
(function () {
  'use strict';
  const CFG = @json($config);
  const ITEMS = CFG.items, N = ITEMS.length;
  const $ = id => document.getElementById(id);
  const ahora = () => { const d = new Date(); return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0'); };
  const SEP = ' · ';

  // ---------- Fotos guardadas en el celular hasta que se suben ----------
  const fotos = {
    db: null,
    abrir() { return this.db || (this.db = new Promise((ok, ko) => { const r = indexedDB.open('mantenimiento-controles', 1); r.onupgradeneeded = () => r.result.createObjectStore('fotos'); r.onsuccess = () => ok(r.result); r.onerror = () => ko(r.error); })); },
    async op(modo, fn) { const db = await this.abrir(); return new Promise((ok, ko) => { const t = db.transaction('fotos', modo); const req = fn(t.objectStore('fotos')); t.oncomplete = () => ok(req ? req.result : undefined); t.onerror = () => ko(t.error); }); },
    poner(k, v) { return this.op('readwrite', s => s.put(v, k)); },
    traer(k) { return this.op('readonly', s => s.get(k)); },
    borrar(k) { return this.op('readwrite', s => s.delete(k)); },
  };
  const claveFoto = k => CFG.clave + ':' + k;
  async function achicar(archivo) {
    try {
      const bmp = await createImageBitmap(archivo);
      const k = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
      const cv = document.createElement('canvas'); cv.width = Math.round(bmp.width * k); cv.height = Math.round(bmp.height * k);
      cv.getContext('2d').drawImage(bmp, 0, 0, cv.width, cv.height);
      return await new Promise(r => cv.toBlob(b => r(b || archivo), 'image/jpeg', 0.82));
    } catch (e) { return archivo; }
  }

  // ---------- Estado: el servidor y lo guardado en el celular ----------
  function desdeServidor() {
    const resp = {};
    ITEMS.forEach(it => {
      const s = CFG.servidor[it.clave]; if (!s) return;
      const r = { respuesta: s.respuesta, valor: s.valor || '', fallas: [], otro: '', foto: s.foto ? 'servidor' : null };
      if (s.observacion) {
        const resto = [];
        s.observacion.split(SEP).forEach(p => (it.fallas.includes(p) ? r.fallas : resto).push(p));
        r.otro = resto.join(SEP); if (r.otro) r.fallas.push('Otro');
      }
      if (r.respuesta || r.valor) resp[it.clave] = r;
    });
    const primero = ITEMS.findIndex(it => !resp[it.clave]);
    return { id: CFG.id, version: CFG.version, fecha: CFG.fecha, hora: CFG.hora || ahora(), horometro: CFG.horometro || '', resp, frenar: false, declaro: false, idx: primero < 0 ? N : primero, sucio: false };
  }
  let E = desdeServidor();
  try {
    const local = JSON.parse(localStorage.getItem(CFG.clave) || 'null');
    // Lo del celular manda si tiene cambios sin subir y corresponde a este mismo control.
    if (local && local.sucio && (!CFG.id || !local.id || local.id === CFG.id)) { E = Object.assign(E, local, { id: CFG.id || local.id, version: local.id ? local.version : CFG.version }); }
  } catch (e) { /* almacenamiento no disponible */ }
  let cambios = 0, pantalla = 'item', volverFinal = false, ayuda = false, borradorMal = null;
  const guardarLocal = () => { try { localStorage.setItem(CFG.clave, JSON.stringify(E)); } catch (e) {} };
  function marcarCambio() { E.sucio = true; cambios++; guardarLocal(); programarSync(); pintarEstado(); }

  // ---------- Sincronización con el servidor ----------
  let enviando = false, timer = null, sesionCerrada = false, reintento = null;
  const token = () => document.querySelector('meta[name="csrf-token"]').content;
  async function renovarToken() {
    const r = await fetch(CFG.token, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (r.status === 401) throw Object.assign(new Error('sesion'), { sesion: true });
    const j = await r.json(); document.querySelector('meta[name="csrf-token"]').content = j.token;
  }
  function programarSync(ms) { clearTimeout(timer); timer = setTimeout(sincronizar, ms ?? 800); }
  function datos(accion) {
    const f = new FormData();
    f.append('accion', accion); f.append('fecha', E.fecha); if (E.hora) f.append('hora', E.hora);
    if (String(E.horometro).trim() !== '') f.append('horometro', String(E.horometro).replace(',', '.'));
    if (E.id && E.version != null) f.append('version', E.version);
    ITEMS.forEach(it => {
      const r = E.resp[it.clave]; if (!r) return;
      if (r.respuesta && !(it.tipo === 'medicion' && r.valor)) f.append(`respuestas[${it.clave}][respuesta]`, r.respuesta);
      if (r.valor) f.append(`respuestas[${it.clave}][valor]`, r.valor);
      const obs = observacion(r); if (obs) f.append(`respuestas[${it.clave}][observacion]`, obs);
    });
    return f;
  }
  async function enviar(accion, extra) {
    const f = datos(accion); if (extra) extra(f);
    const pendientes = [];
    for (const it of ITEMS) {
      const r = E.resp[it.clave];
      if (r && r.foto === 'pendiente') { const b = await fotos.traer(claveFoto(it.clave)).catch(() => null); if (b) { f.append(`fotos[${it.clave}]`, b, 'foto-' + it.clave + '.jpg'); pendientes.push(it.clave); } }
    }
    const url = E.id ? CFG.actualizar.replace('987654321', E.id) : CFG.crear;
    const r = await fetch(url, { method: 'POST', body: f, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token() } });
    let j = {}; try { j = await r.json(); } catch (e) {}
    return { r, j, pendientes };
  }
  async function sincronizar() {
    if (enviando || !E.sucio || sesionCerrada) return;
    if (!navigator.onLine) { pintarEstado(); return; }
    enviando = true; pintarEstado(); const marca = cambios; let exito = false;
    try {
      let { r, j, pendientes } = await enviar('borrador');
      if (r.status === 419) { await renovarToken(); ({ r, j, pendientes } = await enviar('borrador')); }
      if (r.status === 401) throw Object.assign(new Error('sesion'), { sesion: true });
      if (r.ok && j.existente) { E.id = j.id; E.version = j.version; guardarLocal(); exito = true; return; }
      if (r.ok) {
        E.id = j.id; E.version = j.version;
        for (const k of pendientes) { if (E.resp[k] && E.resp[k].foto === 'pendiente') { E.resp[k].foto = 'servidor'; fotos.borrar(claveFoto(k)).catch(() => {}); } }
        if (cambios === marca) E.sucio = false;
        guardarLocal(); exito = true;
      } else if (r.status === 422 && j.errors && j.errors.version) {
        problema('Este control se cambió desde otro celular o pestaña. Tocá «Volver a mis controles» y entrá de nuevo.');
      } else if (r.status === 422 && /completado/.test(j.message || '')) {
        limpiar(); location.href = CFG.inicio; return;
      } else if (r.status === 403 || r.status === 404 || r.status === 422) {
        problema(j.message || 'No se pudo guardar. Avisá a Mantenimiento.');
      } else { throw new Error('servidor'); }
    } catch (e) {
      if (e.sesion) { sesionCerrada = true; $('banda-sesion').classList.remove('oculto'); }
      else { clearTimeout(reintento); reintento = setTimeout(sincronizar, 20000); }
    } finally { enviando = false; pintarEstado(); if (exito && E.sucio) programarSync(300); }
  }
  function problema(msg) { const el = $('final-errores'); el.textContent = msg; el.classList.remove('oculto'); if (pantalla !== 'final') alert(msg); }
  async function limpiar() {
    try { localStorage.removeItem(CFG.clave); } catch (e) {}
    for (const it of ITEMS) fotos.borrar(claveFoto(it.clave)).catch(() => {});
  }
  window.addEventListener('online', () => { pintarEstado(); programarSync(200); });
  window.addEventListener('offline', pintarEstado);
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') guardarLocal(); else programarSync(300); });

  function pintarEstado() {
    const off = !navigator.onLine;
    $('banda-senal').classList.toggle('oculto', !off);
    const el = $('estado-guardado');
    if (off || sesionCerrada) { el.textContent = 'Guardado en el celular'; el.style.color = '#92400E'; }
    else if (enviando || E.sucio) { el.textContent = 'Guardando…'; el.style.color = '#4B5563'; }
    else { el.textContent = E.id ? 'Guardado' : ''; el.style.color = '#166534'; }
    if (pantalla === 'final') pintarFirma();
  }

  // ---------- Pantallas ----------
  const observacion = r => {
    if (!r) return '';
    const partes = (r.fallas || []).filter(f => f !== 'Otro');
    if (r.otro && r.otro.trim()) partes.push(r.otro.trim());
    return partes.join(SEP);
  };
  const fueraDeRango = (it, v) => { const n = parseFloat(String(v).replace(',', '.')); if (isNaN(n)) return false; return (it.min !== null && n < it.min) || (it.max !== null && n > it.max); };
  function mostrar(p) {
    pantalla = p;
    ['item', 'mal', 'final'].forEach(x => $('p-' + x).classList.toggle('oculto', x !== p));
    const pos = p === 'final' ? N : Math.min(E.idx + 1, N);
    $('prog-txt').textContent = p === 'final' ? 'Listo: ' + N + ' de ' + N : pos + ' de ' + N;
    $('prog-bar').style.width = Math.round((p === 'final' ? N : pos) / N * 100) + '%';
    window.scrollTo(0, 0);
    const foco = { item: 'item-texto', mal: 'mal-texto', final: 'final-titulo' }[p];
    $(foco).focus({ preventScroll: true });
  }
  function irItem(i) {
    E.idx = Math.max(0, Math.min(i, N)); ayuda = false;
    if (E.idx >= N) return irFinal();
    const it = ITEMS[E.idx], r = E.resp[it.clave];
    $('item-texto').textContent = it.texto;
    const nombres = { ok: 'Bien', no_ok: 'Mal', no_aplica: 'No aplica' };
    $('item-prev').textContent = r ? 'Marcaste: ' + (r.valor && it.tipo !== 'ok_nook' ? r.valor + (it.unidad ? ' ' + it.unidad : '') : (nombres[r.respuesta] || '')) : '';
    const tieneAyuda = !!(it.que || it.porque);
    $('b-ayuda').disabled = !tieneAyuda; $('b-ayuda').setAttribute('aria-pressed', 'false');
    $('item-ayuda').classList.add('oculto');
    $('item-ayuda').replaceChildren(...[['Qué mirar: ', it.que], ['Por qué: ', it.porque]].filter(x => x[1]).map(([t, v]) => { const d = document.createElement('div'); const b = document.createElement('b'); b.textContent = t; d.append(b, v); return d; }));
    const esOk = it.tipo === 'ok_nook';
    $('botones-ok').classList.toggle('oculto', !esOk);
    $('b-valor').classList.toggle('oculto', esOk);
    $('item-valor').classList.toggle('oculto', esOk);
    if (!esOk) {
      const inp = $('valor-input');
      inp.value = r && r.valor ? r.valor : '';
      inp.inputMode = it.tipo === 'medicion' ? 'decimal' : 'text';
      $('valor-label').textContent = it.tipo === 'medicion' ? 'Valor medido' + (it.unidad ? ' (' + it.unidad + ')' : '') : 'Escribí el dato';
      $('valor-rango').textContent = it.tipo === 'medicion' && (it.min !== null || it.max !== null) ? 'Tiene que estar entre ' + (it.min ?? '—') + ' y ' + (it.max ?? '—') + (it.unidad ? ' ' + it.unidad : '') + '.' : '';
      pintarValor();
    }
    mostrar('item');
  }
  function pintarValor() { const v = $('valor-input').value.trim(); $('b-valor').disabled = !v; $('b-valor').textContent = v ? 'Seguir' : 'Escribí el valor'; }
  function siguiente() { if (volverFinal) { volverFinal = false; return irFinal(); } irItem(E.idx + 1); }
  function responder(respuesta) {
    const it = ITEMS[E.idx];
    E.resp[it.clave] = Object.assign({}, E.resp[it.clave] || {}, { respuesta, valor: '', fallas: [], otro: '' });
    if (respuesta !== 'no_ok' && E.resp[it.clave].foto === 'pendiente') { fotos.borrar(claveFoto(it.clave)).catch(() => {}); E.resp[it.clave].foto = null; }
    marcarCambio(); siguiente();
  }
  $('b-bien').addEventListener('click', () => responder('ok'));
  $('b-na').addEventListener('click', () => responder('no_aplica'));
  $('b-mal').addEventListener('click', () => irMal(E.idx, null));
  $('b-atras').addEventListener('click', () => { if (volverFinal) { volverFinal = false; return irFinal(); } if (E.idx > 0) irItem(E.idx - 1); else location.href = CFG.inicio; });
  $('b-ayuda').addEventListener('click', () => { ayuda = !ayuda; $('item-ayuda').classList.toggle('oculto', !ayuda); $('b-ayuda').setAttribute('aria-pressed', String(ayuda)); });
  $('valor-input').addEventListener('input', pintarValor);
  $('valor-input').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); if (!$('b-valor').disabled) $('b-valor').click(); } });
  $('b-valor').addEventListener('click', () => {
    const it = ITEMS[E.idx], v = $('valor-input').value.trim(); if (!v) return;
    if (it.tipo === 'medicion' && isNaN(parseFloat(v.replace(',', '.')))) { alert('Escribí solo el número.'); return; }
    if (it.tipo === 'medicion' && fueraDeRango(it, v)) return irMal(E.idx, v);
    E.resp[it.clave] = Object.assign({}, E.resp[it.clave] || {}, { respuesta: 'ok', valor: v, fallas: [], otro: '' });
    marcarCambio(); siguiente();
  });

  // ---------- Mal ----------
  function irMal(i, valor) {
    E.idx = i; const it = ITEMS[i], r = E.resp[it.clave] || {};
    const previo = r.respuesta === 'no_ok' || (valor === null && r.valor && fueraDeRango(it, r.valor));
    borradorMal = { valor: valor ?? (r.valor || ''), fallas: previo ? (r.fallas || []).slice() : [], otro: previo ? (r.otro || '') : '', foto: r.foto || null };
    $('mal-texto').textContent = it.texto;
    $('mal-etiqueta').textContent = borradorMal.valor ? 'FUERA DE RANGO: ' + borradorMal.valor + (it.unidad ? ' ' + it.unidad : '') : 'MAL';
    const opciones = it.fallas.length ? it.fallas.concat(['Otro']) : [];
    $('mal-fallas-bloque').classList.toggle('oculto', !opciones.length);
    $('mal-fallas').replaceChildren(...opciones.map(f => { const b = document.createElement('button'); b.type = 'button'; b.className = 'c-chip'; b.textContent = f; b.dataset.falla = f; return b; }));
    $('mal-otro').value = borradorMal.otro;
    $('mal-otro-label').textContent = opciones.length ? 'Contalo con tus palabras' : '¿Qué le pasa?';
    pintarMal(); mostrar('mal');
  }
  function pintarMal() {
    const it = ITEMS[E.idx], conChips = it.fallas.length > 0;
    document.querySelectorAll('#mal-fallas .c-chip').forEach(b => b.setAttribute('aria-pressed', String(borradorMal.fallas.includes(b.dataset.falla))));
    const otro = !conChips || borradorMal.fallas.includes('Otro');
    $('mal-otro-campo').classList.toggle('oculto', !otro);
    const desc = borradorMal.fallas.some(f => f !== 'Otro') || (otro && $('mal-otro').value.trim());
    $('mal-seguir').disabled = !desc;
    $('mal-seguir').textContent = desc ? (volverFinal || E.idx + 1 >= N ? 'Ir al final' : 'Seguir') : (conChips ? 'Elegí qué le pasa' : 'Escribí qué le pasa');
    $('mal-frenar').setAttribute('aria-pressed', String(!!E.frenar));
    const foto = $('mal-foto'); foto.classList.toggle('lista', !!borradorMal.foto);
    $('mal-foto-txt').textContent = borradorMal.foto ? 'Foto lista · tocá para cambiarla' : 'Sacar foto';
  }
  $('mal-fallas').addEventListener('click', e => {
    const b = e.target.closest('.c-chip'); if (!b) return;
    const f = b.dataset.falla, l = borradorMal.fallas, k = l.indexOf(f);
    if (k >= 0) l.splice(k, 1); else l.push(f);
    pintarMal(); if (f === 'Otro' && l.includes('Otro')) $('mal-otro').focus();
  });
  $('mal-otro').addEventListener('input', () => { borradorMal.otro = $('mal-otro').value; pintarMal(); });
  $('mal-frenar').addEventListener('click', () => { E.frenar = !E.frenar; marcarCambio(); pintarMal(); });
  $('mal-foto').addEventListener('click', () => $('mal-foto-input').click());
  $('mal-foto-input').addEventListener('change', async e => {
    const archivo = e.target.files[0]; e.target.value = ''; if (!archivo) return;
    $('mal-foto-txt').textContent = 'Guardando foto…';
    const it = ITEMS[E.idx], blob = await achicar(archivo);
    try { await fotos.poner(claveFoto(it.clave), blob); borradorMal.foto = 'pendiente'; }
    catch (err) { alert('No se pudo guardar la foto en el celular. Probá de nuevo.'); }
    pintarMal();
  });
  $('mal-seguir').addEventListener('click', () => {
    const it = ITEMS[E.idx];
    borradorMal.otro = $('mal-otro').value;
    const conChips = it.fallas.length > 0;
    E.resp[it.clave] = { respuesta: 'no_ok', valor: borradorMal.valor, fallas: conChips ? borradorMal.fallas.slice() : [], otro: (!conChips || borradorMal.fallas.includes('Otro')) ? borradorMal.otro.trim() : '', foto: borradorMal.foto };
    marcarCambio(); siguiente();
  });
  $('mal-atras').addEventListener('click', () => { if (volverFinal) { volverFinal = false; return irFinal(); } irItem(E.idx); });

  // ---------- Final ----------
  function irFinal() {
    E.idx = N; guardarLocal();
    let ok = 0, mal = 0, na = 0; const malos = [], faltan = [];
    ITEMS.forEach((it, i) => {
      const r = E.resp[it.clave];
      if (!r || (!r.respuesta && !r.valor)) { if (it.obligatorio) faltan.push(i); return; }
      if (r.respuesta === 'no_ok') { mal++; malos.push(i); } else if (r.respuesta === 'no_aplica') na++; else ok++;
    });
    $('n-ok').textContent = ok; $('n-mal').textContent = mal; $('n-na').textContent = na;
    const fl = $('final-faltan');
    fl.classList.toggle('oculto', !faltan.length);
    fl.replaceChildren(...(faltan.length ? [Object.assign(document.createElement('div'), { className: 'm-alerta a-warn', textContent: 'Te faltan ' + faltan.length + ' puntos. Tocá para completarlos:' })] : []),
      ...faltan.map(i => { const b = document.createElement('button'); b.type = 'button'; b.className = 'm-btn m-btn-sec'; b.style.marginTop = '8px'; b.textContent = ITEMS[i].texto; b.addEventListener('click', () => { volverFinal = true; irItem(i); }); return b; }));
    $('final-malos').replaceChildren(...malos.map(i => {
      const it = ITEMS[i], r = E.resp[it.clave];
      const b = document.createElement('button'); b.type = 'button'; b.className = 'c-malo';
      const t = document.createElement('strong'); t.textContent = it.texto;
      const d = document.createElement('span'); d.textContent = (r.valor ? r.valor + (it.unidad ? ' ' + it.unidad : '') + SEP : '') + observacion(r) + (r.foto ? SEP + 'con foto' : '');
      const h = document.createElement('span'); h.className = 'm-sub'; h.textContent = 'Tocá para cambiar';
      b.append(t, d, h); b.addEventListener('click', () => { volverFinal = true; irMal(i, null); }); return b;
    }));
    $('final-frenado').classList.toggle('oculto', !(E.frenar && mal));
    $('horometro').value = E.horometro || '';
    $('declaro').setAttribute('aria-pressed', String(!!E.declaro));
    $('final-errores').classList.add('oculto');
    pintarFirma(); mostrar('final');
  }
  let firmando = false;
  function faltantes() { return ITEMS.filter(it => it.obligatorio && !(E.resp[it.clave] && (E.resp[it.clave].respuesta || E.resp[it.clave].valor))).length; }
  function pintarFirma() {
    const b = $('b-firmar'), off = !navigator.onLine || sesionCerrada, faltan = faltantes();
    b.disabled = firmando || off || !E.declaro || faltan > 0;
    b.textContent = firmando ? 'Firmando…' : off ? 'Firmá cuando vuelva la señal' : faltan ? 'Completá los puntos que faltan' : E.declaro ? 'Firmar' : 'Marcá la declaración para firmar';
  }
  $('horometro').addEventListener('input', () => { E.horometro = $('horometro').value.trim(); marcarCambio(); });
  $('declaro').addEventListener('click', () => { E.declaro = !E.declaro; $('declaro').setAttribute('aria-pressed', String(E.declaro)); guardarLocal(); pintarFirma(); });
  $('final-atras').addEventListener('click', () => irItem(N - 1));
  $('b-firmar').addEventListener('click', async () => {
    if (firmando) return;
    firmando = true; pintarFirma(); $('final-errores').classList.add('oculto');
    try {
      clearTimeout(timer);
      while (enviando) await new Promise(r => setTimeout(r, 200));
      const hayMal = ITEMS.some(it => E.resp[it.clave] && E.resp[it.clave].respuesta === 'no_ok');
      const extra = f => { f.append('declaracion', '1'); if (E.frenar && hayMal) f.append('frenar', '1'); f.set('hora', ahora()); };
      let { r, j } = await enviar('completar', extra);
      if (r.status === 419) { await renovarToken(); ({ r, j } = await enviar('completar', extra)); }
      if (r.status === 401) throw Object.assign(new Error('sesion'), { sesion: true });
      if (r.ok && j.existente) { E.id = j.id; E.version = j.version; ({ r, j } = await enviar('completar', extra)); }
      if (r.ok && j.completo) { await limpiar(); location.href = j.redirect; return; }
      if (j.id) E.id = j.id; if (j.version) E.version = j.version; guardarLocal();
      const errores = j.errors ? Object.values(j.errors).flat() : [j.message || 'No se pudo firmar. Probá de nuevo.'];
      const el = $('final-errores'); el.replaceChildren(...errores.map(t => Object.assign(document.createElement('div'), { textContent: t }))); el.classList.remove('oculto');
    } catch (e) {
      if (e.sesion) { sesionCerrada = true; $('banda-sesion').classList.remove('oculto'); }
      else { const el = $('final-errores'); el.textContent = 'No se pudo firmar por la señal. Lo marcado sigue guardado: probá de nuevo en un rato.'; el.classList.remove('oculto'); }
    } finally { firmando = false; pintarFirma(); }
  });

  // ---------- Arranque ----------
  const banner = $('aviso-habilitacion');
  if (E.idx >= N) irFinal(); else irItem(E.idx);
  if (banner) setTimeout(() => banner.remove(), 15000);
  pintarEstado();
  if (E.sucio) programarSync(500);
})();
</script>
@endpush
@endif
