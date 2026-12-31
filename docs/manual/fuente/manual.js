const fs = require('fs');
const path = require('path');
const {
  Document, Packer, Paragraph, TextRun, HeadingLevel, AlignmentType, ImageRun,
  Table, TableRow, TableCell, WidthType, BorderStyle, ShadingType, LevelFormat,
  TableOfContents, PageBreak, Footer, Header, PageNumber, TabStopType,
} = require('docx');

const OUT = process.argv[2] || path.join(__dirname, 'Manual-tecnico-appProduccion.docx');
const IMG = path.join(__dirname, 'img');
const VERDE = '1F6F5C', AZUL = '17384A', OCRE = 'B7791F', GRIS = '5B6470';
const CONTENIDO = 9026; // A4 con márgenes de 1" (11906 - 2*1440)

// ---------- helpers ----------
// Texto con **negrita** y `código` en línea.
function runs(texto, base = {}) {
  const partes = texto.split(/(\*\*[^*]+\*\*|`[^`]+`|\*[^*\s][^*]*\*)/g).filter(Boolean);
  return partes.map(p => {
    if (p.startsWith('**')) return new TextRun({ ...base, text: p.slice(2, -2), bold: true });
    if (p.startsWith('*') && p.length > 2) return new TextRun({ ...base, text: p.slice(1, -1), italics: true });
    if (p.startsWith('`')) return new TextRun({ ...base, text: p.slice(1, -1), font: 'Consolas', size: 19, color: AZUL });
    return new TextRun({ ...base, text: p });
  });
}
const P = (t, o = {}) => new Paragraph({ children: runs(t), spacing: { after: 120, line: 288 }, ...o });
const H1 = (t, salto = false) => new Paragraph({ heading: HeadingLevel.HEADING_1, children: [new TextRun(t)], pageBreakBefore: salto });
const H2 = t => new Paragraph({ heading: HeadingLevel.HEADING_2, children: [new TextRun(t)] });
const H3 = t => new Paragraph({ heading: HeadingLevel.HEADING_3, children: [new TextRun(t)] });
const B = (t, nivel = 0) => new Paragraph({ children: runs(t), numbering: { reference: 'vinetas', level: nivel }, spacing: { after: 60, line: 276 } });
const N = (t, ref = 'pasos') => new Paragraph({ children: runs(t), numbering: { reference: ref, level: 0 }, spacing: { after: 60, line: 276 } });

// Bloque de código: un párrafo por línea, fondo gris claro y borde izquierdo.
function CODE(texto, titulo) {
  const out = [];
  if (titulo) out.push(new Paragraph({ children: [new TextRun({ text: titulo, size: 17, color: GRIS, italics: true })], spacing: { before: 120, after: 40 }, keepNext: true }));
  const lineas = texto.replace(/\s+$/, '').split('\n');
  lineas.forEach((l, i) => out.push(new Paragraph({
    children: [new TextRun({ text: l.length ? l : ' ', font: 'Consolas', size: 16, color: '1E293B' })],
    shading: { type: ShadingType.CLEAR, fill: 'F3F5F7', color: 'auto' },
    border: { left: { style: BorderStyle.SINGLE, size: 18, color: VERDE, space: 6 } },
    spacing: { before: i === 0 ? 40 : 0, after: i === lineas.length - 1 ? 160 : 0, line: 240 },
    indent: { left: 120 },
    keepLines: true, keepNext: i < lineas.length - 1 && lineas.length < 30,
  })));
  return out;
}

// Recuadro de nota ("Para qué sirve", "Ojo", etc.)
function NOTA(titulo, texto, color = OCRE, fondo = 'FDF6E3') {
  const ps = Array.isArray(texto) ? texto : [texto];
  return [
    new Paragraph({
      children: [new TextRun({ text: titulo, bold: true, color })],
      shading: { type: ShadingType.CLEAR, fill: fondo, color: 'auto' },
      border: { left: { style: BorderStyle.SINGLE, size: 24, color, space: 8 } },
      indent: { left: 160 }, spacing: { before: 160, after: 0 }, keepNext: true,
    }),
    ...ps.map((t, i) => new Paragraph({
      children: runs(t),
      shading: { type: ShadingType.CLEAR, fill: fondo, color: 'auto' },
      border: { left: { style: BorderStyle.SINGLE, size: 24, color, space: 8 } },
      indent: { left: 160 }, spacing: { after: i === ps.length - 1 ? 200 : 40, line: 276 },
      keepNext: i < ps.length - 1,
    })),
  ];
}
const PARAQUE = t => NOTA('Para qué sirve (visión del usuario)', t, VERDE, 'EAF4F1');
const OJO = t => NOTA('Ojo', t, OCRE, 'FDF6E3');

function IMAGEN(nombre, anchoPx, altoPx, epigrafe, ancho = 600) {
  const alto = Math.round(ancho * altoPx / anchoPx);
  return [
    new Paragraph({
      alignment: AlignmentType.CENTER, spacing: { before: 120, after: 40 }, keepNext: true,
      children: [new ImageRun({ type: 'png', data: fs.readFileSync(path.join(IMG, nombre + '.png')), transformation: { width: ancho, height: alto }, altText: { title: epigrafe, description: epigrafe, name: nombre } })],
    }),
    new Paragraph({ alignment: AlignmentType.CENTER, spacing: { after: 200 }, children: [new TextRun({ text: epigrafe, size: 17, italics: true, color: GRIS })] }),
  ];
}

function IMAGENES2(a, b, anchoPx, altoPx, epigrafe, ancho = 230) {
  const alto = Math.round(ancho * altoPx / anchoPx);
  const img = n => new ImageRun({ type: "png", data: fs.readFileSync(path.join(IMG, n + ".png")), transformation: { width: ancho, height: alto }, altText: { title: epigrafe, description: epigrafe, name: n } });
  return [
    new Paragraph({ alignment: AlignmentType.CENTER, spacing: { before: 120, after: 40 }, keepNext: true, children: [img(a), new TextRun("     "), img(b)] }),
    new Paragraph({ alignment: AlignmentType.CENTER, spacing: { after: 200 }, children: [new TextRun({ text: epigrafe, size: 17, italics: true, color: GRIS })] }),
  ];
}

const borde = { style: BorderStyle.SINGLE, size: 4, color: 'C9D1D9' };
const bordes = { top: borde, bottom: borde, left: borde, right: borde };
function TABLA(encabezados, filas, anchos) {
  const total = anchos.reduce((a, b) => a + b, 0);
  const celda = (t, i, head) => new TableCell({
    width: { size: anchos[i], type: WidthType.DXA }, borders: bordes,
    shading: head ? { type: ShadingType.CLEAR, fill: 'E6EEF2', color: 'auto' } : undefined,
    margins: { top: 60, bottom: 60, left: 100, right: 100 },
    children: [new Paragraph({ children: head ? [new TextRun({ text: t, bold: true, size: 19, color: AZUL })] : runs(t, { size: 19 }), spacing: { line: 252 } })],
  });
  return [new Table({
    width: { size: total, type: WidthType.DXA }, columnWidths: anchos,
    rows: [
      new TableRow({ tableHeader: true, children: encabezados.map((t, i) => celda(t, i, true)) }),
      ...filas.map(f => new TableRow({ cantSplit: true, children: f.map((t, i) => celda(t, i, false)) })),
    ],
  }), new Paragraph({ children: [], spacing: { after: 120 } })];
}
const ESP = () => new Paragraph({ children: [], spacing: { after: 80 } });

// ---------- contenido ----------
const c = [];

// Portada
c.push(
  new Paragraph({ spacing: { before: 2400, after: 200 }, children: [new TextRun({ text: 'appProduccion', font: 'Arial', size: 64, bold: true, color: VERDE })] }),
  new Paragraph({ spacing: { after: 120 }, children: [new TextRun({ text: 'Manual técnico del proyecto', size: 40, color: AZUL })] }),
  new Paragraph({ spacing: { after: 600 }, border: { bottom: { style: BorderStyle.SINGLE, size: 12, color: VERDE, space: 8 } }, children: [new TextRun({ text: 'Cómo está armada la aplicación de producción de Comofra, por qué se hizo cada parte y dónde está el código importante.', size: 24, color: GRIS })] }),
  P('**Para quién es:** para Gustavo (responsable del sistema) y para cualquier desarrollador que se sume al proyecto.'),
  P('**Cómo leerlo:** cada capítulo empieza por el **para qué** (lo que ve el usuario en planta, ventas o calidad) y después muestra el **cómo** (archivos, tablas y fragmentos de código). No hace falta leerlo de corrido: los capítulos 1 a 4 dan el mapa general y el 5 se puede consultar módulo por módulo.'),
  P('**Versión:** diciembre 2026 · último commit documentado: `278a06d` (exportaciones de Unidades y Avances para Excel y Power BI, Ventas › Stock, entrega sin exigir calidad con aviso en el Tablero y tarjetas del Tablero por arranque; antes, cambio de producto del plan, sector Administrador con permisos de administrador, Gantt sin Mezanizado, Producción móvil en Operación, proveedores y trabajo de proveedores externos en la orden, correo a quien avisó la falla, historial del equipo, documentos con vencimiento, Mis órdenes de mantenimiento y acceso por sector).'),
  P('**Producción:** https://produccion.comofrasrl.com.ar · **Repositorio:** GitHub, rama `main`.'),
);

// Índice
c.push(
  new Paragraph({ pageBreakBefore: true, children: [new TextRun({ text: 'Índice', bold: true, size: 32, color: AZUL })], spacing: { after: 200 } }),
  new TableOfContents('Índice', { hyperlink: true, headingStyleRange: '1-2' }),
  P('Si el índice aparece vacío, en Word hacé clic derecho sobre él → **Actualizar campos** → **Actualizar toda la tabla**.', { spacing: { before: 200 } }),
);

// ===== 1. Visión general =====
c.push(
  H1('1. Visión general', true),
  H2('1.1 Qué es appProduccion'),
  P('appProduccion es la aplicación web con la que Comofra sigue la fabricación de sus equipos (acoplados, tolvas, fertilizadoras, etc.) desde que se planifica un lote hasta que la unidad se entrega al cliente. Reemplaza planillas sueltas por una sola base de datos donde planta, calidad, ventas y mantenimiento ven la misma información.'),
  P('Las preguntas que responde todos los días son:'),
  B('**¿En qué etapa está cada plan y cada chasis?** (corte, plegado, montaje, pintura, calidad…)'),
  B('**¿Cuándo va a estar lista cada unidad?** (entrega estimada en días hábiles, con feriados y demoras)'),
  B('**¿Pasó los controles de calidad?** (planilla de autocontrol por familia de producto, con revisiones)'),
  B('**¿Qué unidades puede ofrecer ventas y cuándo?** (disponibilidad y asignación a clientes)'),
  B('**¿Qué máquinas necesitan mantenimiento?**'),
  H2('1.2 Quién la usa'),
  TABLA(['Usuario', 'Qué hace en la app', 'Pantallas principales'], [
    ['Planificación / producción', 'Crea planes, genera las unidades, fija fechas planificadas, carga avances', 'Planes, Avance del plan, Avance por etapa, Tablero'],
    ['Operarios / supervisores', 'Cargan avances desde el celular, escanean el QR del chasis', 'Producción móvil, Avance individual'],
    ['Calidad', 'Completa el autocontrol, registra hallazgos, mantiene las planillas', 'Calidad por chasis, Planillas y revisiones, Hallazgos'],
    ['Ventas', 'Ve disponibilidad y fechas de entrega, asigna unidades a clientes', 'Ventas / Disponibilidad'],
    ['Mantenimiento (sector Mant o Adm)', 'Configura checklists y QR, decide sobre equipos con falla, gestiona órdenes', 'Panel de mantenimiento, Configuración, Operadores'],
    ['Operadores de equipos', 'Hacen el control diario desde el celular, escanean el QR del equipo, avisan fallas', 'Control de equipos (Mis controles de hoy)'],
  ], [2300, 3700, 3026]),
  P('Qué ve cada uno depende del **sector** que tiene asignado en Club Comofra (Administrador ve todo). Sin sector, solo el grupo Operación. Ver **5.10 Acceso por sector y menú**.'),
  H2('1.3 Mapa de módulos'),
  ...IMAGEN('modulos', 1200, 330, 'Figura 1. Módulos de la aplicación. Verde: producción; ocre: cálculo de fechas y calidad; azul: datos compartidos.'),
  P('Los módulos no son independientes: todos giran alrededor de la **unidad de producción** (el chasis). Un plan genera unidades; los avances mueven la unidad por las etapas; calidad controla la unidad; ventas la asigna; y el estimador calcula su fecha de entrega a partir de todo lo anterior.'),
);

