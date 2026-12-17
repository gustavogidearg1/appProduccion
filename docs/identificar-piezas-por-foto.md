# Identificar piezas por foto — especificación para appProduccion

Documento para pasarle a Claude Code. Pedido: "Leé docs/identificar-piezas-por-foto.md y empezá por la Fase 1".

## 1. Objetivo

Agregar a la app (Laravel 12, PHP 8.3, MySQL, Bootstrap 5 + Bootstrap Icons) una opción de menú "Identificar pieza". El operario saca una foto de una pieza de chapa desde el celular o la PC; la app la compara con el catálogo de piezas usando la API de Claude y devuelve una tarjeta:

```
Cod: 909010
Desc: TAPA FRENTE SOPORTE RODAMIENTO
Conj: CONJ TUBO DESC INFERIOR INNOVA
Desc-Madre: TA Innova
```

Reglas de respuesta (definidas por el usuario):

- Si el sistema está seguro: mostrar la tarjeta con el código, sin explicaciones.
- Si hay duda: mostrar los códigos candidatos (cada uno con su tarjeta) y explicar por qué.
- Si no coincide con ninguna pieza: decirlo claramente. No inventar códigos.
- Una misma pieza puede estar en varias filas del Excel (distinto Cod-Madre): mostrar todas, y avisar cuando una fila tiene el conjunto vacío o una nota de Control.

## 2. Contexto del proyecto (ya existe, no rehacer)

- Repo: gustavogidearg1/appProduccion. En producción: produccion.comofrasrl.com.ar.
- Menú lateral: `resources/views/layouts/menu.blade.php` (secciones Operación / ABM / Calidad / Ventas / Reportes / Mantenimiento; enlaces con clases `nav-link text-white rounded` y `bg-warning text-dark` para el activo; íconos `bi bi-*`).
- Rutas: `routes/web.php` y archivos aparte como `routes/mantenimiento.php` (incluido al final de web.php con `require`). Seguir ese patrón: crear `routes/piezas.php`.
- Estilo de referencia para controlador, validación, fotos y vistas: `MantenimientoController` y `resources/views/mantenimiento/orden-form.blade.php` (guarda fotos en el disco local y las sirve por una ruta autenticada).
- Multiempresa: los usuarios tienen `company_id` y `activo`. Mismo chequeo que `MantenimientoController::empresa()`.
- Ya instalados: spatie/laravel-permission, endroid/qr-code. Hay cola en base de datos (`QUEUE_CONNECTION=database`) y PWA (`layouts/pwa-produccion.blade.php`).
- `.gitignore` excluye `.env` y `public/build`. Las imágenes del catálogo no van a git.

## 3. Datos de origen (carpeta compartida de OneDrive)

- Excel `Destinos_Estiquetas_IA.xlsx`, hoja **Destinos**. Columnas conocidas: B = Desc-Madre, C = Cod (código de la pieza), D = Desc, L = Dest (destino), N = Conj. Hay columnas ocultas o desplazadas y existe una columna Cod-Madre: leer por nombre de encabezado, no por letra, y confirmar los encabezados con el usuario antes de importar. El valor de Cod puede venir como `Cod 909010`: normalizar a `909010`.
- Imágenes de piezas en `Compartido\Lectura_Planos_x_Imagen`: un JPG por pieza, nombre = código sin ceros iniciales (`901196.jpg`, no `00901196.jpg`). Estilo: solo contorno negro, sin relleno y sin código escrito. Son alrededor de 500 imágenes (tandas de 142, 139 y 218; algunas repetidas).

### Decisión de arquitectura: la app NO lee OneDrive en cada consulta

OneDrive es la fuente, no el origen en tiempo de ejecución. Leerlo directo desde el servidor exigiría Microsoft Graph con una cuenta personal (no Microsoft 365 laboral), que es incómodo y frágil. En cambio:

- El Excel se importa a MySQL con un comando artisan (`piezas:importar`).
- Las imágenes se copian a `storage/app/piezas/referencia/{cod}.jpg` con un comando (`piezas:sincronizar-imagenes {carpeta}`).
- Actualizar el catálogo = bajar el Excel y las imágenes nuevas, copiarlos al servidor y correr los comandos.
- Opcional a futuro (Fase 5): sincronización automática por Microsoft Graph.

## 4. Cómo funciona la identificación (diseño recomendado)

No se pueden mandar ~500 imágenes en cada consulta (costo y límites). Se hace en dos pasos, usando Claude con visión por la API de Anthropic.

**Preparación** (una sola vez, y al agregar piezas): `php artisan piezas:describir` manda cada imagen de referencia a Claude y guarda un descriptor corto y estructurado (ver §7) en `piezas.descriptor_json` y `piezas.descriptor_texto`. Se puede hacer con la Batch API para abaratar.

**Por cada foto:**

