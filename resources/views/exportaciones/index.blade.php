@extends('layouts.app')
@section('title', 'Exportaciones')
@section('content')
<div class="container-fluid py-4" id="exportaciones">
    <h1>Exportaciones para Excel y Power BI</h1>
    <p class="text-muted">Datos de la app en un link fijo, para traerlos con Power Query (Excel) o Power BI y actualizarlos con un clic. Se calculan en el momento: siempre traen lo último cargado.</p>

    @if (session('ok'))<div class="alert alert-success">{{ session('ok') }}</div>@endif
    @if (session('links_nuevos'))
        <div class="alert alert-warning">
            <p class="fw-semibold mb-2">Links nuevos (solo se muestran esta vez). La clave es la misma: si lo revocás, dejan de andar los dos.</p>
            @foreach (session('links_nuevos') as $nombre => $link)
                <label class="form-label small mb-1" for="link-{{ $loop->index }}">{{ $nombre }}</label>
                <div class="input-group mb-2">
                    <input class="form-control font-monospace" id="link-{{ $loop->index }}" value="{{ $link }}" readonly>
                    <button type="button" class="btn btn-dark" data-copiar="#link-{{ $loop->index }}"><i class="bi bi-clipboard"></i> Copiar</button>
                </div>
            @endforeach
            <small class="d-block">Quien tenga estos links puede bajar los datos sin entrar a la app: no los compartas fuera de la empresa. Si se pierden o se filtran, revocalos y generá otros.</small>
        </div>
    @endif

    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <strong class="me-auto"><i class="bi bi-truck-flatbed"></i> Unidades</strong>
            <a class="btn btn-sm btn-primary" href="{{ route('exportar.unidades') }}"><i class="bi bi-download"></i> Descargar CSV</a>
        </div>
        <div class="card-body">
            <p class="mb-2">Una fila por chasis, de todos los planes (también las entregadas y canceladas, con su estado):</p>
            <ul class="mb-2">
                <li><strong>Plan</strong>: número, estado, fecha y mes del plan, fin planificado.</li>
                <li><strong>Unidad</strong>: chasis, serie, número de unidad, estado, color, código, producto, familia y UE.</li>
                <li><strong>Venta</strong>: Vendida / Reservada / Sin venta («Sin dato» en entregadas del historial sin venta cargada), número y fecha de la venta, entrega pactada y cliente.</li>
                <li><strong>Etapas</strong>: por cada una, fecha planificada y fecha real de fin
                    ({{ $etapas->pluck('nombre')->implode(', ') }}). Las etapas del plan (Corte, Plegado…) valen para todas sus unidades.</li>
                <li><strong>Entrega</strong>: etapa actual, entrega estimada (la misma que ves en cada chasis) y fecha de entrega.</li>
            </ul>
            <small class="text-muted">Archivo CSV separado por «;», coma decimal y fechas AAAA-MM-DD. Una celda vacía es «sin dato».</small>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
            <strong class="me-auto"><i class="bi bi-list-columns-reverse"></i> Avances</strong>
            <a class="btn btn-sm btn-primary" href="{{ route('exportar.avances') }}"><i class="bi bi-download"></i> Descargar CSV</a>
        </div>
        <div class="card-body">
            <p class="mb-2">Una fila por chasis y etapa registrada (formato largo, cómodo para tablas dinámicas y Power BI):</p>
            <ul class="mb-2">
                <li>Plan, chasis, producto, familia, UE y venta, para filtrar.</li>
                <li><strong>Etapa</strong>, su orden, <strong>Alcance</strong> (Plan o Unidad) y estado: Pendiente, En proceso o Completada.</li>
                <li>Inicio y fin <strong>planificados</strong>, inicio y fin <strong>reales</strong>, y el mes del fin real.</li>
                <li><strong>Duración</strong> y <strong>atraso</strong> en días hábiles (sin fines de semana ni días no laborables de Plazos y calendario), y la <strong>situación</strong>: A tiempo, Terminada con atraso, Terminada antes, Vencida (sin terminar y con el plan vencido), En plazo, Sin plan, Anulada (plan anulado o unidad cancelada) o Sin registrar (unidad entregada sin esa etapa cargada).</li>
                <li>Modalidad (Interno o Tercero) y tercero.</li>
            </ul>
            <small class="text-muted">Las etapas del plan (Corte, Plegado…) se repiten en cada unidad del plan con Alcance «Plan»: para contar planes y no unidades, filtrá Alcance o tomá Plan + Etapa sin repetir.</small>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header fw-semibold"><i class="bi bi-link-45deg"></i> Links de acceso</div>
                <div class="card-body">
                    <p class="small text-muted">Excel y Power BI no pueden iniciar sesión en la app: usan un link con una clave de solo lectura (la misma clave sirve para Unidades y Avances). Generá uno por planilla o tablero, con un nombre que diga para qué es, así podés revocarlo sin afectar a los demás.</p>
                    <form method="POST" action="{{ route('exportaciones.accesos.crear') }}" class="row g-2 mb-3">
                        @csrf
                        <div class="col-sm-8">
                            <label class="visually-hidden" for="acceso-nombre">Nombre del link</label>
                            <input class="form-control @error('nombre') is-invalid @enderror" id="acceso-nombre" name="nombre" maxlength="100" required value="{{ old('nombre') }}" placeholder="Ej.: Excel Productividad desde Pintura">
                            @error('nombre')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-sm-4 d-grid"><button class="btn btn-success"><i class="bi bi-plus-lg"></i> Generar link</button></div>
                    </form>
                    @if ($accesos->isEmpty())
                        <p class="text-muted mb-0">Todavía no hay links generados.</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead><tr><th>Nombre</th><th>Generado</th><th>Último uso</th><th class="text-end">Usos</th><th></th></tr></thead>
                                <tbody>
                                    @foreach ($accesos as $a)
                                        <tr class="{{ $a->revocado_at ? 'text-muted' : '' }}">
                                            <td>{{ $a->nombre }}</td>
                                            <td class="small">{{ \Carbon\Carbon::parse($a->created_at)->format('d/m/Y H:i') }}<br>{{ $a->user_nombre }}</td>
                                            <td class="small">{{ $a->ultimo_uso_at ? \Carbon\Carbon::parse($a->ultimo_uso_at)->format('d/m/Y H:i') : 'Nunca' }}</td>
                                            <td class="text-end">{{ $a->usos }}</td>
                                            <td class="text-end">
                                                @if ($a->revocado_at)
                                                    <span class="badge text-bg-secondary" title="Por {{ $a->revocado_por }}">Revocado {{ \Carbon\Carbon::parse($a->revocado_at)->format('d/m/Y') }}</span>
                                                @else
                                                    <form method="POST" action="{{ route('exportaciones.accesos.revocar', $a->id) }}" onsubmit="return confirm('¿Revocar el link «{{ e($a->nombre) }}»? Las planillas que lo usan dejan de actualizarse.')">
                                                        @csrf @method('DELETE')
                                                        <button class="btn btn-sm btn-outline-danger">Revocar</button>
                                                    </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header fw-semibold"><i class="bi bi-question-circle"></i> Cómo conectarlo</div>
                <div class="card-body small">
                    <p class="fw-semibold mb-1"><i class="bi bi-file-earmark-excel text-success"></i> Excel (Power Query)</p>
                    <ol>
                        <li>Datos › Obtener datos › De otras fuentes › <strong>Desde la web</strong>.</li>
                        <li>Pegá el link y Aceptar. Si pregunta el acceso, elegí <strong>Anónimo</strong>.</li>
                        <li>En la vista previa, «Transformar datos» para ajustar columnas, o «Cargar».</li>
                        <li>Para traer lo último: Datos › <strong>Actualizar todo</strong>.</li>
                    </ol>
                    <p class="fw-semibold mb-1"><i class="bi bi-bar-chart-fill text-warning"></i> Power BI</p>
                    <ol class="mb-2">
                        <li>Obtener datos › <strong>Web</strong>, pegá el link, acceso <strong>Anónimo</strong>.</li>
                        <li>Para actualizar: botón «Actualizar».</li>
                    </ol>
                    <p class="text-muted mb-0">Power Query toma las columnas por su nombre: si más adelante se agrega una columna o una etapa, las consultas siguen funcionando.</p>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
document.querySelectorAll('[data-copiar]').forEach(b => b.addEventListener('click', () => {
    const campo = document.querySelector(b.dataset.copiar);
    campo.select();
    (navigator.clipboard ? navigator.clipboard.writeText(campo.value) : Promise.reject()).catch(() => document.execCommand('copy'));
    b.innerHTML = '<i class="bi bi-check-lg"></i> Copiado';
}));
</script>
@endsection