// ===== 2. Cómo está armado =====
c.push(
  H1('2. Cómo está armado el proyecto'),
  H2('2.1 Tecnologías'),
  TABLA(['Pieza', 'Qué es', 'Para qué se usa acá'], [
    ['Laravel 12', 'Framework PHP (MVC)', 'Rutas, controladores, modelos, validaciones, migraciones, pruebas'],
    ['PHP 8.3', 'Lenguaje del servidor', 'Mismo número de versión en local (XAMPP) y en el hosting'],
    ['MySQL / MariaDB', 'Base de datos', 'Tres bases: producción, cotizador y club_comofra'],
    ['Blade', 'Plantillas HTML de Laravel', 'Todas las pantallas (`resources/views`)'],
    ['Bootstrap 5 + Bootstrap Icons', 'Estilos y componentes', 'Diseño responsive, usable desde el celular'],
    ['Spatie Permission', 'Paquete de roles y permisos', 'Qué puede ver/hacer cada usuario'],
    ['PHPUnit', 'Pruebas automáticas', '`php artisan test` (ver capítulo 6)'],
  ], [2300, 2600, 4126]),
  H2('2.2 Carpetas importantes'),
  P('Laravel tiene una estructura fija. Estas son las carpetas que más se tocan en este proyecto:'),
  ...CODE(
`appProduccion/
├─ app/
│  ├─ Http/Controllers/   ← reciben el pedido, validan y arman la respuesta (26 controladores)
│  ├─ Models/             ← una clase por tabla (29 modelos: PlanProduccion, UnidadProduccion…)
│  ├─ Services/           ← reglas del negocio reutilizables (12 servicios: EstimadorEntrega…)
│  └─ Console/Commands/   ← comandos artisan (ImportarPiezas, SincronizarImagenesPiezas)
├─ database/migrations/   ← historial de cambios de estructura de tablas (48 migraciones)
├─ resources/views/       ← pantallas Blade, una carpeta por módulo (produccion, calidad, ventas…)
├─ routes/
│  ├─ web.php             ← casi todas las URLs de la app
│  ├─ mantenimiento.php   ← URLs del módulo de mantenimiento
│  ├─ piezas.php          ← URLs de Identificar pieza
│  └─ auth.php            ← login / logout
├─ tests/Feature/         ← pruebas automáticas por funcionalidad
├─ docs/                  ← especificaciones y paquetes para el hosting (docs/hosting/…)
└─ public/                ← lo único visible desde internet (index.php, logos, imágenes)`, 'Estructura resumida del repositorio'),
  OJO('La lógica importante **no** está en las vistas ni amontonada en los controladores: está en `app/Services`. Si buscás "cómo se calcula X", empezá por ahí.'),
  H2('2.3 Cómo viaja un pedido'),
  ...IMAGEN('arquitectura', 1200, 250, 'Figura 2. Recorrido de un pedido: ruta → controlador → servicio → modelos → vista.'),
  P('Ejemplo real: cuando alguien abre el **Informe del plan**, el navegador pide `/planes/1010/informe`. La ruta en `routes/web.php` dice qué método atiende esa URL:'),
  ...CODE(
`Route::get('/planes/{plan}/informe', [PlanProduccionController::class, 'informe'])
    ->name('planes.informe');

Route::put('/planes/{plan}/fechas', [PlanProduccionController::class, 'actualizarFechas'])
    ->name('planes.fechas');`, 'routes/web.php'),
  P('Laravel busca el plan 1010 en la base (eso es `{plan}`: "route model binding"), llama a `PlanProduccionController::informe()`, que usa el servicio `EstimadorEntrega` para las fechas y devuelve la vista `produccion/planes/informe.blade.php` con los datos. El `->name(...)` permite que las vistas generen la URL con `route(\'planes.informe\', $plan)` sin escribirla a mano.'),
  H2('2.4 Las tres bases de datos'),
  P('La app trabaja con una base propia y lee otras dos que ya existían en Comofra. Así no se duplican productos ni usuarios.'),
  TABLA(['Conexión (config/database.php)', 'Base', 'Qué contiene'], [
    ['`mysql` (por defecto)', 'base de producción', 'Planes, unidades, avances, calidad, ventas, plazos, calendario, mantenimiento, piezas'],
    ['`cotizador`', 'comofras_bd_cotizacion', 'Productos y familias (lo mantiene el Cotizador)'],
    ['`club_comofra`', 'club_comofra', 'Usuarios y sectores. Un usuario entra si está `activo` y tiene `company_id`'],
  ], [2700, 2300, 4026]),
  P('En los modelos se indica qué conexión usa cada uno. Por ejemplo, el usuario:'),
  ...CODE(
`class User extends Authenticatable
{
    protected $connection = 'club_comofra';   // la tabla users vive en otra base
    ...
}`, 'app/Models/User.php'),
  OJO('Por eso una consulta SQL que une unidades con productos tiene que nombrar la base completa: `comofras_bd_cotizacion.productos`. Si se olvida, phpMyAdmin dice que la tabla no existe.'),
  H2('2.5 Datos principales'),
  ...IMAGEN('datos', 1200, 330, 'Figura 3. Tablas centrales y cómo se relacionan.'),
  P('La cadena principal es **Plan → Producto del plan → Unidad**. Un plan (por ejemplo #1010) puede tener varios productos, y cada producto tiene N unidades; cada unidad es un chasis físico con número propio. Los avances se guardan en la misma tabla `avances_produccion`: si `unidad_produccion_id` está vacío, el avance es del plan entero; si tiene valor, es de ese chasis.'),
);

// ===== 3. Entorno local y hosting =====
c.push(
  H1('3. Entorno local y hosting'),
  H2('3.1 Trabajar en la PC (local)'),
  P('El proyecto vive en `C:\\xampp83\\htdocs\\appProduccion`. Se usa el PHP 8.3 de XAMPP porque es la misma versión que el hosting.'),
  ...CODE(
`# Levantar el servidor de desarrollo (http://127.0.0.1:8000)
C:\\xampp83\\php\\php.exe artisan serve

# Correr las pruebas automáticas
C:\\xampp83\\php\\php.exe artisan test

# Aplicar migraciones nuevas a la base local
C:\\xampp83\\php\\php.exe artisan migrate`, 'Comandos de todos los días (PowerShell)'),
  OJO([
    'En la PC hay dos PHP: el de XAMPP (8.3) y el de Herd (8.4, es el que responde al escribir solo `php`). Para no confundirse, usar la ruta completa de XAMPP.',
    'Si `php artisan serve` falla con "Failed to listen … (reason: ?)", la causa era `variables_order="EGPCS"` en el php.ini de Herd: con esa opción Windows pierde la variable `SystemRoot` y no puede abrir el puerto. Se cambió a `"GPCS"` (hay copia en `php.ini.bak`).',
  ]),
  P('La base local `comofras_appprod_verif` está vacía (sin unidades). Para reproducir un problema de producción se piden consultas SQL al usuario o capturas; las pruebas automáticas crean sus propios datos en memoria.'),
  H2('3.2 Subir cambios al hosting (cPanel)'),
  P('El hosting es cPanel **sin terminal**: no se puede correr `composer`, `artisan migrate` ni `git pull` allá. Por eso cada cambio se entrega como un **paquete** en `docs/hosting/<nombre>/`:'),
  TABLA(['Archivo', 'Qué es'], [
    ['`LEEME-HOSTING.txt`', 'Paso a paso en castellano: qué subir, dónde extraer y cómo probar'],
    ['`archivos-codigo.zip`', 'Solo los archivos modificados, con su ruta relativa al proyecto'],
    ['`01-....sql` (opcional)', 'Cambios de tablas para correr en phpMyAdmin, numerados en orden'],
    ['`autoload-composer.zip` (opcional)', 'Solo si hay clases PHP nuevas (ver 3.3)'],
    ['`.gitignore` con `*.zip`', 'Los ZIP no se suben a GitHub (se regeneran desde el código)'],
  ], [3200, 5826]),
  P('Los ZIP se arman con .NET y no con `Compress-Archive`, porque este último guarda las rutas con barra invertida (`app\\Http\\...`) y el administrador de archivos de cPanel crea archivos con ese nombre literal en vez de carpetas:'),
  ...CODE(
`Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [IO.Compression.ZipFile]::Open("$paquete\\archivos-codigo.zip", 'Create')
foreach ($rel in $archivos) {                       # rutas relativas al proyecto
    $entrada = $rel.Replace('\\', '/')   # cPanel necesita barras normales
    [IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
        $zip, "$proyecto\\$rel", $entrada) | Out-Null
}
$zip.Dispose()`, 'Armado del ZIP (PowerShell)'),
  OJO(['El motor por defecto de MySQL en el hosting es **MyISAM**: todo `CREATE TABLE` de los SQL del hosting debe terminar en `ENGINE=InnoDB`, si no se pierden transacciones y claves foráneas. Antes de entregar un SQL se prueba en una base temporal local con `default_storage_engine=MyISAM`.', 'Las migraciones que se aplican a mano también se anotan en la tabla `migrations` con un `INSERT … WHERE NOT EXISTS`, para que un `artisan migrate` futuro no intente repetirlas.']),
  OJO(['**El ZIP se extrae tal cual, en la carpeta raíz de la aplicación, sin renombrar ni mover archivos.** El 30/12/2026, en el hosting, `AvanceProduccionController.php` quedó con el contenido de `TableroProduccionController` y toda pantalla de avances dio error 500. En `storage/logs/laravel.log` decía «Cannot declare class TableroProduccionController, because the name is already in use». Se arregló volviendo a subir los dos controladores correctos.', 'Ante un error 500 en el hosting, lo primero es leer las últimas líneas de `storage/logs/laravel.log` (cPanel › Administrador de archivos).', 'El `.env` del hosting debe tener `APP_ENV=production` y `APP_DEBUG=false`: con debug activo, un error muestra en pantalla rutas, consultas y datos internos. El 30/12/2026 el log mostraba `local.ERROR`, señal de `APP_ENV=local`.']),
  H2('3.3 Regla del autoload (clases nuevas)'),
  P('Composer guarda un mapa "nombre de clase → archivo" en `vendor/composer`. En local se regenera solo, pero en el hosting no. Si un paquete agrega una clase nueva (por ejemplo `AvancePorEtapaController`) y no se actualiza ese mapa, la página da **error 500: Class not found**.'),
  ...CODE(
`# En local, con PHP 8.3:
C:\\xampp83\\php\\php.exe C:\\ProgramData\\ComposerSetup\\bin\\composer.phar dump-autoload -o

# Luego se empaquetan vendor/autoload.php y vendor/composer/* en autoload-composer.zip`, 'Regenerar el autoload'),
  P('Solo hace falta cuando hay **clases nuevas**. Modificar una clase existente, una vista o una ruta no lo requiere.'),
  OJO('Nunca se suben ni se tocan los archivos `.env` (local ni del hosting): tienen contraseñas. Los valores nuevos se documentan en `.env.example`. En el hosting conviene tener `APP_DEBUG=false`.'),
);

// ===== 4. Conceptos del negocio =====
c.push(
  H1('4. Conceptos del negocio en el código'),
  H2('4.1 Plan, producto del plan y unidad'),
  TABLA(['Concepto en planta', 'Modelo / tabla', 'Detalle'], [
    ['Plan de producción (#1010)', '`PlanProduccion` / `planes_produccion`', 'Número, estado, fecha planificada de inicio y de finalización'],
    ['Producto dentro del plan', '`PlanProducto` / `plan_productos`', 'Qué producto y cuántas unidades. El servicio `GenerarUnidadesPlan` crea las unidades'],
    ['Unidad / chasis', '`UnidadProduccion` / `unidades_produccion`', 'Número de chasis, cliente, estado (en curso, entregada, cancelada), revisión de calidad'],
    ['Avance', '`AvanceProduccion` / `avances_produccion`', 'Etapa, estado (pendiente, en_proceso, completada), fechas planificadas y reales'],
    ['Etapa', '`EtapaProduccion` / `etapas_produccion`', 'Código, nombre, orden y alcance (plan o unidad)'],
  ], [2400, 3100, 3526]),
  H2('4.2 Etapas del plan y etapas del chasis'),
  ...IMAGEN('etapas', 1200, 215, 'Figura 4. Las primeras etapas se avanzan por plan; desde Armado se avanzan chasis por chasis.'),
  P('Las etapas tienen un **alcance**. Las de alcance *plan* (Planificado, Lanzado, Corte, Plegado, Mecanizado, Agropartes, Línea de montaje, Prepintura) se cargan una vez para todo el lote, porque en esos sectores se trabaja el lote completo. Desde **Armado** cada chasis avanza por su cuenta (Escoriado, Lavado, Sellado, Fondo, Pintura, Montaje final, Terminado, OK Calidad, Entregado).'),
  P('El orden y las dependencias de las etapas de plan están en un solo lugar:'),
  ...CODE(
`class SectoresProduccion {
    public const CODIGOS = ['CORTE','PLEGADO','MEZANIZADO',
                            'AGROPARTES','LINEA_MONTAJE','PREPINTURA'];

    // Qué etapas tienen que estar terminadas antes de cada una
    private const PREVIAS = [
        'PLANIFICADO' => [],            'LANZADO'       => ['PLANIFICADO'],
        'CORTE'       => [],            'PLEGADO'       => ['CORTE'],
        'MEZANIZADO'  => [],            'AGROPARTES'    => ['PLEGADO'],
        'LINEA_MONTAJE' => ['MEZANIZADO','AGROPARTES'],
        'PREPINTURA'    => ['LINEA_MONTAJE'],
    ];
    ...
}`, 'app/Services/SectoresProduccion.php'),
  P('Un detalle: **Armado** puede heredarse de Línea de montaje. Si el plan terminó Línea de montaje y el chasis todavía no tiene avances propios, se considera que está en Armado. Esa lógica está en `AvancesUnidad::efectivos()`, que devuelve los avances "efectivos" de una unidad mezclando los del plan y los propios.'),
  H2('4.3 Plazos, calendario y demoras'),
  P('Para estimar entregas hay tres tablas de configuración, todas editables desde el menú ABM:'),
  B('**`producto_plazos_entrega`**: para cada producto y etapa, cuántos **días hábiles faltan para entregar** cuando la unidad está en esa etapa (`dias_habiles`), si se calcula siempre desde hoy (`desde_hoy`) y cuántas unidades equivalentes (UE) aporta.'),
  B('**`calendario_no_laboral`**: feriados, vacaciones y cierres. Se descuentan igual que sábados y domingos.'),
  B('**`demoras_produccion`**: demoras abiertas del plan o de un chasis, en días hábiles; se suman a la fecha estimada hasta que se marcan resueltas.'),
  P('**UE (unidades equivalentes):** sirve para medir la carga de cada etapa en el mes. Un producto grande puede valer 1,5 UE y uno chico 0,5. El tablero suma las UE de cada etapa y, al desplegarlo, muestra qué plan o chasis aporta cada parte.'),
);