1. **Preselección.** Se manda la foto del operario + el catálogo de descriptores en texto (una línea por pieza, ~500 líneas) como bloque de sistema con `cache_control: {"type":"ephemeral"}` para que se cachee. Claude devuelve hasta 8 códigos candidatos.
2. **Decisión.** Se manda la foto + las imágenes de referencia de esos candidatos. Claude devuelve el veredicto en JSON (§7).
3. **Validación en Laravel.** Todo código devuelto se verifica contra la tabla `piezas`. Si no existe, se descarta. Nunca se muestra un código que no esté en la base.
4. Se arma la tarjeta con los datos de MySQL (no con lo que diga el modelo).

## 5. Base de datos (migraciones nuevas, prefijo de fecha 2026_12_xx)

**piezas**
id, cod (string, único, normalizado sin ceros iniciales), imagen_ruta (nullable), imagen_hash (nullable), descriptor_json (json, nullable), descriptor_texto (text, nullable), activa (bool), timestamps.

**pieza_destinos** (una pieza puede tener varias filas)
id, pieza_id (FK), cod_madre (nullable), desc_madre, descripcion, destino (nullable), conjunto (nullable), nota_control (nullable), fila_excel (int), timestamps.

**pieza_identificaciones** (historial y base para medir aciertos)
id, company_id, user_id, foto_ruta, estado (seguro | duda | ninguna | error), codigo (nullable), candidatos (json), respuesta_json (json), modelo, tokens_entrada, tokens_salida, confirmada (nullable bool), codigo_correcto (nullable), timestamps.

## 6. Archivos a crear o tocar

| Archivo | Qué hace |
|---|---|
| `routes/piezas.php` + require en web.php | Rutas con `middleware('auth')`: GET /piezas/identificar, POST /piezas/identificar (con `throttle:10,1`), GET /piezas/identificaciones/{id}/foto, POST /piezas/identificaciones/{id}/confirmar, GET /piezas/referencia/{cod} (sirve la imagen de referencia) |
| `app/Http/Controllers/PiezaIdentificacionController.php` | Pantalla y endpoint; devuelve JSON para pintar la tarjeta |
| `app/Services/IdentificadorPiezas.php` | Orquesta los dos pasos y la validación |
| `app/Services/ClaudeClient.php` | Cliente de la API con el facade Http de Laravel (sin dependencias nuevas) |
| `config/services.php` | Sección `anthropic`: key, model, timeout |
| `app/Console/Commands/ImportarPiezas.php` | `piezas:importar {archivo.xlsx}` |
| `app/Console/Commands/SincronizarImagenesPiezas.php` | `piezas:sincronizar-imagenes {carpeta}` |
| `app/Console/Commands/DescribirPiezas.php` | `piezas:describir` (solo las que no tienen descriptor; opción `--forzar`) |
| `app/Console/Commands/ProbarIdentificacion.php` | `piezas:probar {carpeta}`: fotos con el código en el nombre, informa porcentaje de aciertos |
| `resources/views/piezas/identificar.blade.php` | Pantalla (extiende layouts.app) |
| `resources/views/layouts/menu.blade.php` | Agregar el botón (ver abajo) |
| Migraciones y modelos `Pieza`, `PiezaDestino`, `PiezaIdentificacion` | Según §5 |

Botón de menú (en la sección Operación, después de "Hallazgo de mantenimiento"):

```blade
<a href="{{ route('piezas.identificar') }}"
   class="nav-link text-white rounded {{ request()->routeIs('piezas.*') ? 'bg-warning text-dark' : '' }}">
    <i class="bi bi-camera me-2"></i>Identificar pieza
</a>
```

Pantalla:

- `<input type="file" accept="image/*" capture="environment">` para abrir la cámara trasera en el celular.
- Antes de subir, achicar la foto en el navegador (canvas) a 1568 px de lado mayor, JPEG calidad ~0.85.
- Envío con fetch y estado de carga ("Analizando pieza…"); la consulta puede tardar varios segundos.
- Mostrar la foto sacada junto a la imagen de referencia del código elegido, para que el operario verifique a ojo.
- Botones "Es correcta" / "No es esta" (con campo opcional para el código correcto). Se guardan en `pieza_identificaciones`.
- Consejo en pantalla para mejores fotos: pieza sola, fondo liso y contrastante, foto desde arriba, sin sombras fuertes.
- Nota: la cámara desde el navegador exige HTTPS. En producción ya lo es; en local funciona en localhost/127.0.0.1.

## 7. Contratos con Claude

