@extends('layouts.app')

@section('content')
    <h1>Identificar pieza</h1>

    <p class="text-muted small">
        Catálogo: {{ (int) ($catalogo->total ?? 0) }} piezas activas,
        {{ (int) ($catalogo->con_imagen ?? 0) }} con imagen de referencia.
    </p>

    <div class="card card-body mb-3" data-captura-pieza>
        {{-- Paso 1: tomar la foto --}}
        <div data-paso="captura">
            <label for="fotoCamara" class="btn btn-warning btn-lg w-100 py-3 mb-2">
                <i class="bi bi-camera-fill me-2"></i>Sacar foto de la pieza
            </label>
            <input id="fotoCamara" type="file" accept="image/*" capture="environment" class="d-none">

            <label for="fotoArchivo" class="btn btn-outline-secondary w-100">
                <i class="bi bi-image me-2"></i>Elegir una foto guardada
            </label>
            <input id="fotoArchivo" type="file" accept="image/*" class="d-none">
        </div>

        <div class="text-center py-4 d-none" data-paso="procesando">
            <div class="spinner-border text-warning" role="status"></div>
            <div class="mt-2">Preparando la foto…</div>
        </div>

        {{-- Paso 2: revisar la foto --}}
        <div class="d-none" data-paso="vista">
            <img alt="Foto de la pieza" class="img-fluid rounded border d-block mx-auto mb-2" style="max-height: 60vh" data-vista-previa>
            <p class="text-muted small text-center mb-3" data-info-foto></p>

            <div class="d-grid gap-2">
                <button type="button" class="btn btn-success btn-lg" disabled data-identificar>
                    <i class="bi bi-search me-2"></i>Identificar
                </button>
                <div class="form-text text-center mt-0">
                    La identificación automática se habilita en la próxima etapa.
                </div>
                <button type="button" class="btn btn-outline-secondary" data-otra-foto>
                    <i class="bi bi-arrow-repeat me-2"></i>Sacar otra foto
                </button>
            </div>
        </div>

        <div class="alert alert-danger mt-3 mb-0 d-none" role="alert" data-error-foto></div>
    </div>

    <div class="card card-body mb-3">
        <h2 class="h6"><i class="bi bi-lightbulb me-1"></i>Para una mejor foto</h2>
        <ul class="mb-0">
            <li>La pieza sola, sin otras piezas alrededor.</li>
            <li>Fondo liso y que contraste con la chapa.</li>
            <li>Foto tomada desde arriba, de frente a la pieza.</li>
            <li>Sin sombras fuertes ni reflejos.</li>
        </ul>
    </div>

    <p class="text-muted small">
        <i class="bi bi-shield-lock me-1"></i>
        Las fotos se envían a un servicio externo de análisis de imágenes (Anthropic).
        No fotografíes personas ni documentos con datos de clientes.
    </p>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const caja = document.querySelector('[data-captura-pieza]');
            if (!caja) return;

            const LADO_MAXIMO = 1568;
            const CALIDAD = 0.85;
            const pasos = caja.querySelectorAll('[data-paso]');
            const vista = caja.querySelector('[data-vista-previa]');
            const info = caja.querySelector('[data-info-foto]');
            const error = caja.querySelector('[data-error-foto]');
            const entradas = [document.getElementById('fotoCamara'), document.getElementById('fotoArchivo')];
            let urlVista = null;

            // Foto ya achicada, lista para enviar en la etapa de identificación.
            window.fotoPieza = null;

            function mostrar(paso) {
                pasos.forEach(p => p.classList.toggle('d-none', p.dataset.paso !== paso));
            }

            function avisar(mensaje) {
                error.textContent = mensaje || '';
                error.classList.toggle('d-none', !mensaje);
            }

            function cargarImagen(archivo) {
                return new Promise((resolver, rechazar) => {
                    const url = URL.createObjectURL(archivo);
                    const img = new Image();
                    img.onload = () => { URL.revokeObjectURL(url); resolver(img); };
                    img.onerror = () => { URL.revokeObjectURL(url); rechazar(new Error('formato')); };
                    img.src = url;
                });
            }

            // Achica a 1568 px de lado mayor y convierte a JPEG. El navegador ya respeta la rotación del celular.
            async function achicar(archivo) {
                const img = await cargarImagen(archivo);
                const escala = Math.min(1, LADO_MAXIMO / Math.max(img.naturalWidth, img.naturalHeight));
                const canvas = document.createElement('canvas');
                canvas.width = Math.round(img.naturalWidth * escala);
                canvas.height = Math.round(img.naturalHeight * escala);
                const ctx = canvas.getContext('2d');
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, canvas.width, canvas.height);
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                const blob = await new Promise(r => canvas.toBlob(r, 'image/jpeg', CALIDAD));
                if (!blob) throw new Error('conversion');
                return { blob, ancho: canvas.width, alto: canvas.height };
            }

            async function procesar(evento) {
                const archivo = evento.target.files && evento.target.files[0];
                evento.target.value = '';
                if (!archivo) return;
                avisar('');
                if (!archivo.type.startsWith('image/')) {
                    avisar('El archivo elegido no es una imagen.');
                    return;
                }
                mostrar('procesando');
                try {
                    const foto = await achicar(archivo);
                    window.fotoPieza = foto.blob;
                    if (urlVista) URL.revokeObjectURL(urlVista);
                    urlVista = URL.createObjectURL(foto.blob);
                    vista.src = urlVista;
                    info.textContent = `${foto.ancho} × ${foto.alto} px · ${Math.round(foto.blob.size / 1024)} KB`;
                    mostrar('vista');
                } catch (e) {
                    window.fotoPieza = null;
                    mostrar('captura');
                    avisar('No se pudo leer la foto. Probá sacarla de nuevo o elegí otra (formato JPG o PNG).');
                }
            }

            entradas.forEach(e => e.addEventListener('change', procesar));

            caja.querySelector('[data-otra-foto]').addEventListener('click', function () {
                window.fotoPieza = null;
                avisar('');
                mostrar('captura');
                document.getElementById('fotoCamara').click();
            });
        });
    </script>
@endsection