// ===== 5. Módulos =====
c.push(
  H1('5. Módulos, uno por uno'),
  P('Cada módulo se describe con el mismo esquema: para qué sirve, qué archivos lo componen y el código clave con su explicación.'),

  H2('5.1 Entrega estimada (EstimadorEntrega)'),
  ...PARAQUE('Ventas y producción necesitan saber **cuándo va a estar lista cada unidad**. La fecha aparece en Ventas, en el tablero ("entregas en riesgo") y en el informe del plan, con una explicación línea por línea de cómo se calculó, para que cualquiera pueda verificarla.'),
  P('**Archivo:** `app/Services/EstimadorEntrega.php`. **Pruebas:** `tests/Feature/EstimadorCronogramaTest.php`.'),
  H3('Días hábiles'),
  P('Todo se cuenta en días hábiles. Un día es hábil si no es sábado ni domingo y no cae en un período del calendario no laboral:'),
  ...CODE(
`public function habil(CarbonImmutable $fecha): bool {
    return !$fecha->isWeekend()
        && !$this->cierres->contains(fn($r) => $r->desde <= $fecha->toDateString()
                                             && $r->hasta >= $fecha->toDateString());
}

public function sumarHabiles($fecha, int $dias): CarbonImmutable {
    $f = CarbonImmutable::parse($fecha, self::ZONA)->startOfDay();
    for ($i = 0; $dias > 0 || !$this->habil($f); $i++) {
        $f = $f->addDay();
        if ($this->habil($f) && $dias > 0) $dias--;
    }
    return $f;   // el día de referencia NO cuenta como primer día
}`, 'EstimadorEntrega.php — cálculo de días hábiles'),
  H3('Las tres formas de calcular'),
  TABLA(['Situación de la unidad', 'Cómo se calcula', 'Ejemplo de explicación'], [
    ['OK Calidad completada', 'Entrega inmediata (hoy), salvo demoras abiertas', '"OK Calidad completada: entrega inmediata."'],
    ['Todavía en etapas del plan (sin avances propios)', '**Cronograma del plan**: fin planificado de la última etapa con fecha + días hábiles de esa etapa + atraso real', '"Cronograma del plan: Prepintura planificada hasta 22/03/2027."'],
    ['Ya avanza por chasis, o la etapa tiene "Calcular siempre desde hoy"', 'Fecha real de la etapa actual (o hoy) + días hábiles de la tabla de plazos', '"Modo desde hoy: 26/12/2026 + 8 días hábiles."'],
  ], [2500, 3600, 2926]),
  P('En los tres casos la **finalización planificada del plan** actúa como piso: la estimación nunca es anterior a esa fecha. Y si la fecha calculada ya pasó, se recalcula desde hoy sin tocar lo planificado.'),
  H3('El cronograma del plan'),
  P('Antes, mientras el lote estaba en etapas de plan, se tomaba la etapa del último avance cargado (muchas veces *Planificado*) y se le sumaban sus días. Eso daba fechas demasiado lejanas. Ahora se usa el cronograma planificado del plan:'),
  ...CODE(
`private function cronograma($plan, $productoId, CarbonImmutable $hoy): ?array {
    $orden   = array_merge(['PLANIFICADO','LANZADO'], SectoresProduccion::CODIGOS);
    $avances = $plan->avances->filter(fn($a) => !$a->unidad_produccion_id
                                   && $a->etapa?->alcance === 'plan');

    // 1) Última etapa del plan que tiene fecha planificada (normalmente Prepintura)
    $ultima = $avances->filter(fn($a) => $a->fecha_fin_planificada
                                       || $a->fecha_inicio_planificada)
        ->sortByDesc(fn($a) => array_search($a->etapa->codigo, $orden, true))
        ->first();
    // sus días hábiles en la tabla de plazos
    $regla  = $this->plazos->get($productoId.':'.$ultima->etapa_id);

    // 2) Mayor atraso real: etapas terminadas tarde, o en proceso con el fin vencido.
    //    Las pendientes NO cuentan (Planificado a veces no se marca nunca).
    foreach ($avances as $a) {
        $real = $terminada ? $a->fecha_fin
              : ($a->estado === 'en_proceso' && $planificada < $hoy ? $hoy : null);
        if ($real) $atraso = max($atraso,
                                  $this->habilesEntre($planificada, $real));
    }
    return ['etapa' => $ultima->etapa, 'fin' => $ultima->fecha_fin_planificada,
            'dias' => (int) $regla->dias_habiles, 'atraso' => $atraso];
}

// En calcular():  fecha = fin planificado + días de esa etapa + atraso`, 'EstimadorEntrega.php — cronograma() (resumido)'),
  ...IMAGEN('cronograma', 1200, 300, 'Figura 5. Ejemplo del plan #1010: antes y después del cambio.'),
  H3('Ejemplo numérico: plan #1010'),
  TABLA(['Dato', 'Valor'], [
    ['Prepintura planificada hasta', 'lunes 22/03/2027'],
    ['Plazo configurado para Prepintura', '5 días hábiles'],
    ['Atraso real', '0 (ninguna etapa terminó tarde)'],
    ['Resultado', '22/03 + 5 hábiles = **lunes 29/03/2027**'],
    ['Cálculo anterior (para comparar)', '15/02 (Planificado) + 35 días = 05/04/2027'],
  ], [4200, 4826]),
  OJO('Los feriados de marzo de 2027 (24, 25 y 26/03) todavía no están cargados en el calendario no laboral. Cuando se carguen, la fecha se correrá sola.'),

  H2('5.2 Avances de producción'),
  ...PARAQUE('Cargar los avances tiene que ser **rápido**: si cuesta, la gente deja de cargar y los datos dejan de servir. Por eso hay tres formas de cargar, según la situación.'),
  TABLA(['Pantalla', 'Cuándo se usa', 'Archivos'], [
    ['Avance del plan', 'Etapas de plan (Corte… Prepintura) para todo el lote', '`AvanceProduccionController`, vistas en `produccion/planes/avances`'],
    ['Avance individual / Producción móvil', 'Un chasis, varias etapas. Desde el celular, entrando por el QR', '`FechasRealesUnidad`, `fechas-reales.blade.php`, `UnidadQrController`'],
    ['Avance por etapa', 'Una etapa, muchos chasis a la vez (ej.: "hoy se lavaron 6")', '`AvancePorEtapaController`, `produccion/avance-etapa/index.blade.php`'],
  ], [2400, 3300, 3326]),
  H3('El corazón: FechasRealesUnidad::guardar'),
  P('Todas las cargas por chasis terminan en el mismo servicio, para que las reglas se apliquen siempre igual: no se puede terminar una etapa si la anterior no terminó, el fin no puede ser anterior al inicio, no se puede marcar OK Calidad con controles pendientes, y no se pueden poner fechas futuras. Además usa una **versión** (un hash de las fechas actuales): si dos personas editan el mismo chasis a la vez, la segunda recibe un aviso en vez de pisar los datos de la primera.'),
  H3('Fecha de todas las etapas'),
  P('En el avance individual, el recuadro "Fecha de todas las etapas" (Inicio, Fin, Hasta qué etapa, botón *Mismo día*) completa de una vez los campos vacíos de las etapas no terminadas, salvo OK Calidad. Es JavaScript en la vista; no cambia nada en el servidor hasta que se guarda. Cada fila tiene un botón *Deshacer*.'),
  H3('Avance por etapa'),
  P('La pantalla lista los chasis en dos grupos: **listos** (la etapa anterior está completa) y **bloqueados** (muestra qué etapa falta). Se eligen los chasis, la fecha y se guarda. Lo importante es que guarda todo o nada:'),
  ...CODE(
`$resultado = DB::transaction(function () use ($unidades, $etapa, $etapas, $datos) {
    foreach ($unidades as $unidad) {
        // si el chasis ya tenía inicio cargado, se respeta
        $inicio = $inicioPrevio ?: ($datos['fecha_inicio'] ?? null);
        $fin    = $datos['fecha_fin'] ?? null;
        try {
            // mismas reglas que el avance individual
            FechasRealesUnidad::guardar($unidad, [
                'version_fechas' => FechasRealesUnidad::pantalla($unidad)['versionFechas'],
                'motivo_fechas'  => 'Carga por etapa en grupo',
                'fechas'         => [$etapa->id => ['fecha_inicio' => $inicio,
                                                    'fecha_fin'    => $fin]],
            ]);
        } catch (ValidationException $e) {
            // Se aclara qué chasis falló; la transacción revierte todos los anteriores
            throw ValidationException::withMessages(
                ['unidades' => $nombre.': '.$primerError]);
        }
    }
});`, 'AvancePorEtapaController::guardar (resumido)'),
  P('**Por qué una transacción:** si de 6 chasis el cuarto tiene un error, no queda la mitad cargada. El usuario corrige y vuelve a guardar los 6.'),

  H2('5.3 Calidad documental'),
  ...PARAQUE('Cada familia de producto (Fertilizante, Tolva, etc.) tiene una **planilla de autocontrol** con códigos tipo R.07.00.76. La planilla cambia con el tiempo (revisiones), pero un chasis ya controlado tiene que conservar la versión con la que se controló: es un registro de calidad.'),
  TABLA(['Tabla', 'Qué guarda'], [
    ['`calidad_documentos`', 'La planilla de cada familia (código y nombre)'],
    ['`calidad_revisiones`', 'Versiones de la planilla: borrador → vigente → obsoleta. Solo una vigente por familia'],
    ['`unidad_controles_calidad`', 'Un renglón por control y chasis: resultado, valor, observaciones, evidencia, fecha. Copia la definición del control en `definicion` (JSON)'],
    ['`calidad_respuestas_historial`', 'Quién cambió qué y por qué (auditoría)'],
  ], [3200, 5826]),
  P('Cuando un chasis empieza el control, se **fija** la revisión vigente (`calidad_revision_id` y `calidad_fijada_at`). Desde ese momento, aunque la planilla cambie, ese chasis sigue con la suya.'),
  H3('Completar con la revisión vigente'),
  P('**El problema (chasis 20465, plan #1009):** tenía 2 controles cargados con una revisión vieja. Después se publicó R.07.00.76 y la pantalla ofrecía aplicarla, pero el sistema la rechazaba ("ya hay controles registrados") para no perder esos 2 registros. Resultado: el chasis no podía completar su planilla.'),
  P('**La solución:** un botón que pasa el chasis a la revisión vigente **sin tocar lo ya registrado**:'),
  ...CODE(
`public static function registrado($row): bool {
    return $row->resultado !== 'pendiente' || $row->valor
        || $row->observaciones || $row->evidencia_path || $row->fecha_control;
}

public static function completarConVigente(UnidadProduccion $unidad): array {
  return DB::transaction(function () use ($unidad) {
    $u = UnidadProduccion::whereKey($unidad->id)->lockForUpdate()->firstOrFail();
    ...
    foreach ($rows as $row) {
        $item = $items->get($row->control_calidad_id);
        if (self::registrado($row)) {      // 1) lo cargado no se toca
            $n['conservados']++;
        } elseif ($item) {                 // 2) pendiente → definición nueva
            $row->update([...$item]); $n['actualizados']++;
        } else {                           // 3) pendiente que ya no existe
            $row->delete(); $n['quitados']++;
        }
    }
    // 4) se agregan los controles nuevos de la revisión vigente
    // 5) se fija la revisión y se registra en el historial
    return $n;   // "87 controles agregados, 2 registrados conservados"
  });
}`, 'app/Services/CalidadDocumental.php (resumido)'),
  P('El `lockForUpdate()` bloquea el chasis mientras dura la operación, así dos personas no pueden hacerlo al mismo tiempo. No se puede usar en unidades entregadas o canceladas.'),

  H2('5.4 Tablero'),
  ...PARAQUE('Es la pantalla de inicio (`dashboard`). Muestra de un vistazo los planes por etapa, las entregas en riesgo, el Gantt por sector y, al final y plegadas, las unidades equivalentes del mes.'),
  P('**Archivos:** `TableroProduccionController`, `resources/views/dashboard.blade.php`, `resources/views/tablero/etapas.blade.php`.'),
  B('**Planes por etapa:** al filtrar por una etapa de chasis aparece el botón *Avanzar por etapa: X*, que abre Avance por etapa ya filtrado.'),
  B('**Gantt por sector:** barras planificadas contra reales; las explicaciones se movieron debajo del gráfico. Desde el 30/12/2026 **no muestra el sector Mezanizado** (pedido de Producción): `TableroProduccionController` lo saca de `$sectoresGantt` con `array_diff(SectoresProduccion::CODIGOS, [\'MEZANIZADO\'])`. Sus avances se siguen cargando y aparecen en las tarjetas del Tablero, en Avance por etapa y en cada plan.'),
  B('**Tarjetas por etapa (31/12/2026):** cada etapa lista sus planes ordenados por **arranque** (la primera `fecha_inicio` real de cualquier avance del plan o de sus unidades): primero los que empezaron, por fecha, con «desde dd/mm»; al final los que no empezaron, por número, con «sin empezar». Se muestran 4 y «y N más…». La etiqueta verde es «con venta / unidades» de ese plan en esa etapa (venta = asignación reservada o asignada de una venta no anulada). En el controlador, `$conteos[$nombre][$plan->id]` acumula `unidades`, `asignadas` y `reservadas`, y `$ordenarPlanes` arma el orden.'),
  B('**Controles de calidad pendientes en unidades entregadas:** `<details class="alert alert-danger">` plegado arriba del Tablero. `$calidadPendienteEntregadas` toma las unidades con fila en `entregas_unidad` (no el historial importado), no canceladas, a las que les falta OK Calidad completada o algún control obligatorio aprobado / no aplica. Cada fila tiene el botón «Cargar calidad».'),
  B('**UE por etapa:** un bloque `<details>` plegado. Cada barra muestra qué plan o chasis aporta UE (`sumarUe()` guarda un `detalle` con claves `plan:id` o `unidad:id`).'),

  H3('Entrega sin exigir calidad (regla provisoria)'),
  ...PARAQUE('Mientras no esté definido quién carga los controles de calidad, el avance de los implementos no se puede frenar por eso. Se entrega con la producción completa y la venta confirmada, y el Tablero le avisa a Calidad qué le falta, para que en una auditoría esté todo completo.'),
  P('**Archivos:** `EntregaUnidadController` (constante `EXIGE_CALIDAD = false`), `planificacion/entrega.blade.php`, `UnidadControlCalidadController::cerrarOkCalidad()`.'),
  B('Con `EXIGE_CALIDAD` en `false`, `etapasPrevias()` no incluye OK Calidad y no se controlan los obligatorios de `CalidadDocumental`. Siguen exigidos: las etapas de producción anteriores completas y una venta **confirmada** con la unidad reservada o asignada.'),
  B('La pantalla de entrega muestra un aviso azul «Calidad pendiente» y deja entregar.'),
  B('Calidad puede cargar controles en una unidad **entregada** (solo se bloquean canceladas y planes anulados). Al quedar todos los obligatorios aprobados, `cerrarOkCalidad()` cierra OK Calidad sin cambiar el estado `entregada`.'),
  OJO('Para volver a exigir la calidad antes de entregar alcanza con poner `EXIGE_CALIDAD = true`: vuelven las validaciones y desaparece el aviso azul.'),

  H2('5.5 Ventas'),
  ...PARAQUE('Ventas necesita ver qué unidades hay, de qué plan son y **cuándo estarán listas**, para comprometer fechas con los clientes sin preguntar a planta.'),
  P('**Archivos:** controlador de ventas, `resources/views/ventas/index.blade.php`, servicio `ColorVenta`, modelos `Venta`, `VentaAsignacion`, `VentaDetalle`, `VentaHistorial`.'),
  P('Las unidades se ordenan por fecha estimada de entrega (la más próxima primero); las que no tienen fecha van al final. Junto al chasis se muestra el número de plan:'),
  ...CODE(
`@foreach ($unidadesProducto->sortBy(fn ($u) => sprintf('%s-%010d-%s',
        $u->estimacion_entrega['fecha'] ?? '9999-12-31',   // sin fecha → al final
        $u->planProducto?->plan?->numero ?? 0,             // luego por plan
        $u->chasis), SORT_NATURAL) as $unidad)`, 'ventas/index.blade.php — orden por entrega'),

  H3('Stock disponible para la venta'),
  ...PARAQUE('Ventas necesitaba la tabla dinámica «Stock_Planificado» del Excel dentro de la app: qué hay sin vender, de qué familia y producto, y en qué semana va a estar disponible.'),
  P('**Archivos:** `VentaController::stock()`, ruta `ventas.stock` (`/ventas/stock`, declarada antes de `/ventas/{venta}`), vistas `ventas/stock.blade.php` y `ventas/stock-fila.blade.php`. Menú › Ventas › Stock.'),
  B('**Disponible:** unidad no entregada ni cancelada, sin `cliente_id`, de un plan no anulado y sin asignación reservada o asignada de una venta que no esté anulada.'),
  B('**Ubicación:** `EstimadorEntrega::calcular()` por unidad. Columna «Disponible ya» si es inmediata (OK Calidad y sin demoras), «Sin fecha» si no hay plazo, «Más adelante» si cae después del período, o su semana (`Y-m-semana`, con `PlanificacionSemanal::semana()`, igual que NUM.DE.SEMANA(;2) de Excel).'),
  B('**Columnas:** `PlanificacionSemanal::agrupar()` arma meses y semanas del período; después se quitan las semanas sin unidades y los meses que quedan vacíos. Por semana o por mes se alterna en el navegador sin recargar.'),
  B('**Filas:** familia › producto › plan, ordenadas en forma natural; el título de cada número lista los chasis.'),

  H2('5.6 Informe del plan y edición de fechas'),
  ...PARAQUE('Un informe **imprimible** (o guardable como PDF) con todo el plan: datos generales, cronograma planificado contra real con su desvío, resumen por unidad (entrega estimada, cliente, calidad) y el proceso detallado de cada chasis.'),
  P('**Archivos:** `PlanProduccionController::informe()` y `actualizarFechas()`, vista `produccion/planes/informe.blade.php` (página independiente con CSS para A4). Se abre con el botón *Informe del plan* en la pantalla de unidades del plan; `?detalle=1` agrega el detalle por chasis.'),
  P('Para las etapas del chasis el informe calcula una fecha **prevista**: fin de Prepintura + (días de Prepintura − días restantes de la etapa). OK Calidad cuenta como 0 días.'),
  H3('Editar las fechas del plan'),
  P('En la misma pantalla de unidades se pueden cambiar las fechas planificadas del plan. Si se tilda *Correr etapas* (viene marcado), las etapas del plan que todavía no empezaron se corren la misma cantidad de días hábiles, hacia adelante o hacia atrás:'),
  ...CODE(
`private function moverHabiles(EstimadorEntrega $calendario, string $fecha, int $dias): string
{
    $f = CarbonImmutable::parse($fecha);
    $paso = $dias >= 0 ? 1 : -1;                  // adelante o atrás
    for ($restantes = abs($dias); $restantes > 0; ) {
        $f = $f->addDays($paso);
        if ($calendario->habil($f)) $restantes--;   // mismo calendario que la estimación
    }
    return $f->toDateString();
}`, 'PlanProduccionController.php'),

  H3('Cambiar el producto de un plan'),
  ...PARAQUE('A veces un plan cambia de producto antes de empezar (el cliente pidió otro modelo). En lugar de anular y rehacer el plan, se corrige la línea dejando constancia de quién, cuándo y por qué, como pide la ISO 9001 para los cambios en la planificación (punto 8.5.6).'),
  P('**Dónde:** pantalla de unidades del plan › botón *Cambiar producto* (debajo de los datos del producto). **Archivos:** `PlanProduccionController::cambiarProducto()`, ruta `planes.productos.cambiar` (PUT), vista `produccion/planes/unidades.blade.php`, tabla `plan_producto_cambios`.'),
  B('Se elige el producto nuevo (solo activos y que no estén ya en el plan) y el **motivo**, obligatorio. Se mantienen la cantidad, las observaciones y las fechas.'),
  B('**No se permite** si esa línea ya tiene unidades generadas (los chasis pueden tener ventas, calidad y avances), si el plan está anulado, o si el producto es el mismo, está inactivo o ya está en el plan. Todo se controla dentro de una transacción con `lockForUpdate`.'),
  B('`plan_producto_cambios` guarda el producto anterior y el nuevo (id y «código · nombre», para que se lean aunque el producto cambie después), el motivo, el usuario y la fecha. La pantalla lista los cambios de esa línea.'),
  OJO('Las fechas de las etapas en Avances del plan **no se recalculan** al cambiar el producto: hay que revisarlas a mano.'),

  H2('5.7 Identificar pieza'),
  ...PARAQUE('En planta, un operario encuentra una pieza y no sabe qué código es ni a qué producto pertenece. La idea es sacarle una foto y que la app sugiera el código.'),
  P('**Estado:** Fase 1 terminada (commit `ef834dd`): catálogo de piezas, importador desde Excel, sincronización de imágenes y pantalla con botón de cámara. **Fases 2 a 5 pendientes:** el reconocimiento por foto usará la API de Claude (Anthropic). Requiere que la clave `ANTHROPIC_API_KEY` se cargue en el `.env` **por el responsable**; nunca se pega en chats ni se sube a Git.'),
  P('**Archivos:** `routes/piezas.php`, `PiezaIdentificacionController`, modelos `Pieza`, `PiezaDestino`, `PiezaIdentificacion`, comandos `ImportarPiezas` y `SincronizarImagenesPiezas`. Especificación completa: `docs/identificar-piezas-por-foto.md`. Las imágenes del catálogo no se suben a Git.'),
  ...CODE(
`Route::middleware('auth')->prefix('piezas')->name('piezas.')->group(function () {
    Route::get('/identificar', [P::class, 'index'])->name('identificar');
    Route::get('/referencia/{cod}', [P::class, 'referencia'])
        ->where('cod', '[0-9]{1,30}')->name('referencia');
});`, 'routes/piezas.php'),

  H2('5.8 Mantenimiento (ISO 9001)'),
  ...PARAQUE([
    'Que el mantenimiento **se llene de verdad**: el operador hace el control del equipo antes de usarlo, desde el celular y al pie de la máquina; si algo está mal, Mantenimiento se entera en el momento y un responsable decide si el equipo se puede usar. Todo queda firmado y con historial, como pide ISO 9001 (7.1.3 Infraestructura y 7.5 Información documentada).',
    'El proyecto completo tiene 4 fases. La fase 1 (control diario, operadores habilitados, configuración con revisiones) está instalada en Producción; además se adelantaron de las fases siguientes el **QR por equipo** y el **tablero de alertas**. De la fase 2 ya están hechos la **orden de trabajo completa**, **Mis tareas** y **Datos faltantes**; falta la habilitación de operadores por tipo de máquina. De la fase 3 está el **cronograma mensual** (falta repuestos y stock) y de la fase 4, los **indicadores** (falta la ayuda dentro de la app).',
  ]),
  P('**Archivos:** `routes/mantenimiento.php`; controladores `MantenimientoController` (panel, máquinas, órdenes, alertas), `MantenimientoControlController` (controles, celular, QR, avisos, corrección, informe), `MantenimientoConfigController` (tipos, checklists, puntos, revisiones y datos faltantes); `MantenimientoController` también tiene `cronograma`, `tareaMover` e `indicadores`, `MantenimientoOperadorController`; trait `Concerns/AccesoMantenimiento`; servicios `ChecklistMantenimiento` y `EstadoMantenimiento`; vistas en `resources/views/mantenimiento` (el celular usa el layout propio `layouts/movil.blade.php`).'),
  H3('Modelo de datos'),
  TABLA(['Tabla', 'Qué guarda'], [
    ['`mantenimiento_maquinas`', 'Máquinas: tipo, criticidad, horómetro, estado, bloqueo (frenada / en reparación) y token del QR'],
    ['`mantenimiento_tipos_maquina`, `mantenimiento_tipos_registro`', 'Tipos configurables: qué equipo, y qué clase de registro (legal, quién completa, periodicidad, exigencias)'],
    ['`mantenimiento_checklists`, `mantenimiento_checklist_revisiones`', 'Checklist asignado a máquina o tipo; cada revisión (borrador / vigente / obsoleta) guarda sus puntos en JSON'],
    ['`mantenimiento_ejecuciones`, `mantenimiento_ejecucion_respuestas`', 'Cada control (borrador, completa, anulada), con la revisión usada, la firma y `corrige_id` si es una corrección'],
    ['`mantenimiento_decisiones`', 'Decisiones del supervisor sobre el uso del equipo, con motivo'],
    ['`mantenimiento_ordenes`, `mantenimiento_movimientos`, `mantenimiento_fotos`', 'Órdenes de trabajo (hallazgos), con tipo, parada, causa y solución; su historial y fotos'],
    ['`mantenimiento_orden_repuestos`', 'Repuestos usados en cada orden; los quitados quedan marcados con motivo, no se borran'],
    ['`mantenimiento_operadores`', 'Habilitación y vencimientos de cada operador'],
    ['`mantenimiento_historial`', 'Quién cambió qué y cuándo (auditoría)'],
  ], [3800, 5226]),
  P('El módulo usa **query builder** (no modelos Eloquent) y una columna `version` en las filas editables: si dos personas guardan a la vez, la segunda recibe un aviso en vez de pisar el cambio. Las operaciones críticas usan `DB::transaction` con `lockForUpdate()`.'),
  H3('Quién puede configurar y decidir'),
  P('Supervisor es quien tiene en Club Comofra el sector **Mantenimiento** (código Mant) o **Administrador** (código Adm), además de los roles de administrador del sistema:'),
  ...CODE(
`protected function puedeEditar(Request $q): bool
{
    if ($q->user()->administraAvancesGlobales()) return true;   // admin_sitio / admin_empresa
    return $q->user()->sectors->contains(fn ($s) => $s->active && $s->pivot->active
        && $s->company_id == $q->user()->company_id
        && (in_array(Str::slug($s->code ?? ''), ['mant', 'mantenimiento', 'adm', 'administrador'])
            || in_array(Str::slug($s->name), ['mantenimiento', 'administrador'], true)));
}`, 'app/Http/Controllers/Concerns/AccesoMantenimiento.php (resumido)'),
  H3('Checklists, puntos y revisiones'),
  P('Los puntos de control se editan como en Calidad: una lista y una página por punto (`config.puntos.*`). El primer cambio sobre una revisión vigente crea solo una **copia de trabajo** en borrador; se publica con motivo y la anterior pasa a obsoleta. Cada control guarda la revisión exacta que usó. Un campo oculto `base` = "id de revisión-versión" detecta si otro usuario cambió la revisión mientras se editaba.'),
  ...IMAGEN('mant-puntos', 1090, 800, 'Figura 7. Lista de puntos de control de un checklist (datos de prueba).', 520),
  P('Cada punto Bien/Mal puede tener **fallas frecuentes**, que el operador toca cuando marca Mal. Se limpian así:'),
  ...CODE(
`public static function normalizarFallas($fallas): array
{
    $lista = is_array($fallas) ? $fallas : preg_split('/\\r\\n|\\r|\\n/', (string) $fallas);
    $salida = [];
    foreach ($lista as $f) {
        $f = Str::limit(trim(preg_replace('/\\s+/u', ' ', (string) $f)), 60, '');
        if ($f === '' || Str::lower($f) === 'otro') continue;     // "Otro" lo agrega la pantalla
        if (!in_array(Str::lower($f), array_map([Str::class, 'lower'], $salida), true)) $salida[] = $f;
    }
    return array_slice($salida, 0, 12);                          // hasta 12, de 60 letras
}`, 'app/Services/ChecklistMantenimiento.php'),
  H3('El control desde el celular'),
  P('El operador ve **Mis controles de hoy** (una tarjeta por equipo: Pendiente, A medias, Hecho o No usar) y hace el control **un punto por pantalla** con botones Bien / Mal. Supervisor y administrador siguen con el formulario de PC.'),
  ...IMAGENES2('mant-celular-inicio', 'mant-celular-mal', 540, 1170, 'Figura 8. Celular a 360 px: Mis controles de hoy y un punto marcado Mal con sus fallas frecuentes (datos de prueba).'),
  P('La vista `controles/movil.blade.php` es una pequeña aplicación en JavaScript, sin Vite ni librerías:'),
  B('**Autoguardado:** cada respuesta se guarda en `localStorage` (clave `mantCtl:{usuario}:{máquina}:{checklist}`) y se sincroniza con el servidor por `fetch` como borrador.'),
  B('**Fotos sin señal:** se achican con canvas a 1600 px en JPEG y se guardan en IndexedDB (`mantenimiento-controles`/`fotos`) hasta poder subirlas.'),
  B('**Sesión:** si el servidor responde 419 pide un token nuevo a `/mantenimiento/controles/token` y reintenta; con 401 muestra "sesión cerrada". Sin red, reintenta cada 20 segundos.'),
  B('**Firma:** necesita conexión, para que la fecha y hora sean las del servidor. El botón dice "Firmá cuando vuelva la señal".'),
  OJO('Al firmar con algún punto en Mal se crea una **orden correctiva de prioridad alta** y se avisa por correo. Si el operador tildó "No usar el equipo", la máquina queda frenada hasta que el supervisor decida (Se puede usar / Va a reparación / Rehabilitar), siempre con motivo.'),
  H3('Orden de trabajo completa (fase 2)'),
  ...PARAQUE('Que cada orden deje el registro que pide una auditoría: cuánto tiempo estuvo parado el equipo, qué repuestos se usaron, cuántas horas-hombre llevó, **por qué falló** y qué se hace para que no se repita. Todo sale en un informe imprimible.'),
  P('**Archivos:** migración `2026_12_28_100000_mantenimiento_ordenes_completas`; `MantenimientoController` (`orden`, `ordenParada`, `ordenRepuesto`, `ordenRepuestoQuitar`, `ordenActualizar`, `ordenInforme`); vistas `orden.blade.php`, `orden-informe.blade.php` y `orden-form.blade.php`; paquete del hosting `docs/hosting/mantenimiento-ordenes-completas/`.'),
  TABLA(['Campo nuevo de la orden', 'Para qué'], [
    ['`tipo`', 'correctiva, preventiva o mejora; las órdenes creadas por controles y avisos son correctivas'],
    ['`equipo_parado`, `parada_inicio`, `parada_fin`', 'Parada del equipo; con eso se calculan las horas de parada'],
    ['`causa_categoria`, `causa_detalle`', 'Causa de la falla (lista fija, con "Sin determinar") y qué la provocó'],
    ['`solucion`, `accion_preventiva`', 'Cómo se solucionó y qué hacer para que no se repita'],
  ], [3800, 5226]),
  P('Las horas-hombre no tienen columna nueva: son la suma de `mantenimiento_movimientos.horas` de las intervenciones. Las órdenes viejas quedan con estos campos en NULL y la pantalla muestra "sin dato".'),
  ...IMAGEN('mant-orden', 1084, 1110, 'Figura 9. Orden de trabajo finalizada: indicadores, parada, repuestos y causa (datos de prueba).', 480),
  B('**Rutas nuevas:** `ordenes.parada`, `ordenes.repuestos`, `ordenes.repuestos.quitar` y `ordenes.informe` (`/mantenimiento/ordenes/{id}/informe`).'),
  B('**Quién trabaja la orden:** `ordenParaTrabajar()` deja pasar al supervisor o al responsable de la orden; con la orden liberada o anulada rechaza el cambio.'),
  B('**Parada automática:** si el operador frena el equipo (control con Mal o aviso), `MantenimientoControlController` crea la orden con `equipo_parado = 1` y `parada_inicio = now()`.'),
  B('**Cerrar (finalizar):** exige solución y causa; si el equipo figura parado sin fin, también exige `parada_fin`. No se aceptan fechas futuras ni un fin anterior al inicio.'),
  ...CODE(
`public static function horasParada($o): ?float
{
    if (!$o->equipo_parado || !$o->parada_inicio) return null;
    $fin = $o->parada_fin ? CarbonImmutable::parse($o->parada_fin) : CarbonImmutable::now(); // abierta
    return round(max(0, CarbonImmutable::parse($o->parada_inicio)->diffInMinutes($fin, false)) / 60, 1);
}`, 'app/Http/Controllers/MantenimientoController.php'),
  OJO('Las listas de tipos, causas y unidades (`TIPOS_ORDEN`, `CAUSAS`, `UNIDADES`) son constantes del controlador y no un archivo de `config/`: el hosting puede tener la configuración en caché, y un archivo nuevo de config no se leería sin correr `artisan config:clear`, que allí no se puede ejecutar.'),
  H3('Mis tareas (fase 2)'),
  ...PARAQUE('Una sola pantalla que responde «¿qué me toca hacer hoy?». Antes, las órdenes, los preventivos y las decisiones pendientes estaban en pantallas distintas y nadie tenía su lista personal. El operador no cambia: su lista sigue siendo «Mis controles de hoy».'),
  P('**Archivos:** `MantenimientoController::misTareas()`, vista `mis-tareas.blade.php`, ruta `mantenimiento.mis-tareas` (`/mantenimiento/mis-tareas`), entrada en `layouts/menu.blade.php` (grupo Mantenimiento) y primer botón de `nav.blade.php`. No agrega tablas: todo se calcula con datos existentes.'),
  TABLA(['Sección', 'Quién la ve', 'De dónde sale'], [
    ['Mis órdenes', 'Quien entra a la pantalla (sector Mantenimiento o Administrador)', '`mantenimiento_ordenes` con `responsable_id` = usuario, pendiente o en proceso; primero compromiso vencido, después prioridad'],
    ['Preventivos para hacer', 'Supervisor (sector Mantenimiento o Administrador)', '`tareas()` con `EstadoMantenimiento::calcular`: estados `vencida` y `proxima` (7 días). Los ve todo el sector'],
    ['Para decidir', 'Supervisor', 'Órdenes con `estado_liberacion` pendiente, órdenes sin responsable, ejecuciones con `decision_pendiente` y máquinas con `bloqueo`'],
  ], [2000, 2600, 4426]),
  ...IMAGENES2('mant-mis-tareas-1', 'mant-mis-tareas-2', 540, 1170, 'Figura 10. Mis tareas en el celular a 360 px: órdenes asignadas y preventivos vencidos o próximos (datos de prueba).'),
  B('**Registro rápido:** «Registrar hecho» usa la ruta existente `registros.crear` (`MantenimientoController::registrar`) con la `version` de la tarea. El botón «Hecho según instrucciones, sin novedades» solo completa el texto si está vacío: la persona lo confirma.'),
  B('**«Encontré una falla»:** si llega `falla=1`, después de guardar `registrar()` redirige a `ordenes.nueva?maquina_id=…&titulo=…`; `orden-form.blade.php` toma esos valores de la dirección con `old(campo, request(campo))`.'),
  B('**Sin inventar:** las tareas sin registro ni fecha inicial (`sin_registro`) no se muestran como vencidas; el supervisor ve cuántas son y un enlace a Datos faltantes.'),
  H3('Datos faltantes (fase 2)'),
  ...PARAQUE('Completar en tandas lo que figura «sin dato»: la mayoría de los preventivos no tenía fecha, así que la app no podía avisarlos, y las máquinas no tenían tipo, serie, modelo, año ni horómetro. Lo que no se sabe se deja vacío o se programa hacia adelante: nunca se inventa una fecha pasada.'),
  P('**Archivos:** `MantenimientoConfigController` (`datos`, `datosTarea`, `datosTareasEquipo`, `datosMaquina`), vista `datos.blade.php`, rutas `mantenimiento.datos*` (`/mantenimiento/datos-faltantes`). Solo supervisor (`escritura()`). No agrega columnas.'),
  ...IMAGEN('mant-datos', 1084, 690, 'Figura 11. Datos faltantes: avance y preventivos sin fecha agrupados por equipo (datos de prueba).', 520),
  B('**Preventivo sin fecha** = tarea activa de máquina activa, sin `fecha_inicial` y sin registros vigentes (`tareasSinFecha()`, con `whereNotExists`). Se pagina por equipo (15 por página) para completar todas sus tareas juntas.'),
  B('**«Se hizo por última vez el…»** (no futura) guarda en `fecha_inicial` esa fecha más `frecuencia_dias`; **«No se sabe: hacerla por primera vez el…»** (hoy o después) guarda la fecha tal cual. Sin frecuencia en días solo se admite la segunda. «Programar todas juntas» aplica la segunda a todas las tareas sin fecha del equipo.'),
  B('**Datos de máquina:** tipo, serie, modelo, año (hasta el año actual) y horómetro; vacío = NULL. Si cambia el horómetro se actualiza `horometro_fecha`. Se usa la `version` de la máquina.'),
  B('**Guardado por fila:** el JavaScript de la vista envía cada formulario con `fetch` y `Accept: application/json`; el controlador responde JSON (o redirige si no hay JavaScript). Errores 422 y sesión vencida (419) se muestran en la misma fila. Cada cambio deja una fila en `mantenimiento_historial` (`fecha_completada` o `datos_completados`, con «antes → después»).'),
  OJO('Al programar muchas tareas «por primera vez», conviene repartir las fechas: si todas caen el mismo día, ese día aparecen todas juntas en Mis tareas.'),
  H3('Cronograma mensual (fase 3)'),
  ...PARAQUE('Ver el mes entero de un vistazo: qué preventivo toca cada día en cada equipo, qué se hizo, qué está vencido y los compromisos de las órdenes; y **mover la fecha** de un preventivo cuando no se puede hacer ese día (un equipo en uso, falta de personal), dejando el motivo registrado.'),
  P('**Archivos:** `MantenimientoController::cronograma()` y `tareaMover()`, vista `cronograma.blade.php`, rutas `mantenimiento.cronograma` (`/mantenimiento/cronograma?mes=2026-12`) y `mantenimiento.cronograma.mover` (POST `/mantenimiento/cronograma/tareas/{tarea}/mover`). Migración `2026_12_29_100000_mantenimiento_cronograma`: columna `fecha_programada` (date, nula) en `mantenimiento_tareas`.'),
  ...IMAGEN('mant-cronograma', 1216, 510, 'Figura 12. Cronograma de diciembre: hechos, pendientes, vencidos, compromiso de una orden y días parados (datos de prueba).', 600),
  TABLA(['En la grilla', 'De dónde sale'], [
    ['✓ Hecho', '`mantenimiento_registros` no anulados con fecha en el mes'],
    ['P Pendiente / ! Vencido', 'Próxima fecha de cada tarea según `EstadoMantenimiento::calcular` (si hay `fecha_programada`, manda esa)'],
    ['· Previsto (punteado)', 'Proyección con `frecuencia_dias` desde la próxima fecha. No se guarda; no se proyectan las vencidas'],
    ['OT', 'Fecha de compromiso de órdenes abiertas; las órdenes sin máquina van a la fila «General de planta»'],
    ['Sombreado', 'Paradas de las órdenes (`parada_inicio`–`parada_fin`) y `calendario_no_laboral`'],
    ['Columna «Atras.»', 'Preventivos vencidos antes del mes que se mira (solo si el mes llega a hoy)'],
  ], [2600, 6426]),
  B('**Mover:** `tareaMover` valida fecha de hoy en adelante, motivo (mínimo 5 letras), `version` y que la fecha cambie. Guarda `fecha_programada`, sube la `version` y escribe en `mantenimiento_historial` la acción `reprogramada` con «De dd/mm/aaaa a dd/mm/aaaa. Motivo: …».'),
  B('**Solo una vez:** al registrar el preventivo hecho, `registrar()` pone `fecha_programada` en NULL y la siguiente vuelve a calcularse con la frecuencia.'),
  B('**En pantalla:** se toca o (en la PC) se arrastra el preventivo a otro día del mismo equipo; se abre un `<dialog>` nativo con fecha y motivo. Se usa `<dialog>` porque el JavaScript de Bootstrap no está expuesto como `window.bootstrap`. En el celular la grilla se desplaza sola hasta hoy.'),
  H3('Indicadores (fase 4)'),
  ...PARAQUE('Medir el mantenimiento con números que salen de lo cargado (ISO 9001, punto 9.1), para la reunión de Mantenimiento o la revisión por la dirección. **No se estima nada**: lo que falta figura «sin dato».'),
  P('**Archivos:** `MantenimientoController::indicadores()` (períodos en la constante `PERIODOS_INDICADORES`: 30, 90 —por defecto—, 365 días o todo), vistas `indicadores.blade.php` e `indicadores-barras.blade.php`, ruta `mantenimiento.indicadores`. Las barras son HTML y CSS, sin librería de gráficos; tiene botón Imprimir con estilos de impresión.'),
  TABLA(['Indicador', 'Cómo se calcula'], [
    ['Preventivos al día', '(al día + próximos 7 días) / tareas con fecha. Las «sin fecha» se muestran aparte, no cuentan como vencidas'],
    ['Órdenes del período', 'Fecha de la orden = la menor entre `created_at` y `fecha_inicio` (las importadas traen su fecha real en `fecha_inicio`). Las anuladas no cuentan'],
    ['Tiempo medio de cierre', 'Días entre el registro en la app y el cierre; solo órdenes creadas en la app (no las importadas)'],
    ['Horas de parada', 'Parte de cada parada que cae dentro del período; las abiertas cuentan hasta ahora'],
    ['Horas-hombre', 'Suma de horas de los movimientos de órdenes y de los registros de preventivos'],
    ['Causas', 'Causa elegida al cerrar; las cerradas antes de pedirla van como «Sin dato»'],
    ['Repuestos', 'Agrupados por descripción (sin mayúsculas) y unidad; sin los quitados'],
  ], [2600, 6426]),
  ...IMAGEN('mant-indicadores', 1084, 1140, 'Figura 13. Indicadores de mantenimiento de los últimos 90 días (datos de prueba).', 470),
  H3('Mis órdenes de mantenimiento'),
  ...PARAQUE('Que la persona de planta que avisa una falla, o a la que le asignan un trabajo, vea en qué quedó sin entrar a todo el módulo de Mantenimiento. Antes avisaba y no tenía forma de saber si alguien lo había tomado.'),
  P('**Archivos:** `MantenimientoController::misOrdenes()`, vista `mis-ordenes.blade.php`, ruta `mantenimiento.mis-ordenes` (`/mantenimiento/mis-ordenes`), abierta a cualquier usuario logueado. En el menú está en el grupo Operación y en `nav.blade.php` como primer botón, solo para quien **no** tiene el área Mantenimiento (ese sector ya tiene Mis tareas). No agrega tablas.'),
  TABLA(['Sección', 'De dónde sale'], [
    ['Asignadas a mí', '`mantenimiento_ordenes` con `responsable_id` = usuario, pendiente o en proceso; primero compromiso vencido, después prioridad y compromiso'],
    ['Las que avisé', '`autor_id` = usuario y (abierta, o con liberación pendiente, o `updated_at` de los últimos 60 días); las más nuevas primero, hasta 50'],
    ['Avisar una falla', 'Enlace a `ordenes.nueva` (Registrar hallazgo)'],
  ], [2400, 6626]),
  ...IMAGEN('mant-mis-ordenes', 540, 1650, 'Figura 14. Mis órdenes de mantenimiento en el celular a 360 px: una orden asignada y las fallas avisadas con su situación (datos de prueba).', 210),
  B('**Situación en palabras simples** (se calcula en la vista): Anulada · Resuelta el dd/mm · Trabajo terminado, falta la prueba · En reparación · (responsable) · Recibida, todavía sin responsable · Asignada a (nombre), todavía no empezó.'),
  H3('Correo a quien avisó la falla'),
  ...PARAQUE('Que quien avisa una falla sepa que se recibió y en qué terminó, sin tener que entrar a buscarlo, igual que en Hallazgos de calidad. Cierra el circuito del aviso: la ISO pide que quien detecta un problema tenga respuesta.'),
  P('**Archivos:** `MantenimientoController::avisarAutor()` y la constante `AVISOS_AUTOR`; vista `resources/views/emails/mantenimiento/autor.blade.php`. No agrega tablas ni clases: el correo es un `Mailable` anónimo, para que en el hosting no haga falta regenerar el autoload de Composer (y para que `Mail::fake()` lo capture en las pruebas).'),
  TABLA(['Correo', 'Cuándo se manda', 'Qué lleva'], [
    ['Recibimos tu aviso', 'Al crear la orden: `ordenCrear()` (Registrar hallazgo) y `MantenimientoControlController::avisar()` (Avisar una falla y controles con puntos en Mal)', 'Descripción, prioridad, responsable si ya hay'],
    ['Tu aviso quedó resuelto', '`ordenActualizar()` con acción `liberar`', 'Solución, prueba y quién liberó'],
    ['Tu aviso fue anulado', '`ordenActualizar()` con acción `anular`', 'Motivo'],
  ], [2200, 3900, 2926]),
  B('**Cuándo no se manda:** si quien actúa es el autor; al recibir, si el responsable es el mismo autor (ya recibe el de asignación); si el usuario está inactivo o su correo no es válido. Si el envío falla se hace `report()` y la carga sigue: nunca se bloquea un aviso por el correo.'),
  B('**Copia del correo de asignación:** `avisar()` tiene el parámetro `$copiaAutor`. Al crear la orden va en `false`, porque el autor ya recibe el suyo; al reasignar desde planificar, la copia al autor sigue como antes.'),
  B('**Mensaje en pantalla:** «Te enviamos una copia por correo» o «Se le avisó por correo a quien cargó el hallazgo», solo si el mailer real está configurado (no con `log` ni `array`).'),
  H3('Historial del equipo'),
  ...PARAQUE('La «hoja de vida» de cada máquina en una sola pantalla imprimible: todo lo que le pasó, para una auditoría, para decidir si conviene reparar o reemplazar, o para mostrarle a un proveedor. Antes había que juntar la ficha, las órdenes y los controles por separado.'),
  P('**Archivos:** `MantenimientoController::maquinaHistorial()` (con las constantes `HISTORIAL_TIPOS`, `HISTORIAL_ORDEN` y `HISTORIAL_EQUIPO`), vista `historial.blade.php`, ruta `mantenimiento.maquinas.historial` (`/mantenimiento/maquinas/{id}/historial`), abierta a cualquier usuario logueado como la ficha (solo lectura). Botón «Historial completo del equipo» en `maquina.blade.php`. No agrega tablas: lee de las que ya existen.'),
  TABLA(['Tipo', 'De dónde sale'], [
    ['Preventivos', '`mantenimiento_registros` de las tareas del equipo (los anulados, tachados) y `mantenimiento_historial` con acción `reprogramada`'],
    ['Órdenes de trabajo', 'Apertura desde `mantenimiento_ordenes` y cada paso desde `mantenimiento_movimientos` (menos `creada`, que ya es la apertura)'],
    ['Controles', '`mantenimiento_ejecuciones` que no son borrador: Todo OK, con fallas o anulado'],
    ['Habilitación de uso', '`mantenimiento_decisiones` y `mantenimiento_historial` con acción `frenada`'],
    ['Documentos', '`mantenimiento_maquina_documentos`: cargado, renovado, anulado y «vencido» si la fecha pasó sin renovarlo ni anularlo antes'],
    ['Datos del equipo', '`mantenimiento_historial` de la máquina: QR generado o quitado, datos completados'],
  ], [2400, 6626]),
  ...IMAGEN('mant-historial', 1515, 1410, 'Figura 15. Historial de un equipo real: filtros por tipo y fecha, y las órdenes importadas del Excel en su fecha real.', 520),
  B('**Orden de la lista:** del más nuevo al más viejo por fecha, hora (si hay) y orden de lectura; se agrupa por día. Los filtros (`tipo`, `desde`, `hasta`) se validan y se aplican sobre la lista armada; los contadores de cada botón son del total.'),
  B('**Sin inventar fechas:** si una orden tiene `fecha_inicio` anterior a su `created_at` (las importadas del Excel), la apertura sale en `fecha_inicio`, sin hora, con la aclaración «cargada el …». Lo que no tiene hora sale sin hora.'),
  B('**Imprimir:** los filtros y los botones llevan `d-print-none`; al pie se imprime quién y cuándo lo imprimió.'),
  H3('Documentos con vencimiento'),
  ...PARAQUE('Que los certificados y habilitaciones de los equipos (prueba hidráulica, válvula de seguridad, puesta a tierra, aparatos de izaje) avisen antes de vencer, y que al renovarlos el anterior quede guardado como prueba.'),
  P('**Archivos:** migración `2026_12_30_100000_mantenimiento_documentos_vencimiento` (solo agrega a `mantenimiento_maquina_documentos`: `fecha_emision`, `vencimiento` con índice, `emisor`, `reemplazado_por_id`, `reemplazado_en`, `reemplazado_nombre`); `MantenimientoOperadorController::documentoCrear()` y `documentoAnular()`; `ChecklistMantenimiento::estadoDocumento()` y `ESTADOS_DOCUMENTO`; vistas `maquina-ficha.blade.php` y `documento-campos.blade.php` (campos compartidos entre Agregar y Renovar).'),
  ...IMAGEN('mant-documentos', 759, 963, 'Figura 16. Documentos de un equipo: vencido, por vencer, vigente, sin vencimiento y una versión anterior reemplazada (datos de prueba).', 330),
  B('**Estado** (`estadoDocumento`): anulado → reemplazado → sin vencimiento (no se inventa una fecha) → vencido (fecha pasada) → próximo (dentro de `DIAS_AVISO`, 30 días) → vigente. En la ficha se ordenan vencidos y próximos primero.'),
  B('**Renovar:** el formulario envía `renueva` con el id del documento actual. Dentro de la misma transacción se crea el nuevo y se marca el anterior con `reemplazado_por_id`, `reemplazado_en` y quién; si otra persona lo renovó o anuló antes, se rechaza y se borra el archivo subido. Queda en `mantenimiento_historial` como `documento_renovado`. Un documento reemplazado no se puede anular ni renovar de nuevo.'),
  B('**Alerta:** `alertas()` agrega `documentosVencen`: documentos sin anular ni reemplazar, con vencimiento hasta dentro de 30 días, de máquinas activas (hasta 20). El panel los muestra en la tarjeta «Documentos de equipos por vencer»; los vencidos, en rojo.'),
  OJO('Los documentos cargados antes de esta mejora quedaron sin vencimiento. Para que avisen hay que renovarlos con la fecha: no se completa a ojo.'),
  H3('QR por equipo'),
  P('Cualquier máquina puede tener QR. `qrGenerar` crea un token aleatorio de 40 caracteres (`Str::random(40)`), `qrEtiquetas` dibuja la etiqueta en SVG con la librería endroid/qr-code y `qrQuitar` lo invalida. La ruta `/mantenimiento/qr/{token}` abre el control del equipo; si no puede (checklist sin publicar, equipo frenado o inactivo, varios controles) redirige con un aviso que explica el motivo.'),
  H3('Corregir, informe y alertas'),
  B('**Corregir con motivo:** anula el control original ("Corrección: motivo") y abre una copia en borrador con `corrige_id` y las mismas respuestas. Si el original tenía orden de trabajo, la corrección agrega una nota en esa misma orden en vez de crear otra.'),
  B('**Informe:** `controles.informe`, página imprimible con la firma y la revisión usada.'),
  B('**Avisar una falla:** `avisos.crear` crea una orden (alta si se pidió frenar, media si no), con foto opcional.'),
  B('**Tablero de alertas** (`MantenimientoController::alertas()`): equipos frenados, controles sin decisión, fallas repetidas de los últimos 30 días, controles pendientes de hoy, órdenes de prioridad alta y vencimientos de operadores y documentos de equipos por vencer.'),
  B('**Menú de secciones:** `mantenimiento/nav.blade.php`; en el celular queda contraído en una línea "Secciones: …".'),
  OJO([
    'Los SQL de mantenimiento para el hosting llevan siempre `ENGINE=InnoDB`: el motor por defecto del hosting es MyISAM, que no tiene transacciones ni claves foráneas.',
    'La carga inicial de máquinas y checklists (`docs/hosting/mantenimiento-carga/`) ya se corrió en Producción: no repetirla.',
    'Material de apoyo: `docs/manual/Mantenimiento-fase1-como-usarlo.pptx` (presentación para usuarios) y `docs/manual/Contexto-Claude-Mantenimiento.md` (resumen para el asistente de Claude).',
  ]),

  H2('5.9 Otros módulos'),
  TABLA(['Módulo', 'Para qué', 'Dónde mirar'], [
    ['Hallazgos de calidad', 'Registrar problemas encontrados, con movimientos y aviso por correo', '`HallazgoCalidad`, `HallazgoMovimiento`, `resources/views/calidad`'],
    ['Planificación semanal', 'Ver la carga por semana con período Desde/Hasta', '`PlanificacionSemanal`, `resources/views/planificacion`'],
    ['Precarga de planificación', 'Completar fechas planificadas de las etapas del plan a partir de los plazos', '`PrecargarPlanificacion`'],
    ['Terceros', 'Trabajos hechos fuera de planta por plan', '`EjecucionTerceros`'],
    ['QR del chasis', 'Cada chasis tiene un QR que abre Producción móvil con esa unidad', '`UnidadQrController::show` → `produccion.movil?unidad=id`'],
    ['ABM', 'Productos, clientes, proveedores (ver 5.11), plazos de entrega, calendario no laboral y exportaciones (ver 5.12)', '`resources/views/abm`, `resources/views/exportaciones`'],
  ], [2300, 3700, 3026]),

  H2('5.10 Acceso por sector y menú'),
  ...PARAQUE('Que cada persona vea solo lo de su sector: menos opciones, menos confusión y menos datos a la vista de quien no los necesita. Reportar un problema (hallazgo de calidad, falla de mantenimiento) y completar controles queda para todos, porque la ISO pide que cualquiera pueda avisar.'),
  TABLA(['Sector en Club Comofra', 'Qué ve'], [
    ['Todos (con o sin sector)', 'Operación: Hallazgo de calidad, Hallazgo de mantenimiento, Control de equipos, Identificar pieza, Mis hallazgos de calidad y, si no es de Mantenimiento, Mis órdenes de mantenimiento'],
    ['Producción (Prod)', 'Tablero, Planes, Avance por etapa, Gantt por sector, y Producción móvil dentro de Operación (a mano del operario)'],
    ['Calidad (Cal)', 'Controles de calidad, Hallazgos de calidad (todos), Secciones por familia'],
    ['Mantenimiento (Mant)', 'Mis tareas, Panel de mantenimiento completo y ABM › Proveedores'],
    ['Ventas (Ven)', 'Ventas y Stock'],
    ['Administrador (Adm)', 'Todo, incluido ABM (Productos, Clientes, Proveedores, Plazos y calendario, Exportaciones)'],
  ], [2800, 6226]),
  ...IMAGEN('acceso-sector', 1000, 560, 'Figura 17. Usuario del sector Mantenimiento: el menú muestra Operación y Mantenimiento; al abrir una dirección de otro sector ve «Sin acceso».', 520),
  P('**Cómo funciona:**'),
  B('`User::areas()` arma la lista de áreas a partir de los sectores activos del usuario (sector activo, asignación activa y misma empresa), comparando código y nombre normalizados con `User::AREAS_POR_SECTOR`. Con Administrador devuelve todas. **Solo cuenta el sector**: los roles `admin_empresa` / `admin_sitio` no dan acceso total.'),
  B('**Permisos de administrador:** `User::administraAvancesGlobales()` es verdadero con los roles `admin_sitio` / `admin_empresa` **o** con el sector Administrador activo (desde el 30/12/2026: Damián tenía el sector pero solo el rol «empleado» y no podía planificar). Lo usan Avances del plan (planificar y corregir fechas reales) y `puedeEditar()` de Mantenimiento.'),
  B('**Producción móvil** está en el grupo Operación del menú, a mano del operario, pero la ruta sigue siendo del área Producción: los demás no la ven.'),
  B('**Una sola tabla** al final de `routes/web.php` (`$accesoPorArea`) asigna patrones de nombres de ruta a un área; la primera regla que coincide agrega el middleware `area:<área>` (se admiten varias con «|», por ejemplo `area:produccion|calidad` para las pantallas de la unidad). Lo que no figura queda para cualquier usuario logueado.'),
  B('El middleware `area` es un alias definido en `bootstrap/app.php` hacia `acceso.area`, que `AppServiceProvider` registra como **clase anónima**: así no hay un archivo de clase nuevo y no hace falta regenerar el autoload en el hosting. No se usa `Gate`/`can:` porque el paquete Spatie intercepta esas verificaciones y consulta su tabla de permisos.'),
  B('**Menú:** `layouts/menu.blade.php` arma los grupos con `User::puedeVerRuta()`, que lee el middleware de cada ruta: el menú nunca muestra algo que la ruta rechaza. Los grupos son `<details>` que se abren y cierran; el estado se guarda en `localStorage` y el grupo de la pantalla actual siempre abre. `mantenimiento/nav.blade.php` filtra sus botones igual.'),
  B('**Inicio:** el tablero (`dashboard`) redirige a quien no es de Producción a su pantalla según `User::rutaInicio()` (Mantenimiento → Mis tareas, Calidad → Controles, Ventas → Ventas, sin sector → sus hallazgos).'),
  B('**Hallazgos de calidad:** fuera de Calidad, `HallazgoCalidadController::consulta()` filtra a los que la persona cargó o tiene asignados.'),
  B('**Sin acceso:** `resources/views/errors/403.blade.php` (con `403-app.blade.php` para el diseño de la app) muestra los sectores del usuario y el botón «Ir a mi inicio».'),
  OJO(['Para un módulo nuevo: agregar sus rutas a `$accesoPorArea` y su grupo en `layouts/menu.blade.php`.', 'En las pruebas, `TestCase::conSectores($usuario, [...])` asigna sectores en memoria (por defecto Administrador) sin crear las tablas de Club Comofra.', 'Las acciones dentro de Mantenimiento siguen usando `puedeEditar()`, que además acepta los roles de administrador.']),

  H2('5.11 Proveedores y trabajo de proveedores externos'),
  ...PARAQUE('Tener una lista única de proveedores con su seguro y ART al día, y registrar en cada orden de trabajo lo que hizo un proveedor externo, con su informe. Es lo que pide la ISO 9001 (8.4, control de los procesos y servicios suministrados externamente) y lo que exige Higiene y Seguridad para que un tercero trabaje en la planta. Antes no había dónde cargarlo: quedaba en papeles sueltos o en el texto de la orden.'),
  P('**Decisiones de diseño** (acordadas con el usuario el 30/12/2026):'),
  B('**Tabla propia de proveedores**, separada de `clientes` (2.783 registros que usan Ventas y el Tablero): mezclarlos obligaba a filtrar en todas esas pantallas y el CUIT único impedía que una empresa fuera las dos cosas. La tabla es general (sin `company_id`, igual que `clientes`), para que la usen también Producción (hoy `proveedor_tercero` es texto libre) y, más adelante, Abastecimiento.'),
  B('**Activo / inactivo** en lugar de un estado de aprobación: la evaluación de proveedores (con fecha de próxima evaluación) y el informe del proveedor quedan para una etapa siguiente.'),
  B('**El proveedor se asigna en la orden de trabajo**, no en Registrar hallazgo: quien avisa la falla no sabe quién la va a reparar.'),
  B('**Sin costo** por ahora: se va a tomar de la orden de compra cuando exista el módulo de Abastecimiento.'),
  H3('ABM de proveedores'),
  P('**Archivos:** migración `2026_12_31_100000_create_proveedores` (tablas `proveedores` y `proveedor_documentos`); modelo `App\\Models\\Proveedor` (con `DOCUMENTOS` y `normalizarCuit()`); `ProveedorController` (recurso completo más `documentoCrear`, `documentoAnular` y `documento`); vistas `resources/views/abm/proveedores/` (`index`, `show`, `create`, `edit`, `_form`, `documento-campos`). Rutas `proveedores.*`, con acceso `mantenimiento|administrador` en `$accesoPorArea`. Entrada en el grupo ABM del menú y botón en `mantenimiento/nav.blade.php`.'),
  TABLA(['Tabla', 'Columnas principales'], [
    ['`proveedores`', '`nombre`, `cuit` (único, formato 30-12345678-9), `CodSistema` (único, opcional), `rubro`, `contacto`, `email`, `telefono`, `direccion`, `localidad`, `observaciones`, `activo`, `creado_nombre`, `actualizado_nombre`'],
    ['`proveedor_documentos`', '`proveedor_id` (restrict), `tipo` (seguro, art, habilitacion, otro), `titulo`, `archivo_ruta` / `url`, `fecha_emision`, `vencimiento` (índice), autor, anulación con motivo, `reemplazado_por_id` / `reemplazado_en` / `reemplazado_nombre`'],
  ], [2600, 6426]),
  ...IMAGEN('prov-lista', 1875, 700, 'Figura 18. Lista de proveedores: la columna Documentos avisa si falta o vence el seguro o la ART (datos de prueba).', 520),
  B('**CUIT:** `Proveedor::normalizarCuit()` quita guiones y espacios, exige 11 dígitos, verifica el dígito (módulo 11) y lo guarda con guiones. La unicidad se controla sobre el valor normalizado, así «20123456786» y «20-12345678-6» son el mismo.'),
  B('**Documentos:** mismo criterio que los documentos del equipo. El estado sale de `ChecklistMantenimiento::estadoDocumento()` (vigente, próximo a 30 días, vencido, sin vencimiento, reemplazado, anulado). Renovar crea el nuevo y marca el anterior dentro de una transacción; si otra persona lo renovó o anuló antes, se rechaza y se borra el archivo subido. Los archivos van al disco `local` (`storage/app/private/proveedores/documentos`) y se sirven con el usuario logueado.'),
  B('**Lista:** `alertaDocumentos()` arma para cada proveedor «Falta Seguro/ART», «vencido» o «vence pronto» con los documentos vigentes de la página (una sola consulta).'),
  B('**Eliminar:** solo si no tiene documentos ni trabajos; si no, se indica ponerlo inactivo. La clave foránea `restrict` lo garantiza también en la base.'),
  B('**Alerta:** `MantenimientoController::alertas()` agrega `proveedoresVencen` (documentos sin anular ni reemplazar, vencimiento hasta 30 días, solo proveedores activos). Se consulta solo si existe la tabla, para que el panel no falle si el paquete todavía no se instaló.'),
  ...IMAGEN('prov-ficha', 1875, 1065, 'Figura 19. Ficha del proveedor con sus documentos: ART por vencer, seguro vigente y una versión anterior renovada (datos de prueba).', 520),
  H3('Trabajo de proveedores externos en la orden'),
  P('**Archivos:** migración `2026_12_31_110000_mantenimiento_orden_servicios`; en `MantenimientoController`: `ordenServicio()`, `ordenServicioVuelta()`, `ordenServicioQuitar()` y `ordenServicioArchivo()`; `detalleOrden()` devuelve los servicios como cuarto elemento; vistas `orden.blade.php` (bloque «Trabajo de proveedores externos»), `orden-informe.blade.php` y `abm/proveedores/show.blade.php` («Trabajos realizados en la planta»). Rutas `mantenimiento.ordenes.servicios*`. No agrega clases.'),
  TABLA(['Columna', 'Para qué'], [
    ['`proveedor_id`, `proveedor_nombre`', 'Proveedor activo elegido de la lista; el nombre se guarda tal como estaba ese día'],
    ['`trabajo`, `remito`, `fecha`', 'Qué hizo, remito o número de informe y fecha del trabajo (no futura)'],
    ['`archivo_ruta`, `archivo_nombre`', 'Informe del proveedor (PDF o foto), en `storage/app/private/mantenimiento/servicios`'],
    ['`salio_el`, `volvio_el`', 'Si el equipo o la pieza salió de la planta; la vuelta se puede registrar después y no puede ser anterior a la salida'],
    ['`anulado_en`, `anulado_nombre`, `anulado_motivo`', '«Quitar» con motivo: queda tachado, no se borra'],
  ], [3000, 6026]),
  ...IMAGEN('mant-servicios', 1875, 1165, 'Figura 20. Bloque «Trabajo de proveedores externos» en la orden: un trabajo en el taller del proveedor ya vuelto, otro todavía fuera de planta y el formulario para agregar (datos de prueba).', 520),
  B('**Permisos:** los mismos que repuestos y parada (`ordenParaTrabajar()`): supervisor o responsable de la orden, y la orden no puede estar liberada ni anulada. Cada alta, vuelta o quita se hace dentro de una transacción con la orden bloqueada.'),
  B('**Trazabilidad:** cada paso deja un movimiento (`servicio_externo`, `servicio_vuelta`, `servicio_quitado`) que aparece en el historial de la orden y, con su etiqueta de `HISTORIAL_ORDEN`, en el historial completo del equipo. La vuelta registra los días fuera de planta.'),
  B('**Ficha del proveedor:** lista los últimos 100 trabajos sin quitar, con la orden, el equipo y el tiempo fuera de planta. Es la base del futuro informe y de la evaluación del proveedor.'),
  ...IMAGEN('prov-trabajos', 1875, 1075, 'Figura 21. «Trabajos realizados en la planta» en la ficha del proveedor, armado con lo cargado en las órdenes (datos de prueba).', 520),
  OJO(['Instalación en el hosting: primero el paquete `proveedores` (tiene clases nuevas: lleva `autoload-composer.zip`) y después `mantenimiento-servicios-externos` (sin clases nuevas).', 'Próximos pasos ya definidos: evaluación de proveedores con fecha de próxima evaluación, informe del proveedor, catálogo de repuestos con «¿Lleva stock? Sí/No» y, más adelante, Abastecimiento (requerimiento → orden de compra → informe de recepción → stock, con el consumo desde la orden de trabajo y el costo tomado de la última orden de compra).']),
  H2('5.12 Exportaciones para Excel y Power BI'),
  ...PARAQUE('Las planillas de Excel (por ejemplo «Productividad desde Pintura») y los tableros de Power BI se armaban pegando datos a mano. Ahora toman los datos de la app con Power Query desde un link fijo y se actualizan con un clic.'),
  P('**Decisión:** se exporta desde la app (CSV por URL) y no con vistas de MySQL. La base del hosting no acepta conexiones de afuera (habría que abrir «MySQL remoto», instalar conectores y un gateway para Power BI), los productos están en otra base (Cotizador) y la entrega estimada se calcula en PHP: una vista SQL tendría que duplicar esa lógica.'),
  P('**Archivos:** `ExportacionController` (clase nueva: su paquete llevó `autoload-composer.zip`), migración `2026_12_31_130000_create_exportacion_accesos`, vista `exportaciones/index.blade.php`, rutas `exportaciones.*` (área administrador) y `exportar.unidades` / `exportar.avances` (sin login, con `throttle:30,1`).'),
  TABLA(['Exportación', 'Contenido'], [
    ['`/exportar/unidades.csv`', 'Una fila por chasis: plan, unidad, producto, familia, UE, venta (Vendida / Reservada / Sin venta / Sin dato), cliente, etapa actual, fecha planificada y real de fin de cada etapa activa, entrega estimada y fecha de entrega'],
    ['`/exportar/avances.csv`', 'Una fila por chasis y etapa registrada: alcance (las etapas del plan se repiten en cada unidad), estado, inicio y fin planificados y reales, duración y atraso en días hábiles y la situación'],
  ], [2600, 6426]),
  B('**Formato:** CSV con BOM UTF-8, separador «;», coma decimal y fechas `AAAA-MM-DD` (configuración regional argentina de Excel). Power Query toma las columnas por nombre: agregar una etapa no rompe las consultas.'),
  B('**Días hábiles en Avances:** `habilesAcumulados()` arma, una sola vez, un arreglo fecha → hábiles acumulados con `EstimadorEntrega::habil()` (mismo calendario no laboral que la entrega estimada); la diferencia entre dos fechas da los hábiles entre ellas. Situación «Anulada» (plan anulado o unidad cancelada) y «Sin registrar (entregada)» no cuentan atraso.'),
  B('**Links de acceso:** Excel y Power BI no pueden iniciar sesión. Se genera una clave aleatoria de 48 caracteres; en `exportacion_accesos` se guarda solo su SHA-256 (`token_hash`), el nombre, quién la generó, usos y último uso. El link completo se muestra una vez. «Revocar» completa `revocado_at`. La misma clave sirve para todas las exportaciones.'),
  B('**Autorización:** `autorizar()` deja pasar la sesión de un usuario del área administrador, o una clave vigente cuyo creador siga activo y siendo administrador. Sin clave: 401; clave inválida, revocada o de alguien que dejó de ser administrador: 403.'),
  OJO(['Quien tenga el link baja los datos sin login: no compartirlo fuera de la empresa. Si se filtra, revocarlo y generar otro.', 'Falta la exportación de Planes (una fila por plan y producto: cantidad, vendidas, disponibles y fechas).']),
);