Llamada (`POST https://api.anthropic.com/v1/messages`, cabeceras `x-api-key`, `anthropic-version: 2023-06-01`, `content-type: application/json`). Imagen como bloque `{"type":"image","source":{"type":"base64","media_type":"image/jpeg","data":"..."}}`. Modelo tomado de `ANTHROPIC_MODEL` (valor por defecto sugerido: `claude-sonnet-5-5`; probar también `claude-opus-5-5` si la precisión no alcanza). Pedir solo JSON y parsearlo con tolerancia (quitar posibles cercos ```).

Instrucción predeterminada (sistema), base para ajustar:

> Sos un asistente de identificación de piezas de chapa de una fábrica de maquinaria agrícola. Recibís la foto de una pieza y comparás su forma con el catálogo de dibujos. Los dibujos de referencia son solo el contorno negro de la pieza vista de frente. La foto puede tener perspectiva, sombras, reflejos o fondo desordenado: ignorá todo eso y concentrate en la silueta, los agujeros, las ranuras, los dobleces visibles y las proporciones. Compará proporciones y cantidad/posición de agujeros y ranuras antes que el tamaño absoluto. No inventes códigos: solo podés responder con códigos del catálogo recibido. Si no estás seguro, devolvé candidatos y explicá qué los distingue. Si ninguno coincide, decilo.

Descriptor de cada pieza (`descriptor_json`), pedido en JSON corto:

```json
{"forma_general":"disco|placa rectangular|placa con esquinas cortadas|...","relacion_aspecto":1.4,"agujeros":[{"tipo":"circular|ranura|oval","posicion":"centro|superior izq|...","tamano":"grande|mediano|chico"}],"cantidad_agujeros":5,"detalles":"breve texto libre"}
```

`descriptor_texto` es una línea corta derivada, con el código al principio, para armar el catálogo.

Respuesta del paso 1: `{"candidatos":["909010","1309003"]}` (máximo 8).

Respuesta del paso 2:

```json
{"estado":"seguro|duda|ninguna",
 "codigo":"909010",
 "candidatos":[{"codigo":"909010","motivo":"..."}],
 "explicacion":"solo si estado = duda o ninguna"}
```

## 8. Configuración

En `.env` (y `.env.example` sin valores):

```
ANTHROPIC_API_KEY=
ANTHROPIC_MODEL=claude-sonnet-5-5
ANTHROPIC_TIMEOUT=90
```

- La API key se crea en console.anthropic.com. Es independiente de la suscripción de claude.ai y se factura aparte. No pegarla en chats ni subirla a git.
- Producción (hosting con cPanel): verificar que el servidor permita salida HTTPS a api.anthropic.com, que `max_execution_time` sea al menos 120 s, y copiar `storage/app/piezas/referencia/` a mano (no va en git).

## 9. Orden de trabajo sugerido

- **Fase 1 — Catálogo.** Migraciones, modelos, importador del Excel, sincronizador de imágenes, ruta + vista vacía + botón de menú. Criterio: `piezas` y `pieza_destinos` cargadas y la pantalla accesible desde el menú.
- **Fase 2 — Descriptores.** ClaudeClient y `piezas:describir`. Revisar a mano ~20 descriptores antes de procesar todo.
- **Fase 3 — Identificación.** IdentificadorPiezas, endpoint, tarjeta, historial. Criterio: foto de prueba → tarjeta correcta de 909010.
- **Fase 4 — Medición y ajuste.** Confirmaciones del operario y `piezas:probar`. Armar un set de fotos reales etiquetadas (ideal 50 o más, con piezas parecidas entre sí) y ajustar prompts, cantidad de candidatos y modelo según el resultado.
- **Fase 5 — Opcionales.** Sincronización automática con OneDrive por Microsoft Graph; preselección con visión clásica (OpenCV, comparación de contornos) si el paso 1 no alcanza; cola para no bloquear la pantalla.

## 10. Riesgos y puntos a validar

- No hay medición de precisión todavía. Hubo solo dos pruebas manuales: una coincidió (909010) y otra no estaba en el catálogo. La Fase 4 es obligatoria antes de usarlo en planta.
- Piezas muy parecidas (por ejemplo 1309003, 1309026 y 1309072) pueden confundirse. Por eso existe el estado `duda` con candidatos y la confirmación visual del operario.
- Las fotos reales difieren de los dibujos (perspectiva, chapa con relieve, fondo). Las pautas de foto de la pantalla importan.
- Costo por consulta: medirlo con `tokens_entrada` y `tokens_salida` guardados en cada identificación antes de generalizarlo.
- Privacidad: las fotos van a la API de Anthropic. Mostrar en la pantalla un aviso breve de uso y no fotografiar personas ni datos de clientes.
- La API puede fallar o tardar: manejar timeout, reintento único y un mensaje claro de error (`estado = error`).

## 11. Pautas para Claude Code

- Leer antes `menu.blade.php`, `routes/mantenimiento.php`, `MantenimientoController.php` y `orden-form.blade.php`, y copiar sus convenciones.
- Preguntar antes de instalar paquetes. Para leer el Excel proponer phpoffice/phpspreadsheet (solo lectura).
- No tocar `.env` real ni subir secretos; actualizar solo `.env.example`.
- Escribir al menos una prueba de feature por endpoint, con el cliente de Claude simulado (`Http::fake`).
- No cambiar módulos existentes salvo el botón del menú y el require de rutas.
