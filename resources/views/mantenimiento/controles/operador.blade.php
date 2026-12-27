@extends('layouts.movil')
@section('title', 'Mis controles de hoy')
@section('content')
<div class="m-cab">
<small>Hola, {{ \Illuminate\Support\Str::of(auth()->user()->name)->before(' ') }} · {{ now()->locale('es')->isoFormat('dddd D/MM') }}</small>
<h1>Mis controles de hoy</h1>
</div>
<div class="m-cuerpo">
@if(session('success'))<div class="m-alerta a-ok" role="status">{{ session('success') }}</div>@endif
@if(session('warning'))<div class="m-alerta a-warn" role="status">{{ session('warning') }}</div>@endif
@if($errors->any())<div class="m-alerta a-err" role="alert">{{ $errors->first() }}</div>@endif
@forelse($tarjetas as $t)
<div class="m-tarjeta">
<div class="m-fila">
<div><div class="m-nombre">{{ $t->m->nombre }}</div>
<div class="m-sub">{{ $t->m->numero }} · {{ $t->cl->nombre }}</div>
@if($t->estado === 'bloqueado')<div class="m-sub" style="color:#991B1B">{{ $t->m->bloqueo === 'frenada' ? 'Frenado' : 'En reparación' }}. Avisá a Mantenimiento.</div>
@elseif($t->estado === 'hecho')<div class="m-sub">Firmó {{ $t->hecho->user_nombre }}</div>@endif
</div>
@switch($t->estado)
@case('a_medias')<span class="m-chip c-medias">A medias · {{ $t->respondidas }} de {{ $t->total }}</span>@break
@case('hecho')<span class="m-chip {{ $t->hecho->resultado === 'no_ok' ? 'c-no' : 'c-hecho' }}">Hecho {{ $t->hecho->hora ? substr($t->hecho->hora,0,5) : '' }}</span>@break
@case('bloqueado')<span class="m-chip c-no">No usar</span>@break
@default<span class="m-chip c-pend">Pendiente</span>
@endswitch
</div>
@if($t->estado === 'a_medias')<a class="m-btn" href="{{ route('mantenimiento.controles.ver',$t->borrador->id) }}">Seguir</a>
@elseif($t->estado === 'pendiente')<a class="m-btn" href="{{ route('mantenimiento.controles.nuevo',[$t->m->id,$t->cl->id]) }}">Empezar</a>
@elseif($t->estado === 'hecho')<a class="m-btn m-btn-sec" href="{{ route('mantenimiento.controles.nuevo',[$t->m->id,$t->cl->id]) }}">Hacer otro control</a>@endif
</div>
@empty
<div class="m-tarjeta"><div class="m-nombre">No tenés controles para hacer</div><div class="m-sub">Cuando Mantenimiento publique el control de un equipo, aparece acá.</div></div>
@endforelse
@if($filtrada)<a class="m-link" href="{{ route('mantenimiento.controles') }}">Ver todos mis equipos</a>@endif
<a class="m-link" href="{{ route('mantenimiento.controles.registro') }}">Ver controles anteriores</a>
</div>
<div class="m-pie">
<a class="m-btn m-btn-aviso" href="{{ route('mantenimiento.avisos.nuevo') }}">
<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18h.01"/></svg>
Avisar una falla</a>
</div>
@endsection