// ===== 6. Pruebas =====
c.push(
  H1('6. Pruebas automáticas'),
  ...PARAQUE('Las pruebas son pequeños programas que crean datos de ejemplo, usan la app y verifican el resultado. Sirven para que un cambio nuevo no rompa algo que ya funcionaba, sin tener que probar todo a mano.'),
  ...CODE(
`# Todas las pruebas
C:\\xampp83\\php\\php.exe artisan test

# Solo un archivo o un grupo
C:\\xampp83\\php\\php.exe artisan test --filter=EstimadorCronograma`, 'Cómo correrlas'),
  P('Usan una base **SQLite en memoria**: se crea vacía al empezar cada prueba y desaparece al terminar. No tocan la base local ni la del hosting. La conexión `cotizador` también se redirige a SQLite durante las pruebas.'),
  ...OJO('`phpunit.xml` tiene que seguir usando `DB_CONNECTION=sqlite` y `DB_DATABASE=:memory:`. Si alguien lo cambia, `artisan test` vacía la base local de MySQL.'),
  P('Los nombres de las pruebas describen la regla de negocio que verifican. Por ejemplo, en `EstimadorCronogramaTest.php`:'),
  ...CODE(
`test_sin_avances_usa_el_cronograma_del_plan_y_el_plazo_de_prepintura
test_una_etapa_terminada_tarde_corre_la_entrega_por_el_atraso
test_etapas_pendientes_vencidas_no_cuentan_como_atraso_pero_en_proceso_si
test_en_etapas_del_chasis_usa_el_plazo_y_respeta_desde_hoy
test_sin_cronograma_sigue_usando_la_tabla_de_plazos
test_informe_del_plan_muestra_cronograma_unidades_entrega_y_calidad
test_editar_fechas_del_plan_corre_las_etapas_que_no_empezaron`),
  TABLA(['Archivo de prueba', 'Qué cubre'], [
    ['`EstimadorCronogramaTest`', 'Entrega estimada por cronograma, informe y edición de fechas del plan'],
    ['`AvancePorEtapaTest`', 'Carga en grupo, bloqueos y reversión ante errores'],
    ['`FechasRealesUnidadTest`', 'Reglas de fechas del avance individual'],
    ['`CalidadCompletarRevisionTest`', 'Completar con revisión vigente conservando registros'],
    ['`CalidadCargaRapidaTest`, `HallazgosCalidadTest`', 'Autocontrol y hallazgos'],
    ['`TableroPlanesPorEtapaTest`', 'Tablero, detalle de UE, planes por arranque con unidades con venta y Gantt sin Mezanizado'],
    ['`PlanificacionMultipleTest`, `PlanificacionSemanalTest`', 'Planificación'],
    ['`MantenimientoFase1Test`, `MantenimientoTest`', 'Mantenimiento: revisiones, control diario, celular (JSON), QR, avisos, corrección, alertas, permisos por sector, orden de trabajo completa (parada, repuestos, causa e informe), Mis tareas, Datos faltantes, Cronograma, Indicadores, Mis órdenes, historial del equipo, documentos con vencimiento y correo a quien avisó la falla'],
    ['`ProveedoresTest`', 'Proveedores: alta, edición, CUIT, baja solo sin documentos ni trabajos, seguro y ART con vencimiento, renovación, alerta en el panel, acceso por sector y trabajo de proveedores externos en la orden (validaciones, vuelta, quitar, informe, historial y ficha del proveedor)'],
    ['`ColorVentaTest`, `PiezasCatalogoTest`', 'Ventas y catálogo de piezas'],
    ['`AccesoPorSectorTest`', 'Áreas según el sector, rutas protegidas, menú, página Sin acceso, inicio según el sector y permisos de administrador por el sector Administrador'],
    ['`StockVentaTest`', 'Ventas › Stock: exclusiones (reservadas, con cliente, entregadas, plan anulado), columnas ya / sin fecha / semana / más adelante, filtros y semanas vacías ocultas'],
    ['`ExportacionUnidadesTest`', 'Exportaciones: contenido de Unidades y Avances (días hábiles, atraso, situación), links de acceso (sin login, inválido, revocado, creador que deja de ser administrador) y permisos'],
    ['`CambiarProductoPlanTest`', 'Cambio de producto del plan: registro con motivo y rechazos (con unidades, plan anulado, producto repetido o inactivo, sin motivo)'],
  ], [4000, 5026]),
  OJO('Hay **21 fallas conocidas y antiguas** en `Auth/*`, `ProfileTest` y `ExampleTest`: son las pruebas que trae Laravel de fábrica y fallan porque la tabla de usuarios exige `cuil` y porque `/` redirige al login. No indican un problema de la app. Además, 2 pruebas de `PlanificacionMultipleTest` necesitan el MySQL local prendido (la página «Sin acceso» consulta los sectores en Club Comofra): con MySQL apagado dan 500. Último resultado (30/12/2026, con MySQL apagado): 146 pruebas correctas, 21 fallas conocidas y esas 2.'),
);

