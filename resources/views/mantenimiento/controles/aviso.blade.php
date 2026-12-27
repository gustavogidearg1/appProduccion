@extends('layouts.movil')
@section('title', 'Avisar una falla')
@section('content')
<div style="display:flex;align-items:center;gap:4px;padding:8px 12px 0">
<a href="{{ route('mantenimiento.controles') }}" aria-label="Volver a mis controles" style="width:44px;height:44px;display:flex;align-items:center;justify-content:center;color:#374151"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></a>
<h1 style="margin:0;font-size:18px;font-weight:800">Avisar una falla</h1>
</div>
<form method="post" action="{{ route('mantenimiento.avisos.crear') }}" enctype="multipart/form-data" id="form-aviso" style="flex:1;display:flex;flex-direction:column">@csrf
<div class="m-cuerpo">
@if($errors->any())<div class="m-alerta a-err" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div id="sin-senal" class="m-alerta a-warn oculto" role="status">Sin señal. Para enviar el aviso necesitás conexión.</div>
<label class="m-campo">¿Qué equipo?
<select name="maquina_id" required>
<option value="">Elegí el equipo</option>
@foreach($maquinas as $mq)<option value="{{ $mq->id }}" @selected(old('maquina_id', $elegida) == $mq->id)>{{ $mq->nombre }} · {{ $mq->numero }}{{ $mq->bloqueo ? ' (frenado)' : '' }}</option>@endforeach
</select></label>
<label class="m-campo">¿Qué pasa?<textarea name="descripcion" rows="4" required minlength="3" maxlength="5000" placeholder="Ej: pierde aceite por abajo">{{ old('descripcion') }}</textarea></label>
<input type="file" name="foto" id="foto" accept="image/*" capture="environment" class="oculto">
<button type="button" class="m-btn m-btn-sec" id="b-foto" style="min-height:56px;border:2px dashed #9CA3AF;font-size:16px;font-weight:700">Sacar foto</button>
<input type="hidden" name="frenar" value="0" id="frenar">
<button type="button" id="b-frenar" aria-pressed="false" style="min-height:60px;border-radius:14px;border:2px solid #B91C1C;background:#fff;color:#991B1B;font:inherit;font-size:17px;font-weight:800;text-align:left;padding:10px 14px;cursor:pointer">No usar el equipo<span style="display:block;font-size:13px;font-weight:500">Queda frenado hasta que Mantenimiento lo revise</span></button>
</div>
<div class="m-pie"><button class="m-btn" id="b-enviar" style="min-height:64px;font-size:20px;background:#C2410C">Enviar aviso</button></div>
</form>
<script>
(function () {
  const foto = document.getElementById('foto'), bFoto = document.getElementById('b-foto');
  bFoto.addEventListener('click', () => foto.click());
  foto.addEventListener('change', () => { const ok = foto.files.length > 0; bFoto.textContent = ok ? 'Foto lista · tocá para cambiarla' : 'Sacar foto'; bFoto.style.borderColor = ok ? '#15803D' : '#9CA3AF'; bFoto.style.color = ok ? '#166534' : ''; });
  const bF = document.getElementById('b-frenar'), f = document.getElementById('frenar');
  bF.addEventListener('click', () => { const on = f.value !== '1'; f.value = on ? '1' : '0'; bF.setAttribute('aria-pressed', String(on)); bF.style.background = on ? '#B91C1C' : '#fff'; bF.style.color = on ? '#fff' : '#991B1B'; });
  const senal = () => { const off = !navigator.onLine; document.getElementById('sin-senal').classList.toggle('oculto', !off); document.getElementById('b-enviar').disabled = off; };
  window.addEventListener('online', senal); window.addEventListener('offline', senal); senal();
  document.getElementById('form-aviso').addEventListener('submit', () => { const b = document.getElementById('b-enviar'); setTimeout(() => { b.disabled = true; b.textContent = 'Enviando…'; }, 0); });
})();
</script>
@endsection
