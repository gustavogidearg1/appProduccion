// Genera los diagramas del manual como HTML y los captura en PNG con Edge sin ventana.
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const EDGE = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
const DIR = path.join(__dirname, 'img');
fs.mkdirSync(DIR, { recursive: true });

const base = `
<style>
*{box-sizing:border-box}body{margin:0;font-family:Arial,Helvetica,sans-serif;background:#fff;color:#1f2937}
.lienzo{padding:24px;width:100%;height:100%}
.caja{border:2px solid #17665d;border-radius:10px;padding:10px 12px;background:#eef6f5;text-align:center;font-size:15px}
.caja b{display:block;color:#17665d;font-size:16px;margin-bottom:3px}
.caja small{color:#4b5563;font-size:12.5px}
.nar{border-color:#d38a00;background:#fff6e0}.nar b{color:#a86b00}
.azul{border-color:#173e4c;background:#e8eef1}.azul b{color:#173e4c}
.gris{border-color:#9ca3af;background:#f9fafb}.gris b{color:#374151}
.flecha{color:#6b7280;font-size:26px;text-align:center;line-height:1}
.titulo{font-size:13px;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;margin-bottom:8px}
</style>`;

const diagramas = {
  'modulos': { w: 1200, h: 330, html: `
<div class="lienzo">
 <div class="titulo">Módulos de la aplicación</div>
 <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:14px">
  <div class="caja"><b>Planes de producción</b><small>Planes, productos del plan, unidades (chasis), fechas del plan, informe</small></div>
  <div class="caja"><b>Avances</b><small>Avance del plan, avance individual, Avance por etapa, Producción móvil, QR</small></div>
  <div class="caja nar"><b>Calidad</b><small>Planillas y revisiones, autocontrol por chasis, hallazgos de calidad</small></div>
  <div class="caja azul"><b>Ventas</b><small>Disponibilidad, reservas y asignaciones de unidades, entrega</small></div>
  <div class="caja"><b>Tablero</b><small>Planes por etapa, entregas en riesgo, Gantt por sector, UE del mes</small></div>
  <div class="caja nar"><b>Entrega estimada</b><small>Plazos por producto y etapa, calendario no laboral, demoras</small></div>
  <div class="caja gris"><b>Mantenimiento</b><small>Máquinas, tareas, registros y órdenes</small></div>
  <div class="caja gris"><b>Identificar pieza</b><small>Catálogo de piezas por foto (Claude Vision, en desarrollo)</small></div>
 </div>
 <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px;margin-top:22px">
  <div class="caja azul"><b>ABM</b><small>Productos, clientes, plazos y calendario</small></div>
  <div class="caja azul"><b>Usuarios</b><small>Base club_comofra: activo + company_id</small></div>
  <div class="caja azul"><b>Cotizador</b><small>Productos y familias (otra base de datos)</small></div>
 </div>
</div>`},

  'arquitectura': { w: 1200, h: 250, html: `
<div class="lienzo">
 <div class="titulo">Cómo viaja un pedido dentro de Laravel</div>
 <div style="display:grid;grid-template-columns:1fr 40px 1fr 40px 1fr 40px 1fr;align-items:center">
  <div class="caja gris"><b>Navegador</b><small>El operario abre una pantalla o envía un formulario</small></div>
  <div class="flecha">→</div>
  <div class="caja"><b>Ruta</b><small>routes/web.php<br>decide qué controlador atiende la URL</small></div>
  <div class="flecha">→</div>
  <div class="caja"><b>Controlador</b><small>app/Http/Controllers<br>valida y coordina</small></div>
  <div class="flecha">→</div>
  <div class="caja nar"><b>Servicio</b><small>app/Services<br>reglas del negocio (ej. EstimadorEntrega)</small></div>
 </div>
 <div style="display:grid;grid-template-columns:1fr 40px 1fr 40px 1fr 40px 1fr;align-items:center;margin-top:26px">
  <div class="caja gris"><b>Página HTML</b><small>El navegador muestra el resultado</small></div>
  <div class="flecha">←</div>
  <div class="caja"><b>Vista Blade</b><small>resources/views<br>arma el HTML con los datos</small></div>
  <div class="flecha">←</div>
  <div class="caja azul"><b>Modelos</b><small>app/Models (Eloquent)<br>una clase por tabla</small></div>
  <div class="flecha">↔</div>
  <div class="caja azul"><b>Bases MySQL</b><small>producción · cotizador · club_comofra</small></div>
 </div>
</div>`},

  'datos': { w: 1200, h: 330, html: `
<div class="lienzo">
 <div class="titulo">Datos principales y cómo se relacionan</div>
 <div style="display:grid;grid-template-columns:1fr 36px 1fr 36px 1fr;align-items:center">
  <div class="caja"><b>PlanProduccion</b><small>planes_produccion<br>número, estado, fecha planificada, finalización</small></div>
  <div class="flecha">→</div>
  <div class="caja"><b>PlanProducto</b><small>plan_productos<br>qué producto y cuántas unidades</small></div>
  <div class="flecha">→</div>
  <div class="caja"><b>UnidadProduccion</b><small>unidades_produccion<br>cada chasis: número, cliente, estado</small></div>
 </div>
 <div style="display:grid;grid-template-columns:1fr 36px 1fr 36px 1fr;align-items:start;margin-top:18px">
  <div class="caja nar"><b>AvanceProduccion</b><small>avances_produccion<br>etapas del plan (sin unidad): fechas planificadas y reales</small></div>
  <div></div>
  <div class="caja azul"><b>Producto · Familia</b><small>base cotizador<br>la familia define la planilla de calidad</small></div>
  <div></div>
  <div class="caja nar"><b>Avances del chasis</b><small>avances_produccion con unidad_produccion_id<br>Escoriado, Lavado, Fondo…</small></div>
 </div>
 <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px;margin-top:18px">
  <div class="caja gris"><b>producto_plazos_entrega</b><small>días hábiles restantes y UE por producto y etapa</small></div>
  <div class="caja gris"><b>calidad_documentos / revisiones</b><small>planilla de autocontrol por familia, versionada</small></div>
  <div class="caja gris"><b>unidad_controles_calidad</b><small>resultado de cada control en cada chasis</small></div>
 </div>
</div>`},

  'etapas': { w: 1200, h: 215, html: `
<div class="lienzo">
 <div class="titulo">Etapas: primero las del plan, después las de cada chasis</div>
 <div style="display:flex;gap:6px;align-items:center;flex-wrap:nowrap;font-size:13px">
  ${['Planificado','Lanzado','Corte','Plegado','Mezanizado','Agropartes','Línea de montaje','Prepintura'].map(e=>`<div class="caja" style="padding:8px 6px;font-size:13px;flex:1"><b style="font-size:13px">${e}</b></div>`).join('<div class="flecha" style="font-size:18px">›</div>')}
 </div>
 <div style="margin:6px 0 14px;font-size:13px;color:#17665d"><b>Etapas del plan</b> (alcance "plan"): se registran una vez para todo el plan, con fechas planificadas y reales.</div>
 <div style="display:flex;gap:6px;align-items:center;font-size:13px">
  ${['Armado','Escoriado','Lavado','Sellado','Fondo','Pintura','Montaje Final','Terminado','OK Calidad','Entregado'].map(e=>`<div class="caja nar" style="padding:8px 6px;font-size:13px;flex:1"><b style="font-size:13px">${e}</b></div>`).join('<div class="flecha" style="font-size:18px">›</div>')}
 </div>
 <div style="margin-top:6px;font-size:13px;color:#a86b00"><b>Etapas del chasis</b> (alcance "unidad"): se registran por cada unidad. Armado puede heredarse de Línea de montaje.</div>
</div>`},

  'cronograma': { w: 1200, h: 300, html: `
<div class="lienzo">
 <div class="titulo">Ejemplo: entrega estimada del plan #1010 (ATF 26000)</div>
 <div style="position:relative;height:200px;margin:20px 30px 0">
  <div style="position:absolute;top:92px;left:0;right:0;height:4px;background:#9ca3af"></div>
  ${[
    ['15/02','Fecha planificada del plan','9%','#17665d'],
    ['22/03','Fin planificado<br>de Prepintura','52%','#17665d'],
    ['29/03','Entrega estimada<br>(22/03 + 5 días hábiles)','71%','#d38a00'],
    ['01/04','Si Corte terminó 3 días tarde<br>(+3 de atraso)','90%','#b91c1c'],
  ].map(([f,t,l,c])=>`<div style="position:absolute;left:${l};top:60px;transform:translateX(-50%);text-align:center;width:180px">
      <div style="font-weight:bold;color:${c};font-size:18px;margin-bottom:8px">${f}</div>
      <div style="width:18px;height:18px;border-radius:50%;background:${c};margin:0 auto 10px"></div>
      <div style="font-size:13px">${t}</div></div>`).join('')}
 </div>
 <div style="font-size:13px;color:#4b5563;margin-top:10px">Antes se usaba solo la tabla de plazos (Planificado = 35 días desde el 15/02 → 05/04). Ahora se usa el cronograma del plan + el plazo de Prepintura + el atraso real.</div>
</div>`},

  'flujo': { w: 1200, h: 145, html: `
<div class="lienzo">
 <div class="titulo">Cómo se trabaja un cambio</div>
 <div style="display:grid;grid-template-columns:1fr 34px 1fr 34px 1fr 34px 1fr 34px 1fr;align-items:center">
  <div class="caja gris"><b>1. Pedido</b><small>El usuario describe el problema con capturas</small></div><div class="flecha">→</div>
  <div class="caja"><b>2. Código</b><small>Se modifica en local (XAMPP)</small></div><div class="flecha">→</div>
  <div class="caja"><b>3. Pruebas</b><small>php artisan test</small></div><div class="flecha">→</div>
  <div class="caja nar"><b>4. Paquete</b><small>docs/hosting/…<br>ZIP + LEEME + SQL</small></div><div class="flecha">→</div>
  <div class="caja azul"><b>5. Hosting y Git</b><small>cPanel (Extract) y commit a GitHub</small></div>
 </div>
</div>`},
};

for (const [nombre, d] of Object.entries(diagramas)) {
  const html = path.join(DIR, nombre + '.html');
  const png = path.join(DIR, nombre + '.png');
  fs.writeFileSync(html, `<!doctype html><html><head><meta charset="utf-8">${base}</head><body>${d.html}</body></html>`);
  execFileSync(EDGE, ['--headless=new', '--disable-gpu', '--hide-scrollbars', '--force-device-scale-factor=2',
    `--window-size=${d.w},${d.h}`, `--screenshot=${png}`, 'file:///' + html.replace(/\\/g, '/')], { stdio: 'ignore' });
  console.log(nombre, fs.existsSync(png) ? fs.statSync(png).size : 'NO');
}