// ===== 7. Cómo trabajamos =====
c.push(
  H1('7. Cómo trabajamos'),
  H2('7.1 El ciclo de un cambio'),
  ...IMAGEN('flujo', 1200, 145, 'Figura 6. Pasos desde el pedido hasta producción.'),
  N('**Pedido:** se describe el problema con capturas y, si hace falta, el resultado de alguna consulta SQL en phpMyAdmin.'),
  N('**Código:** se modifica en local. La lógica nueva va en un servicio; el controlador solo coordina.'),
  N('**Pruebas:** se agrega una prueba para la regla nueva y se corre la suite completa.'),
  N('**Paquete:** se arma `docs/hosting/<nombre>/` con ZIP, LEEME y SQL si corresponde (ver 3.2 y 3.3).'),
  N('**Hosting:** se suben y extraen los archivos en cPanel siguiendo el LEEME, y se prueba en producción.'),
  N('**Git:** con el visto bueno, commit en `main` y push a GitHub.'),
  H2('7.2 Reglas del proyecto'),
  B('No instalar paquetes nuevos (composer/npm) sin consultarlo antes.'),
  B('No tocar ni subir archivos `.env`; documentar variables nuevas en `.env.example`.'),
  B('Claves de API (como `ANTHROPIC_API_KEY`) nunca en chats ni en Git.'),
  B('Las imágenes del catálogo de piezas no van a Git.'),
  B('Validar siempre en el servidor (`$request->validate`), aunque la pantalla ya valide.'),
  B('Operaciones que tocan varias filas: dentro de `DB::transaction`.'),
  B('Mensajes de error en castellano y que digan qué hacer ("Indicá la fecha de inicio…").'),
  H2('7.3 Guía rápida para un desarrollador nuevo'),
  N('Clonar el repositorio en `C:\\xampp83\\htdocs\\appProduccion` y copiar `.env.example` a `.env` (pedir las credenciales al responsable).', 'nuevo'),
  N('Instalar dependencias con Composer usando PHP 8.3 y crear la base local; correr `artisan migrate`.', 'nuevo'),
  N('Correr `artisan test`: deben pasar todas salvo las 21 conocidas.', 'nuevo'),
  N('Leer este manual, capítulos 1 a 4, y luego `routes/web.php` para ver todas las pantallas.', 'nuevo'),
  N('Para entender un cálculo, ir al servicio correspondiente en `app/Services` y a su prueba en `tests/Feature`.', 'nuevo'),
  N('Antes de subir algo al hosting, leer un `LEEME-HOSTING.txt` existente como modelo.', 'nuevo'),
);

// ===== 8. Historial =====
const hist = [
  ['17/10/2026', 'Base del sistema: Laravel 12, login, roles y permisos, conexión con Club Comofra y Cotizador'],
  ['18/10/2026', 'Planes con varios productos, componentes por unidad y avances por plan y unidad'],
  ['19–21/10/2026', 'Acceso móvil, vista responsive y protección de unidades entregadas'],
  ['22–24/10/2026', 'Controles de calidad por familia y etapa, integrados con los avances'],
  ['25–27/10/2026', 'Ventas y asignaciones; plazos, demoras y entregas; lectura de QR'],
  ['29/10–05/11/2026', 'Gantt por sector y mejoras de planificación'],
  ['10–11/11/2026', 'Nuevo ingreso e instalación móvil; planificación automática de fechas; hallazgos'],
  ['13–17/11/2026', 'Mantenimiento; planificación semanal; informe imprimible de calidad'],
  ['24–30/11/2026', 'Terceros por plan, color en ventas, autocontrol con cierre automático de calidad'],
  ['17/12/2026', 'Identificar pieza (fase 1) y aviso de carga en el login'],
  ['18/12/2026', 'Completar chasis con la revisión vigente conservando controles registrados (`22da046`)'],
  ['23/12/2026', 'Avance por etapa, tablero reordenado con detalle de UE y fecha común para todas las etapas (`a3c2ef6`, `dbb517d`)'],
  ['26/12/2026', 'Ventas con número de plan y orden por entrega (`ef43c8e`)'],
  ['26/12/2026', 'Entrega estimada por cronograma del plan, edición de fechas e informe del plan (`1eea7e4`)'],
  ['26/12/2026', 'Mantenimiento fase 1 rehecho: tipos y checklists configurables con revisiones, control diario firmado, operadores habilitados (`f6cdae9`)'],
  ['27/12/2026', 'Control de equipos desde el celular, puntos como en Calidad, QR por equipo, alertas, corregir con motivo e informe (`fe82405`)'],
  ['27/12/2026', 'Aviso cuando el QR no puede abrir un control y botones de Mantenimiento contraídos en el celular (`c4c3dd9`, `7e99162`)'],
  ['27/12/2026', 'Orden de trabajo completa: tipo, parada, repuestos, horas-hombre, causa obligatoria al cerrar e informe imprimible (`088d78a`)'],
  ['27/12/2026', 'Mis tareas: órdenes asignadas, preventivos para hacer con registro rápido y decisiones pendientes (`4738d60`)'],
  ['27/12/2026', 'Datos faltantes: fechas de preventivos y datos de máquinas, guardado por fila (`77fce94`)'],
  ['27/12/2026', 'Indicadores de Mantenimiento: preventivos, órdenes, parada, causas, horas y repuestos (`bf80b01`)'],
  ['27/12/2026', 'Cronograma mensual de Mantenimiento con reprogramación de preventivos (`1e65541`)'],
  ['29/12/2026', 'Acceso por sector de Club Comofra, página Sin acceso, inicio según el sector y menú colapsable (`ddfbbcf`)'],
  ['29/12/2026', 'Mis órdenes de mantenimiento para quien no es del sector (`15097ac`)'],
  ['29/12/2026', 'Historial completo del equipo y documentos con vencimiento y renovación (`04ca9a3`)'],
  ['29/12/2026', 'Correo a quien avisó la falla: recibido, resuelto y anulado (`64ebdea`)'],
  ['30/12/2026', 'ABM de proveedores con seguro y ART con vencimiento (`ddbde24`)'],
  ['30/12/2026', 'Trabajo de proveedores externos en la orden de trabajo (`40c3fcd`)'],
  ['30/12/2026', 'Producción móvil pasa al grupo Operación del menú (`cb02a2e`)'],
  ['30/12/2026', 'El Gantt por sector deja de mostrar Mezanizado (`0597b4c`)'],
  ['30/12/2026', 'El sector Administrador da permisos de administrador; en el hosting se repuso `AvanceProduccionController`, pisado por error (`02a0bea`)'],
  ['30/12/2026', 'Cambiar el producto de un plan con motivo y registro (`a87bbd2`)'],
  ['31/12/2026', 'Tarjetas del Tablero con los planes por arranque y unidades con venta (`85a3fca`)'],
  ['31/12/2026', 'Entregar sin exigir calidad y aviso de calidad pendiente en el Tablero (`eec786d`)'],
  ['31/12/2026', 'Ventas › Stock disponible para la venta, por semana o por mes (`d48e30a`)'],
  ['31/12/2026', 'Exportaciones para Excel y Power BI: Unidades (`af73843`) y Avances (`278a06d`)'],
];
c.push(
  H1('8. Historial de cambios'),
  P('Resumen por fecha a partir del historial de Git (`git log`). Para ver el detalle de un cambio: `git show <código>`.'),
  TABLA(['Fecha', 'Cambio'], hist, [2000, 7026]),
  ESP(),
  P('Cada vez que se agregue una funcionalidad, se actualiza el capítulo del módulo correspondiente y se suma una fila a esta tabla.'),
);

// ---------- documento ----------
const doc = new Document({
  creator: 'appProduccion', title: 'Manual técnico appProduccion', description: 'Manual técnico del proyecto appProduccion',
  styles: {
    default: { document: { run: { font: 'Arial', size: 21, color: '222222' } } },
    paragraphStyles: [
      { id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true,
        run: { font: 'Arial', size: 34, bold: true, color: VERDE },
        paragraph: { spacing: { before: 600, after: 200 }, keepNext: true, outlineLevel: 0,
          border: { bottom: { style: BorderStyle.SINGLE, size: 8, color: VERDE, space: 6 } } } },
      { id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true,
        run: { font: 'Arial', size: 27, bold: true, color: AZUL },
        paragraph: { spacing: { before: 320, after: 120 }, keepNext: true, outlineLevel: 1 } },
      { id: 'Heading3', name: 'Heading 3', basedOn: 'Normal', next: 'Normal', quickFormat: true,
        run: { font: 'Arial', size: 23, bold: true, color: OCRE },
        paragraph: { spacing: { before: 220, after: 80 }, keepNext: true, outlineLevel: 2 } },
    ],
  },
  numbering: {
    config: [
      { reference: 'vinetas', levels: [
        { level: 0, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 540, hanging: 270 } } } },
        { level: 1, format: LevelFormat.BULLET, text: '–', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 1080, hanging: 270 } } } },
      ] },
      { reference: 'pasos', levels: [{ level: 0, format: LevelFormat.DECIMAL, text: '%1.', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 540, hanging: 360 } } } }] },
      { reference: 'nuevo', levels: [{ level: 0, format: LevelFormat.DECIMAL, text: '%1.', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 540, hanging: 360 } } } }] },
    ],
  },
  sections: [{
    properties: { page: { size: { width: 11906, height: 16838 }, margin: { top: 1440, right: 1440, bottom: 1440, left: 1440 } }, titlePage: true },
    headers: { default: new Header({ children: [new Paragraph({ alignment: AlignmentType.RIGHT, children: [new TextRun({ text: 'appProduccion · Manual técnico', size: 16, color: GRIS })] })] }) },
    footers: { default: new Footer({ children: [new Paragraph({ alignment: AlignmentType.CENTER, children: [new TextRun({ text: 'Página ', size: 16, color: GRIS }), new TextRun({ children: [PageNumber.CURRENT], size: 16, color: GRIS })] })] }) },
    children: c.flat(3),
  }],
});

Packer.toBuffer(doc).then(buf => { fs.writeFileSync(OUT, buf); console.log('OK', OUT, buf.length); });
