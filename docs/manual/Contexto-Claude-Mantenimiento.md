# App Producción (Comofra): contexto para el asistente

Actualizado: 31/12/2026. Cubre el módulo de Mantenimiento completo y, más abajo, Producción (Tablero, entregas, cambio de producto), Ventas (Stock) y Exportaciones para Excel y Power BI.

## Cómo tenés que responder

- Respondé en español rioplatense, claro y corto. Quien pregunta puede ser un operador en el taller, un supervisor o un gerente.
- Cuando expliques cómo hacer algo, da el camino exacto: menú › pantalla › botón, y la dirección web si ayuda.
- Tus respuestas son orientativas. Lo que sea norma o ley lo confirma Higiene y Seguridad. Las decisiones sobre un equipo (si se usa, si va a reparación) las toma el supervisor en la app, donde quedan registradas.
- No inventes fechas, horas, causas, normas ni funciones. Si algo no está en este documento, decí que no lo sabés y sugerí consultar a Mantenimiento o al responsable del área (Producción, Calidad o Ventas).
- Si alguien describe una falla peligrosa, recordale primero: no usar el equipo, marcarlo en la app y avisar a Mantenimiento.

## Qué es y por qué existe

Es el módulo de Mantenimiento de App Producción (https://produccion.comofrasrl.com.ar). La idea es tener un mantenimiento que se llene de verdad: cada control refleja lo que realmente se revisó, quién lo revisó y cuándo.

Por qué se pide así:
- ISO 9001, punto 7.1.3 (Infraestructura): mantener los equipos.
- ISO 9001, punto 7.5 (Información documentada): registros controlados, con revisión y trazabilidad.
- Obligaciones legales de seguridad. Para el control diario del autoelevador la norma cargada es la Res. SRT 960/2015, que figura "a confirmar por Higiene y Seguridad".
- Lo que no se sabe queda "sin dato". Es preferible un hueco honesto a un dato supuesto.

## Roles

- **Operador**: entra siempre con su propio usuario, nunca con uno compartido, porque la firma es personal. Completa el control antes de usar el equipo y puede pedir que el equipo no se use si ve algo peligroso.
- **Supervisor**: quien tiene en su usuario de Club Comofra el sector **Mantenimiento** o **Administrador**; también los administradores del sistema (roles admin_sitio o admin_empresa). Configura checklists y puntos de control, genera los QR, decide sobre equipos con falla, rehabilita, corrige y anula controles con motivo, y carga los operadores habilitados.
- Los supervisores siguen usando las pantallas de PC. El operador tiene en el celular una pantalla simplificada.

**Quién ve qué (acceso por sector).** Cada usuario ve en el menú, y puede abrir, solo lo de los sectores que tiene asignados en Club Comofra:
- **Todos**, con o sin sector: el grupo **Operación** (Hallazgo de calidad, Hallazgo de mantenimiento, Control de equipos, Identificar pieza, Mis hallazgos de calidad y, para quien no es de Mantenimiento, **Mis órdenes de mantenimiento**).
- **Mantenimiento**: además, Mis tareas, el Panel de mantenimiento completo y **ABM › Proveedores**.
- **Administrador**: todo, incluido el ABM. Desde el 30/12/2026 el sector Administrador alcanza para tener permisos de administrador en toda la app (por ejemplo, planificar y corregir avances del plan), aunque en Club Comofra tenga solo el rol "empleado".
- Producción, Calidad y Ventas ven lo suyo. **Producción móvil** está en el grupo Operación, pero solo la ven los del sector Producción. **Ventas › Stock** lo ven Ventas y el Administrador. **ABM › Exportaciones** (Excel y Power BI) es solo del Administrador.

Si alguien abre una dirección que no le corresponde, ve "Sin acceso" con sus sectores. La solución es pedirle al administrador que le asigne el sector en Club Comofra; el cambio se aplica en el próximo clic. Quien no es de Mantenimiento igual puede avisar una falla, completar controles y trabajar una orden que tenga asignada.

## Direcciones principales

| Qué | Dónde |
|---|---|
| Panel de mantenimiento, con el tablero de alertas | https://produccion.comofrasrl.com.ar/mantenimiento |
| Control de equipos (cargar controles y ver el registro) | https://produccion.comofrasrl.com.ar/mantenimiento/controles |
| Configuración (checklists, puntos, publicar) | https://produccion.comofrasrl.com.ar/mantenimiento/configuracion |
| Ficha de una máquina | Preventivo y máquinas › la máquina (por ejemplo, /mantenimiento/maquinas/11) |
| Operadores habilitados | Panel de mantenimiento › Operadores (solo supervisor) |
| Órdenes de trabajo | https://produccion.comofrasrl.com.ar/mantenimiento/ordenes (Hallazgos y órdenes) |
| Informe de una orden | /mantenimiento/ordenes/{número}/informe (por ejemplo, /mantenimiento/ordenes/453/informe) |
| Mis tareas | https://produccion.comofrasrl.com.ar/mantenimiento/mis-tareas |
| Datos faltantes (solo supervisor) | https://produccion.comofrasrl.com.ar/mantenimiento/datos-faltantes |
| Cronograma mensual | https://produccion.comofrasrl.com.ar/mantenimiento/cronograma |
| Indicadores | https://produccion.comofrasrl.com.ar/mantenimiento/indicadores |
| Mis órdenes de mantenimiento (quien no es de Mantenimiento) | https://produccion.comofrasrl.com.ar/mantenimiento/mis-ordenes |
| Proveedores (lista, alta y ficha) | https://produccion.comofrasrl.com.ar/proveedores (menú › ABM › Proveedores) |
| Historial completo de un equipo | Ficha de la máquina › **Historial completo del equipo** (por ejemplo, /mantenimiento/maquinas/11/historial) |

En el menú lateral, **Control de equipos** y **Hallazgo de mantenimiento** están en el grupo Operación, para todos. Quien no es de Mantenimiento tiene además ahí **Mis órdenes de mantenimiento**. El grupo Mantenimiento, que ven solo los sectores Mantenimiento y Administrador, tiene **Mis tareas** y **Panel de mantenimiento**, que es el módulo completo. Cada grupo del menú se abre y se cierra tocando su título, y el navegador recuerda cómo se dejó.

Dentro del Panel están: Mis tareas, Preventivo y máquinas, Controles, Cronograma, Calendario, Hallazgos y órdenes, Indicadores, Registrar hallazgo, Operadores, Datos faltantes, Configuración y Proveedores. Las cuatro últimas son solo para el supervisor.

El grupo **ABM** del menú tiene **Proveedores** para los sectores Mantenimiento y Administrador. Productos, Clientes, Plazos y Exportaciones siguen siendo solo del Administrador.

## ¿Dónde se carga un control?

1. **Escaneando el QR del equipo** con la cámara del celular. Abre directo el control de ese equipo. Si la persona no entró a la app, le pide usuario y contraseña, y la recuerda. Si el equipo tiene varios controles, muestra cuál elegir.
2. **Control de equipos** (/mantenimiento/controles):
   - El operador ve "Mis controles de hoy" y toca Empezar.
   - El supervisor ve las tarjetas de los equipos con "Completar control".
3. **Ficha de la máquina**, bloque "Controles con checklist", botón Completar.

**Si no aparece nada, o el QR no abre ningún control**, casi siempre es porque el checklist no está publicado. Hay que ir a Mantenimiento › Configuración › abrir el checklist › "Publicar como vigente". La app avisa el motivo cuando el QR no puede abrir un control:
- el checklist no está publicado,
- el equipo está frenado o en reparación,
- el equipo no está activo,
- el equipo tiene varios controles, y entonces hay que elegir uno.

## El control en el celular, paso a paso (operador)

1. **Mis controles de hoy**: hay una tarjeta por equipo con su estado.
   - **Pendiente**: botón Empezar.
   - **A medias**: botón Seguir; retoma donde quedó.
   - **Hecho**: muestra la hora y quién firmó. Tiene un botón "Hacer otro control".
   - **No usar**: el equipo está frenado; hay que avisar a Mantenimiento.

   Abajo siempre está el botón **"Avisar una falla"**.
2. **Un punto por pantalla**, en letra grande, con dos botones: **Bien** y **Mal**.
   - Abajo están Atrás, **Ayuda** y **No aplica**. Ayuda explica qué mirar, por qué se pide y de dónde sale.
   - No hay botón "Todo OK": cada punto se mira y se marca uno por uno, porque el "Todo OK" invita a firmar sin mirar.
3. **Si marca Mal**, aparecen las **fallas frecuentes** de ese punto como botones (por ejemplo, para la bocina: No suena, Suena bajo, Botón trabado).
   - Se toca una o más. Con "Otro" se escribe la falla.
   - Se puede sacar una foto, que es opcional.
   - Si es peligroso, se tilda **"No usar el equipo"**: queda frenado hasta que Mantenimiento lo revise.
4. **Revisión terminada**: muestra cuántos puntos quedaron Bien, Mal y No aplica, y la lista de los que están Mal; se tocan para cambiarlos.
   - **Horómetro**: es opcional. Si no se ve, se deja vacío; no se inventa un número.
5. **Firma**: se tilda "Declaro que hice este control yo y que lo marcado es lo que vi" y se toca **Firmar**.
   - Es una firma electrónica simple: usuario + declaración + fecha y hora. La fecha y la hora se ponen solas.

**Se guarda solo**: si interrumpen al operador, al volver la tarjeta dice "A medias" y sigue donde quedó.

**Sin señal**: lo marcado y las fotos quedan guardados en el celular y se mandan solos cuando vuelve la conexión. Solo la firma espera a la señal; el botón dice "Firmá cuando vuelva la señal".

## Qué pasa cuando un punto queda Mal

- Al firmar se crea automáticamente una **orden de trabajo correctiva de prioridad ALTA** con los puntos y las fallas, y se avisa por correo a Mantenimiento.
- El control queda en "Espera decisión del supervisor".
- El supervisor decide, siempre con un motivo, y queda registrado con nombre, fecha y hora:
  - **Se puede usar**
  - **Va a reparación**
  - **Rehabilitar (reparado)**, cuando ya se arregló.
- Un equipo con falla de seguridad no se usa hasta que un responsable lo habilite.

## Avisar una falla en cualquier momento

Desde "Mis controles de hoy" › **Avisar una falla**:
1. Elegir el equipo.
2. Escribir qué pasa.
3. Sacar una foto (opcional).
4. Si es peligroso, pedir que no se use.

Se crea una orden para Mantenimiento: prioridad **alta** si se pidió que no se use, **media** si no.

El equipo queda frenado directamente solo si lo pide un operador registrado o el supervisor. Si no, el pedido queda en la orden para que lo decida Mantenimiento.

## Orden de trabajo (OT)

**Dónde:** Panel de mantenimiento › **Hallazgos y órdenes** (https://produccion.comofrasrl.com.ar/mantenimiento/ordenes) › tocar la orden. También se llega desde el aviso "Se creó la orden OT-xx" que aparece al firmar un control con Mal.

**Cómo nace una orden:**
- Sola, cuando un control se firma con algún punto en Mal: correctiva, prioridad alta.
- Sola, con "Avisar una falla": correctiva, prioridad alta si se pidió no usar el equipo, media si no.
- A mano, en Panel › **Registrar hallazgo**: se elige el equipo (o "General de planta"), el título, la descripción, el **tipo de trabajo** (correctiva, preventiva o mejora), la prioridad y, si se quiere, un responsable y una fecha de compromiso.

**Qué muestra la orden, de arriba hacia abajo:**
1. Resumen: estado, tipo, prioridad, equipo, quién la registró, el responsable y las fechas. Arriba a la derecha está el botón **"Informe para imprimir"**.
2. Tres indicadores: **parada del equipo** (horas), **horas-hombre** (suma de las intervenciones) y **repuestos** (cantidad de ítems).
3. **Parada del equipo**: se toca "Indicar si el equipo quedó parado", se elige Sí o No, se pone "Desde" y, si ya volvió a funcionar, "Hasta", y se toca Guardar parada.
   - Si el operador frenó el equipo desde el celular, la orden ya nace con la parada iniciada en ese momento.
   - No se aceptan fechas futuras ni un fin anterior al inicio.
4. **Repuestos usados**: repuesto, código (opcional), cantidad y unidad (unidad, juego, metro, kg o litro) › Agregar repuesto. Uno cargado por error se quita con "Quitar" y un motivo: queda tachado en el historial, no se borra.
5. **Trabajo de proveedores externos**: cuando una parte del trabajo la hizo un proveedor (ver la sección "Trabajo de proveedores externos en la orden").
6. **Registrar seguimiento**, eligiendo la acción:
   - **Iniciar trabajo**: cuando el técnico empieza.
   - **Agregar nota**: avances, con las **horas-hombre** de esa intervención. Si trabajaron 2 personas 3 horas, son 6.
   - **Trabajo realizado · cerrar y enviar a liberación**. Pide:
     - cómo se solucionó (obligatorio);
     - la **causa de la falla** (obligatoria);
     - qué la provocó (opcional);
     - qué hacer para que no se repita (opcional);
     - cuándo volvió a funcionar el equipo, si figuraba parado.
   - Asignar responsable o compromiso, y anular (solo el supervisor).
7. **Prueba de funcionamiento y liberación**: el supervisor describe la prueba y elige:
   - "Prueba satisfactoria · liberar";
   - "Prueba no satisfactoria · volver a reparación": la orden vuelve a "en proceso".
8. Fotos (estado inicial y reparación terminada) e **historial** de todo lo hecho.

**Causas para elegir:**
- Desgaste normal por uso.
- Falta de mantenimiento o lubricación.
- Mal uso u operación incorrecta.
- Rotura o golpe.
- Falla eléctrica o electrónica.
- Falla hidráulica o neumática.
- Desajuste o falta de calibración.
- Defecto de fabricación o de un repuesto.
- Causa externa (energía, clima, terceros).
- **Sin determinar**: se usa cuando no se sabe, para no inventar una causa.

**Quién puede hacer qué:**
- Parada, repuestos, trabajo de proveedores, horas, notas, iniciar y cerrar: el supervisor (sector Mantenimiento o Administrador) o el **responsable** asignado a la orden.
- Asignar, anular, editar, liberar y reabrir: solo el supervisor.
- Una orden liberada o anulada ya no admite cambios. Para corregirla, el supervisor la reabre.

**Importante:** liberar la orden no habilita el equipo. Si estaba frenado, el supervisor lo rehabilita aparte, en la ficha de la máquina ("Rehabilitar (reparado)"); la orden lo recuerda con un aviso rojo.

**Informe de la orden**: es una hoja para imprimir o guardar en PDF. Incluye:
- equipo, tipo, estado, fechas, parada y horas-hombre;
- la falla informada;
- la causa, la solución y la acción para que no se repita;
- la prueba y la liberación;
- los repuestos (los quitados aparecen tachados, con su motivo);
- los proveedores externos: qué hizo cada uno, remito y tiempo fuera de planta;
- el historial completo.

Las órdenes anteriores a esta mejora muestran "sin dato" en tipo, parada y causa.

### Ejemplo completo: el autoelevador pierde aceite

1. **07:10 · El operador**, en el control diario, marca Mal en "Fugas", elige "Pierde aceite" y tilda "No usar el equipo". Firma.
   - La app crea la OT correctiva de prioridad alta, con la parada iniciada a las 07:10, y deja el equipo frenado.
2. **08:00 · El supervisor** abre la orden desde Hallazgos y órdenes. Con "Registrar seguimiento › Asignar responsable" asigna a un técnico y pone el compromiso para hoy.
3. **08:30 · El técnico** abre la orden y elige "Iniciar trabajo" con el detalle "Se desarma el cilindro de elevación".
4. **El técnico carga los repuestos:**
   - "Retén hidráulico 40 mm", código RH-40, 2 unidades;
   - "Aceite hidráulico ISO 68", 4,5 litros.
5. **11:30 · El técnico cierra** con "Trabajo realizado · cerrar":
   - solución: "Se cambió el retén del cilindro y se repuso aceite";
   - causa: Desgaste normal por uso;
   - qué la provocó: "Retén endurecido por uso";
   - para que no se repita: "Revisar retenes en el preventivo de 500 h";
   - el equipo volvió a funcionar: 11:30;
   - horas-hombre: 3 (más 1,5 de una nota anterior).
   - La orden queda "finalizada · pendiente de liberación". La parada da 4,3 h.
6. **11:45 · El supervisor** prueba el equipo bajo carga y libera la orden con "Sin pérdidas tras 30 minutos bajo carga". Después va a la ficha del autoelevador y elige **Rehabilitar (reparado)** con su motivo.
7. **Para la auditoría**, se abre "Informe para imprimir" y queda todo en una hoja: falla, parada, causa, solución, repuestos, horas y firmas de cada paso.

## Mis tareas

**Dónde:** menú lateral › grupo Mantenimiento › **Mis tareas** (https://produccion.comofrasrl.com.ar/mantenimiento/mis-tareas). También es el primer botón, verde, de las secciones de Mantenimiento.

Responde "¿qué me toca hacer hoy?". Arriba tiene tres botones con contadores para saltar a cada parte.

1. **Mis órdenes**: las órdenes asignadas a quien entra, pendientes o en proceso. Primero las de compromiso vencido (en rojo), después por prioridad. Si el equipo está parado, lo dice.
2. **Preventivos para hacer** (solo sector Mantenimiento o Administrador): los vencidos ("Venció hace 10 días") y los que vencen en los próximos 7 días. Los ve todo Mantenimiento: el que lo hace, lo registra. Con más de 5, aparece un buscador por equipo o tarea.
3. **Para decidir** (solo sector Mantenimiento o Administrador):
   - órdenes terminadas que falta probar y liberar;
   - órdenes sin responsable;
   - controles con falla sin decisión;
   - equipos frenados.

**Registrar un preventivo hecho:** en la tarjeta, **"Registrar hecho"** abre un formulario corto ahí mismo.
- La fecha viene con la de hoy y se puede cambiar si se hizo otro día (nunca a futuro).
- "¿Qué se hizo?" es obligatorio. Si no hubo nada que comentar, el botón "Hecho según instrucciones, sin novedades" completa el texto.
- Horas y repuestos o insumos son opcionales.
- Si se tilda **"Encontré una falla"**, al guardar se abre "Registrar hallazgo" con el equipo y el título ya cargados, para crear la orden.
- Al guardar, la próxima fecha se calcula sola con la frecuencia de la tarea.

Mis tareas es para los sectores Mantenimiento y Administrador. El operador sigue usando **Control de equipos** ("Mis controles de hoy"), que es su lista de tareas.

Los preventivos que no tienen ninguna fecha no aparecen como vencidos, para no inventar. El supervisor ve un aviso gris con cuántos son y un enlace a **Datos faltantes**.

## Mis órdenes de mantenimiento (quien no es de Mantenimiento)

**Dónde:** menú lateral › grupo Operación › **Mis órdenes de mantenimiento** (https://produccion.comofrasrl.com.ar/mantenimiento/mis-ordenes). También aparece como primer botón, "Mis órdenes", en las secciones de Mantenimiento para quien no es del sector.

Es para la gente de planta que avisa fallas o a la que le asignan un trabajo, sin entrar a todo el módulo. Arriba tiene tres botones:

1. **Asignadas a mí**: las órdenes pendientes o en proceso que tienen a esa persona como responsable. Primero las de compromiso vencido, después por prioridad. Desde ahí se abre la orden para trabajarla.
2. **Las que avisé**: las fallas que esa persona avisó, con su estado en palabras simples:
   - "Recibida, todavía sin responsable";
   - "Asignada a (nombre), todavía no empezó";
   - "En reparación · (nombre)";
   - "Trabajo terminado, falta la prueba";
   - "Resuelta el (fecha)";
   - "Anulada".
   Se ven las abiertas, las que esperan la prueba y las que cambiaron en los últimos 60 días, las más nuevas primero (hasta 50).
3. **Avisar una falla**: abre "Registrar hallazgo" para avisar una falla nueva.

Quien es del sector Mantenimiento o Administrador no la ve, porque ya tiene **Mis tareas**.

## Correos a quien avisó la falla

Quien carga un hallazgo de mantenimiento recibe su propio correo, igual que en Hallazgos de calidad. Le llega a la dirección de correo que tiene en Club Comofra.

1. **Al cargarlo**: "Recibimos tu aviso OT-123", con lo que cargó, el equipo, la prioridad y el responsable, si ya tiene uno. Llega por los tres caminos:
   - Hallazgo de mantenimiento;
   - Avisar una falla, desde Control de equipos o el QR;
   - un control con puntos en Mal.
   
   En pantalla aparece "Te enviamos una copia por correo".
2. **Cuando Mantenimiento libera la orden** (prueba aprobada): "Tu aviso OT-123 quedó resuelto", con qué se hizo, la prueba y quién la liberó.
3. **Si se anula**: "Tu aviso OT-123 fue anulado", con el motivo. Si el problema sigue, hay que volver a avisarlo.

Cada correo trae enlaces a **Mis órdenes de mantenimiento** y a la orden.

No se manda el correo:
- a quien hace la acción (por ejemplo, si el supervisor anula una orden que cargó él mismo);
- al cargar, si quien avisó es también el responsable de la orden;
- a quien no tiene un correo válido en Club Comofra.

Si el envío falla, la carga se guarda igual.

El correo de asignación al responsable ya no lleva a quien avisó en copia, porque ahora recibe el suyo. Si después se reasigna la orden, la copia le sigue llegando.

## Proveedores (ABM)

**Dónde:** menú lateral › grupo ABM › **Proveedores** (https://produccion.comofrasrl.com.ar/proveedores). También hay un botón "Proveedores" en las secciones de Mantenimiento. Lo ven y lo cargan los sectores **Mantenimiento** y **Administrador**; el resto recibe "Sin acceso".

Es una lista propia de proveedores de servicios y repuestos. No se mezcla con Clientes, que es de Ventas. Más adelante la van a usar también Producción (trabajo a terceros) y Abastecimiento.

**Lista:**
- Buscador por nombre, CUIT, rubro, contacto o código, y filtro Activos / Inactivos / Todos.
- La columna **Documentos** avisa: "Falta Seguro", "Falta ART", "Seguro vencido", "ART vence pronto" o "Al día".

**Alta y edición ("Nuevo proveedor" / "Editar datos"):**
- Nombre o razón social (obligatorio), CUIT, código del sistema de gestión (opcional), rubro, persona de contacto, teléfono, correo, dirección, localidad y observaciones.
- **CUIT**: se controla el dígito verificador, se guarda como 30-12345678-9 y no se puede repetir. Si no se sabe, se deja vacío.
- **Activo sí/no**: un proveedor inactivo no aparece para trabajos nuevos, pero sus datos, documentos y trabajos quedan guardados.
- Queda registrado quién lo dio de alta y quién lo modificó por última vez.

**Ficha del proveedor:**
- Datos de contacto (el teléfono y el correo se tocan para llamar o escribir).
- **Documentos**: seguro (responsabilidad civil o accidentes personales), ART (nómina del personal), habilitación o matrícula, u otro. Cada uno con archivo (PDF o foto) o enlace, fecha de emisión y **vencimiento**.
  - Estado: Vigente, Vence pronto (30 días antes), Vencido o Sin vencimiento. Sin fecha no se inventa una.
  - **Renovar**: se carga el documento nuevo y el anterior queda en "Versiones anteriores y anulados".
  - **Anular**: pide motivo y queda guardado.
  - Si falta el seguro o la ART vigente, la ficha lo avisa arriba.
- **Trabajos realizados en la planta**: cada trabajo cargado en una orden, con la fecha, la orden, el equipo, qué hizo y el tiempo fuera de planta.

**Eliminar:** solo si el proveedor no tiene documentos ni trabajos (por ejemplo, se cargó por error). Si tiene, se pone inactivo.

**Por qué:** la ISO 9001 (8.4) pide controlar a los proveedores externos, y Higiene y Seguridad exige que quien trabaja en la planta tenga seguro y ART vigentes.

## Trabajo de proveedores externos en la orden

**Dónde:** dentro de la orden de trabajo, bloque **"Trabajo de proveedores externos"**, debajo de "Repuestos usados".

**Cómo se carga** (botón "Agregar trabajo de un proveedor"):
1. **Proveedor**: se elige de la lista de proveedores activos. Si no está, el enlace "+ Cargar un proveedor nuevo" abre el alta.
2. **Fecha del trabajo**: no se aceptan fechas futuras.
3. **Remito / N° de informe** (opcional).
4. **Qué hizo el proveedor** (obligatorio).
5. **Informe del proveedor** (PDF o foto, opcional): queda adjunto a la orden.
6. Si el equipo o la pieza **salió de la planta** (se reparó en el taller del proveedor), se tilda la casilla y se completa "Salió el" y, si ya volvió, "Volvió el".

**Después:**
- Si todavía no volvió, la orden dice "todavía no volvió". Cuando vuelve, se toca **"Registrar vuelta"** con la fecha, y queda cuántos días estuvo fuera de planta.
- Un trabajo cargado por error se quita con **"Quitar"** y un motivo: queda tachado, no se borra.
- Se puede cargar más de un trabajo por orden (por ejemplo, si intervinieron dos proveedores o hubo que rehacerlo).

**Quién lo carga:** el supervisor o el responsable de la orden, mientras no esté liberada ni anulada.

**Dónde queda:** en el historial de la orden, en el **historial completo del equipo**, en el **informe para imprimir** y en la ficha del proveedor ("Trabajos realizados en la planta").

**Por ahora no incluye:** el costo (se va a cargar más adelante, con la orden de compra) ni la evaluación del proveedor (más adelante, con fecha de próxima evaluación). Un certificado que traiga el proveedor con vencimiento (por ejemplo, una prueba hidráulica) se sube además en la ficha de la máquina, en Documentos, para que avise.

## Datos faltantes (supervisor)

**Dónde:** Panel de mantenimiento › botón **Datos faltantes** (https://produccion.comofrasrl.com.ar/mantenimiento/datos-faltantes). Solo para el sector Mantenimiento o Administrador.

Sirve para completar en tandas lo que figura "sin dato". Arriba muestra el avance con tres barras: preventivos con fecha, máquinas con tipo y máquinas con datos completos. Se puede filtrar por tipo de máquina (incluye "Sin tipo") y por número o nombre. **Cada fila se guarda sola**, sin recargar la página, y queda en el historial quién la completó.

**Pestaña "Preventivos sin fecha"**, agrupada por equipo. En cada tarea se elige una opción y se toca Guardar:
- **"Se hizo por última vez el…"**: la próxima fecha la calcula la app con la frecuencia. No acepta fechas futuras.
- **"No se sabe: hacerla por primera vez el…"**: hoy o más adelante. Es la opción cuando nadie sabe, para no inventar una fecha pasada.
- Las tareas sin frecuencia en días (por ejemplo, "Planilla específica") solo tienen la segunda opción.
- Si un equipo tiene varias tareas y nadie sabe cuándo se hicieron, **"Programar todas juntas"** les pone la misma fecha a todas.

Consejo: repartir las fechas "por primera vez" en varias semanas. Si todas quedan el mismo día, ese día aparecen todas juntas en Mis tareas.

**Pestaña "Datos de máquinas":** tipo, número de serie, modelo, año y horómetro, en una sola fila. Lo que se deja vacío queda "sin dato". El año no puede ser futuro. El horómetro es la lectura de hoy.

Si dos personas cambian lo mismo a la vez, la segunda recibe un aviso y tiene que recargar, en vez de pisar el dato.

## Cronograma mensual

**Dónde:** Panel de mantenimiento › botón **Cronograma** (https://produccion.comofrasrl.com.ar/mantenimiento/cronograma). Sector Mantenimiento o Administrador.

Es una grilla del mes: una fila por equipo y una columna por día, para ver de un vistazo qué toca y repartir la carga. Se cambia de mes con las flechas y "Ir a hoy"; se puede filtrar por tipo de máquina o buscar un equipo. En el celular la grilla arranca en el día de hoy y se desplaza de costado.

Qué muestra cada casilla:
- **✓ Hecho**: preventivo registrado ese día.
- **P Pendiente**: preventivo que vence ese día.
- **! Vencido**: preventivo que ya venció.
- **· Previsto** (con borde punteado): las próximas veces, calculadas con la frecuencia. Es una previsión, no una fecha cargada.
- **OT**: fecha de compromiso de una orden de trabajo. Las órdenes sin equipo van en la fila "General de planta".
- Sombreado: días en que el equipo estuvo parado, y los días no laborables.
- La columna **Atras.** cuenta los preventivos vencidos de meses anteriores, y la última fila, **Pendientes por día**, ayuda a ver qué días están cargados.

**Mover un preventivo de fecha:** se toca un preventivo pendiente o vencido (en la PC también se puede arrastrar a otro día del mismo equipo). Se elige la nueva fecha (de hoy en adelante) y se escribe el **motivo**, obligatorio. Queda en el historial "De dd/mm/aaaa a dd/mm/aaaa. Motivo: …" y el preventivo aparece con borde violeta como reprogramado. **Cambia solo la próxima vez**: cuando se registra hecho, la siguiente fecha vuelve a calcularse con la frecuencia.

## Indicadores

**Dónde:** Panel de mantenimiento › botón **Indicadores** (https://produccion.comofrasrl.com.ar/mantenimiento/indicadores). Sector Mantenimiento o Administrador. Tiene botón **Imprimir** para llevarlo a una reunión o a la revisión por la dirección (ISO 9001, punto 9.1).

Se elige el período: últimos 30 días, 90 días (el que viene por defecto), 12 meses o todo. Muestra:
- **Preventivos al día**: al día más los que vencen en los próximos 7 días, sobre los que tienen fecha, con una barra por estado (al día, próximos 7 días, vencidos, sin fecha). Los "sin fecha" no se cuentan como al día ni como vencidos: se completan en Datos faltantes.
- **Órdenes abiertas**, **órdenes del período** (registradas y cerradas) y **tiempo medio de cierre** en días. El tiempo medio no incluye las órdenes importadas del sistema anterior, porque no tienen ese dato.
- **Horas de parada** por fallas, y por equipo.
- **Horas-hombre** de las órdenes y los preventivos.
- **Controles firmados**, y cuántos tuvieron algún punto en Mal.
- **Equipos frenados hoy**.
- **Causas de las fallas**, de las órdenes cerradas. Las que se cerraron antes de que la app pidiera la causa figuran como "Sin dato".
- **Equipos con más órdenes**, que muestra las fallas que se repiten, y **repuestos más usados**.

Abajo, "Cómo se calcula" explica cada número. Nada se estima: lo que no se cargó figura como sin dato. Las órdenes anuladas no se cuentan.

## Operadores habilitados (autoelevador)

En Panel › Operadores el supervisor carga, por cada usuario:
- si está habilitado,
- la fecha de capacitación,
- el vencimiento de la revalidación anual,
- el apto médico,
- la credencial.

Colores: verde = vigente · amarillo = vence en 30 días · rojo = vencido · gris = sin dato.

Reglas:
- Si algo está **vencido**, la app no deja completar el control.
- Si está **sin dato**, avisa pero deja completarlo.

## Configuración (supervisor)

Todo se arma en Mantenimiento › Configuración, sin programador:

- **Tipo de máquina**: agrupa máquinas iguales, por ejemplo Autoelevador. Se asigna en la ficha de cada máquina.
- **Tipo de registro**: control diario del operador, revisión por profesional, preventivo, correctivo. Define:
  - si es obligación legal y qué norma,
  - quién lo completa (operador, mantenimiento o profesional externo),
  - cada cuánto (inicio de turno, días, meses u horas de uso),
  - si exige firma, adjunto u operador habilitado.
- **Checklist**: la lista de puntos a revisar, asignada a una máquina o a un tipo de máquina.

**Puntos de control (como en Calidad)**: se abre el checklist y aparece una lista con "Nuevo punto" y "Editar" en cada fila. Cada punto tiene:
- el texto corto que el operador lee en grande,
- el orden,
- el tipo de respuesta: Bien/Mal/No aplica, medición con unidad y rango, o texto corto,
- las **fallas frecuentes**: una por renglón, hasta 12, de 60 letras cada una; siempre se agrega "Otro",
- la ayuda: qué mirar, por qué se pide y la fuente,
- si es obligatorio y si es legal.

**Revisiones (como en Calidad)**:
- Solo se edita el borrador. Al guardar el primer cambio sobre un checklist vigente, el sistema prepara solo una copia de trabajo.
- Al terminar, abajo se usa **"Publicar como vigente"** con un motivo. Queda registrado quién preparó y quién aprobó, y la revisión anterior pasa a obsoleta.
- Cada control guarda la revisión exacta que usó: los controles viejos no cambian.
- Si se cambia "es ley" o la periodicidad de un tipo de registro, se crea una revisión nueva en borrador que hay que revisar y publicar.

## QR en cada equipo

- Cualquier equipo puede tener QR: un autoelevador, un puente grúa, una camioneta.
- Se genera desde la ficha de la máquina › "Código QR para el celular" › **Generar QR**.
- Con **Imprimir etiqueta** se imprime la etiqueta, que lleva el nombre, el código y el QR, y se pega a la vista del operador. Desde Control de equipos, "Imprimir etiquetas QR" imprime varias juntas.
- Si una etiqueta se pierde o se copia, **Quitar QR** la invalida y se puede generar una nueva.

## Ficha de máquina

Reúne:
- los datos: tipo, modelo, serie, año, horómetro;
- el código QR;
- los manuales y documentos: link o PDF, con quién lo emitió, fecha de emisión y vencimiento;
- los controles vigentes, con su botón Completar;
- los últimos controles;
- la habilitación de uso (frenado, en reparación o habilitado), con el historial de decisiones.

Arriba de la ficha está el botón **Historial completo del equipo**.

**Documentos con vencimiento** (certificados, habilitaciones, pruebas hidráulicas, mediciones de puesta a tierra):
- Al **Agregar documento o link** se pueden cargar "Emitido por", "Fecha de emisión" y "Vence". Si el documento no vence (manual, despiece), "Vence" queda vacío.
- Si tiene vencimiento, muestra su estado: **Vigente**, **Vence pronto** (30 días antes) o **Vencido**. Los vencidos y los que vencen pronto aparecen primero.
- **Renovar**: se carga el documento nuevo (link o archivo, con su nueva fecha de vencimiento). El anterior no se borra: queda en "Versiones anteriores y anulados", con la fecha y quién lo reemplazó.
- Un documento cargado por error o que ya no sirve no se borra: se **anula** con un motivo.
- Los documentos que ya estaban cargados antes del 29/12/2026 quedan "sin vencimiento" hasta que alguien los renueve con fecha. No se inventa una.
- Cargar, renovar y anular documentos es solo para el sector Mantenimiento o Administrador.

## Historial del equipo

**Dónde:** ficha de la máquina › **Historial completo del equipo** (/mantenimiento/maquinas/{número}/historial).

Es la "hoja de vida" del equipo: todo lo que le pasó, en una sola lista, del más nuevo al más viejo, agrupado por día:
- **Preventivos** registrados (y los reprogramados en el Cronograma); los anulados se ven tachados.
- **Órdenes de trabajo**: cuándo se abrieron y cada paso (planificada, iniciada, terminada, prueba aprobada o no, anulada, reabierta, notas).
- **Controles** con checklist: Todo OK, con fallas o anulado.
- **Habilitación de uso**: cuándo se frenó el equipo y cada decisión del supervisor.
- **Documentos**: cargados, renovados, anulados y vencidos sin renovar.
- **Datos del equipo**: QR generado o quitado, datos completados.

Arriba hay botones para filtrar por tipo (cada uno con su cantidad) y fechas **Desde** y **Hasta**. **Imprimir** saca una versión limpia, para una auditoría o para mostrarle a un proveedor.

Solo figura lo que se cargó en el sistema: lo que no tiene hora sale sin hora y no se estima nada. Las órdenes viejas importadas del Excel salen en su fecha real de inicio, con la aclaración "cargada el 15/11/2026". Lo puede ver cualquier usuario, pero solo para consultar.

## Registro, informe y corrección

- **Registro de controles**: está en Control de equipos, con paginador. Los filtros están en el desplegable "Filtros": máquina, checklist, quién firmó, resultado, estado y fechas. Cada fila tiene **Ver** e **Informe**.
- **Informe**: listo para imprimir o guardar en PDF. Muestra equipo, fecha y hora, horómetro, resultado, cada punto con lo marcado y lo observado, la revisión del checklist y la firma.
- **Corregir este control**, solo el supervisor, con motivo:
  - El original queda anulado ("Corrección: motivo").
  - Se abre una copia en borrador con las mismas respuestas para corregir y volver a firmar.
  - Si había orden de trabajo, la corrección sigue en esa misma orden; no se duplica.
- **Anular**, con motivo: queda en el historial marcado como anulado.
- Nada se borra: todo tiene historial de quién hizo qué y cuándo.

## Tablero de alertas (Panel de mantenimiento, arriba de todo)

- Equipos frenados o en reparación.
- Controles que esperan la decisión del supervisor.
- Fallas repetidas: equipos con puntos en Mal en los últimos 30 días y sus 3 fallas más frecuentes.
- Controles del operador que tocaban hoy y no se hicieron.
- Órdenes de prioridad alta abiertas.
- Operadores con fechas vencidas o por vencer.
- **Documentos de equipos por vencer**: documentos vencidos (en rojo) o que vencen en los próximos 30 días, solo de equipos activos.
- **Documentos de proveedores por vencer**: seguro, ART y demás documentos vencidos (en rojo) o que vencen en los próximos 30 días, solo de proveedores activos.

Cada alerta lleva a la pantalla donde se resuelve.

## Producción, Ventas y Exportaciones (novedades del 31/12/2026)

Esta parte resume lo nuevo fuera de Mantenimiento. Para otras dudas de planificación, avances o calidad de los implementos, sugerí consultar al responsable de Producción o de Calidad.

### Tablero: tarjetas de planes por etapa

El Tablero (pantalla de inicio de Producción, https://produccion.comofrasrl.com.ar/dashboard) tiene una tarjeta por etapa (Lanzado, Corte, Plegado, etc.). Desde el 31/12/2026 cada etapa muestra la **lista de planes**:
- Primero los planes que ya arrancaron, ordenados por **cuándo arrancó la producción** (la primera fecha real de inicio de cualquier etapa del plan o de sus unidades). Al lado dice "desde dd/mm".
- Al final los que todavía no empezaron, por número de plan, con la leyenda "sin empezar".
- Se ven hasta 4 planes por etapa; si hay más, dice "y N más…".
- La **etiqueta verde** al lado del número es "con venta / unidades": por ejemplo 2/4 quiere decir que 2 de las 4 unidades del plan en esa etapa están vendidas o reservadas. Gris si ninguna tiene venta. Pasando el mouse se ve el detalle.

### Entregar una unidad sin tener la calidad cargada (regla provisoria)

Mientras no esté definido quién carga los controles de calidad, **la entrega no se frena por calidad**:
- Para registrar la entrega hace falta: las etapas de producción anteriores completas (hasta Terminado) y una **venta confirmada** con la unidad reservada o asignada. **No** hace falta OK Calidad ni los controles obligatorios.
- Dónde: en el plan › unidades › botón **Entrega** del chasis, o en la ficha del chasis › **Control de entrega y fotos**, o desde Producción móvil.
- Si al chasis le falta la calidad, la pantalla de entrega lo avisa en azul ("Calidad pendiente") y deja entregar igual.
- Calidad puede cargar los controles y cerrar **OK Calidad después de la entrega**; el chasis sigue figurando como entregado.

**Aviso en el Tablero:** arriba aparece en rojo, plegado, **"Controles de calidad pendientes en unidades entregadas · N"**. Al abrirlo ("Ver detalle") se ve cada chasis entregado al que le falta OK Calidad o algún control obligatorio: plan, chasis, producto, fecha de entrega, qué falta y el botón **Cargar calidad**. Solo cuenta las unidades con la entrega registrada en la app (no el historial viejo). La idea es que para una auditoría quede todo completo.

### Cambiar el producto de un plan

Si un plan cambia de producto antes de empezar (el cliente pidió otro modelo): pantalla de unidades del plan › **Cambiar producto**. Se elige el producto nuevo y el **motivo** (obligatorio). Queda registrado quién, cuándo y por qué, y se ve la lista de cambios.
- Solo se puede si esa línea del plan **todavía no tiene unidades generadas**, el plan no está anulado y el producto nuevo está activo y no está ya en el plan.
- Las fechas de las etapas del plan **no se recalculan** solas: hay que revisarlas.

### Gantt por sector

Desde el 30/12/2026 el Gantt (https://produccion.comofrasrl.com.ar/planificacion/gantt) **no muestra el sector Mezanizado**. Sus avances se siguen cargando y se ven en las tarjetas del Tablero.

### Ventas › Stock disponible para la venta

Menú › Ventas › **Stock** (https://produccion.comofrasrl.com.ar/ventas/stock). Es una tabla parecida a la dinámica "Stock_Planificado" del Excel:
- Filas: **Familia › Producto (nombre · código) › Plan**, que se abren y cierran con +/−. Abre con familias y productos a la vista y los planes cerrados. Cada plan tiene un link a sus unidades.
- Cuenta como disponible la unidad **sin venta (ni reservada ni asignada) y sin cliente**. No cuenta entregadas, canceladas ni planes anulados. Si una venta se anula, sus unidades vuelven al stock.
- Cada chasis se ubica según su **entrega estimada**, la misma que se ve en el chasis: si la fecha prevista ya pasó, se recalcula desde hoy más el plazo del producto (días hábiles, sin fines de semana ni días no laborables). Es la misma lógica que usaba la planilla de Excel.
- Columnas: **Disponible ya** (con OK Calidad cerrado y sin demoras activas: lista para entregar), las semanas (abre **por semana**; con el botón **Por mes** se agrupa por mes), **Más adelante** (después del período), **Sin fecha** (el producto no tiene plazo cargado en Plazos y calendario) y **Total**.
- **Solo se muestran las semanas y meses que tienen unidades**, según los filtros.
- Filtros (contraídos): familia, producto, número de plan, desde y hasta. Por defecto: desde la semana actual hasta el fin del tercer mes siguiente.
- Pasando el mouse por un número se ven los chasis. Las semanas empiezan el lunes y se numeran como NUM.DE.SEMANA(fecha; 2) de Excel.

### Exportaciones para Excel (Power Query) y Power BI

Menú › ABM › **Exportaciones** (https://produccion.comofrasrl.com.ar/exportaciones). Solo la ve el sector Administrador. Hay dos exportaciones en CSV (separador ";", coma decimal, fechas AAAA-MM-DD; una celda vacía es "sin dato"):
- **Unidades**: una fila por chasis de todos los planes. Plan (número, estado, fecha, mes, fin planificado), chasis, serie, estado, color, código, producto, familia, UE, venta (Vendida / Reservada / Sin venta; "Sin dato" en entregadas viejas sin venta cargada), número y fecha de venta, entrega pactada, cliente, etapa actual, fecha planificada y real de cada etapa, entrega estimada y fecha de entrega.
- **Avances**: una fila por chasis y etapa registrada. Etapa, alcance (Plan o Unidad), estado, inicio y fin planificados y reales, duración y **atraso en días hábiles**, y la situación: A tiempo, Terminada con atraso, Terminada antes, Vencida, En plazo, Sin plan, Anulada o Sin registrar (entregada). Las etapas del plan (Corte, Plegado…) se repiten en cada unidad con alcance "Plan": para contar planes, filtrar por alcance.

**Cómo conectarlo:** Excel y Power BI no pueden iniciar sesión, así que usan un **link de acceso** con una clave de solo lectura:
1. En Exportaciones › Links de acceso, escribir un nombre (por ejemplo "Excel Productividad desde Pintura") › **Generar link**.
2. Copiar los links (uno de Unidades y otro de Avances, con la misma clave). **Se muestran una sola vez.**
3. Excel: Datos › Obtener datos › De otras fuentes › **Desde la web** › pegar el link › acceso **Anónimo** › Cargar. Para traer lo último: Datos › **Actualizar todo**. Power BI: Obtener datos › **Web**, igual.
4. En la página se ven los usos y el último uso de cada link. **Revocar** lo corta en el momento. Si quien lo generó deja de ser Administrador, el link deja de andar.

Quien tenga el link puede bajar los datos sin entrar a la app: no se comparte fuera de la empresa.

## Estado actual (31/12/2026)

- El módulo está instalado en Producción.
- Hay cargados 10 tipos de máquina con 124 máquinas asignadas, 9 tipos de registro y 9 checklists.
- **Todos los checklists siguen en borrador**, incluido "Control diario de autoelevador". Por eso todavía no aparecen controles para completar.
- El autoelevador 1300 ya tiene su QR generado.
- La **orden de trabajo completa** está en Producción desde el 27/12/2026. Incluye tipo, parada, repuestos, horas-hombre, causa obligatoria al cerrar e informe para imprimir.
- **Mis tareas** y **Datos faltantes** están en Producción desde el 27/12/2026.
- **Cronograma mensual** e **Indicadores** quedaron terminados el 29/12/2026.
- **Acceso por sector** (29/12/2026): cada usuario ve solo lo de su sector de Club Comofra y el menú se contrae por grupo. Antes de usarlo hay que revisar los sectores asignados a cada persona.
- **Mis órdenes de mantenimiento**, **Historial del equipo** y **Documentos con vencimiento** quedaron terminados el 29/12/2026.
- **Correo a quien avisó la falla** (29/12/2026): le llega al cargarla, cuando se resuelve y si se anula.
- **Proveedores** (ABM con seguro y ART con vencimiento) y **trabajo de proveedores externos en la orden** quedaron terminados el 30/12/2026. Todavía no hay proveedores cargados: hay que cargarlos antes de usarlo.
- Otros cambios de la app del 30/12/2026, fuera de Mantenimiento: el Gantt por sector ya no muestra el sector Mezanizado (sus avances se siguen cargando y viendo en el Tablero), y en un plan se puede **cambiar el producto** con motivo mientras ese producto no tenga unidades generadas.
- Cambios del 31/12/2026, fuera de Mantenimiento: tarjetas del Tablero con los planes ordenados por arranque y la etiqueta verde de unidades con venta; **entrega sin exigir calidad** (regla provisoria) con el aviso rojo de calidad pendiente en el Tablero; **Ventas › Stock**; y **Exportaciones** de Unidades y Avances para Excel y Power BI. Falta la exportación de Planes (una fila por plan y producto).
- Para más adelante, ya definido: evaluación de proveedores (con fecha de próxima evaluación) e informe del proveedor; costos con la orden de compra; catálogo de repuestos con "¿Lleva stock? Sí/No"; y un módulo de Abastecimiento (requerimiento › orden de compra › informe de recepción › stock, con el consumo descontado desde la orden de trabajo).
- De unos 465 preventivos, la mayoría (alrededor de 406) todavía no tiene fecha: se completan en Datos faltantes. Las máquinas todavía no tienen cargados serie, modelo, año ni horómetro.

Próximos pasos:
1. Publicar el checklist del autoelevador.
2. Generar e imprimir los QR.
3. Habilitar operadores y cargar sus fechas.
4. Hacer una primera prueba en el celular.
5. Confirmar las normas con Higiene y Seguridad.
6. Completar en Datos faltantes las fechas de los preventivos y el tipo de las máquinas que no lo tienen.
7. Cargar los proveedores habituales con su seguro y ART.
8. Explicar a los operadores.

**Próximas fases:**
- Fase 2: ya están hechos la orden de trabajo completa, "Mis tareas" y "Datos faltantes". Falta la habilitación de operadores por tipo de máquina, que se hará cuando se publique algún checklist de otro tipo (por ejemplo, puente grúa o izaje).
- Fase 3: el cronograma mensual ya está hecho. Falta el catálogo de repuestos; el stock va con el módulo de Abastecimiento.
- Fase 4: los indicadores ya están hechos. Falta la ayuda dentro de la app.

El QR, el tablero de alertas, el acceso por sector, Mis órdenes de mantenimiento, el historial del equipo, los documentos con vencimiento, el correo a quien avisó la falla, Proveedores y el trabajo de proveedores externos en la orden se adelantaron y ya están hechos.

## Preguntas frecuentes

- **El QR no me lleva a ningún control.** El checklist no está publicado, o el equipo está frenado, en reparación o inactivo; la app dice cuál es el motivo. Hay que publicar en Configuración › checklist › Publicar como vigente.
- **No veo mi equipo en "Mis controles de hoy".** El checklist no está publicado o el equipo no tiene el tipo de máquina asignado. Avisá a Mantenimiento.
- **No me deja completar el control.** Puede que tengas una fecha vencida (capacitación, revalidación, apto médico o credencial), o que el equipo esté frenado. Consultá al supervisor.
- **Me quedé sin señal.** Seguí marcando: queda guardado en el celular. Firmás cuando vuelva la señal.
- **El horómetro no se ve.** Dejalo vacío.
- **Me equivoqué en un control ya firmado.** Pedile al supervisor que use "Corregir este control" con el motivo.
- **¿Por qué no hay "Todo OK"?** Porque cada punto se tiene que mirar de verdad; eso es lo que hace válido el registro.
- **¿Quién puede rehabilitar un equipo frenado?** El supervisor (sector Mantenimiento o Administrador), con un motivo.
- **¿Cómo agrego o cambio un punto del checklist?** Configuración › abrir el checklist › Nuevo punto o Editar, y después "Publicar como vigente".
- **No me deja cerrar la orden.** Falta elegir la causa (si no se sabe, va "Sin determinar") o, si el equipo figuraba parado, falta indicar cuándo volvió a funcionar.
- **Cargué mal un repuesto.** Tocá "Quitar" en ese repuesto y escribí el motivo. Queda tachado en el historial y se carga de nuevo bien.
- **No veo los botones de parada ni de repuestos en la orden.** La orden está liberada o anulada, o no sos el supervisor ni el responsable de la orden.
- **Liberé la orden pero el equipo sigue frenado.** Es así a propósito: el supervisor lo rehabilita en la ficha de la máquina con "Rehabilitar (reparado)".
- **¿Cómo cuento las horas-hombre?** Personas por horas trabajadas en cada intervención: 2 personas durante 3 horas son 6.
- **¿Dónde saco el informe de una orden?** Abrí la orden y tocá "Informe para imprimir", arriba a la derecha. Desde ahí se imprime o se guarda en PDF.
- **¿Qué tengo que hacer hoy?** Entrá a Mantenimiento › **Mis tareas**: están tus órdenes, los preventivos vencidos o de esta semana y, si sos supervisor, lo que espera tu decisión.
- **"Mis órdenes" está vacío.** No tenés órdenes asignadas. El supervisor las asigna desde la orden con "Registrar seguimiento › Asignar responsable"; las que no tienen responsable le aparecen al supervisor en "Para decidir".
- **Un preventivo dice "Venció hace 1505 días".** El último registro es muy viejo. Si la tarea se hizo y no se registró, cuando se vuelva a hacer se toca "Registrar hecho" con la fecha real, y la lista se va depurando sola.
- **Hice un preventivo y encontré una falla.** En "Registrar hecho" tildá "Encontré una falla": al guardar se abre la orden con el equipo ya cargado.
- **Un preventivo no aparece en Mis tareas.** Puede que no tenga fecha (cargala en Datos faltantes), que esté al día (vence en más de 7 días) o que la máquina esté inactiva.
- **No sé cuándo se hizo un preventivo por última vez.** En Datos faltantes elegí "No se sabe: hacerla por primera vez el…" y poné una fecha de hoy en adelante. No inventes una fecha pasada.
- **Me equivoqué al registrar un preventivo.** Alguien del sector Mantenimiento o Administrador lo anula: en la ficha de la máquina, en el historial de intervenciones, se usa "Anular registro por error" con el motivo. Queda guardado y se recalcula la próxima fecha.
- **Necesito pasar un preventivo para otro día.** En Mantenimiento › Cronograma, tocá el preventivo (o arrastralo en la PC), elegí la nueva fecha y escribí el motivo. Cambia solo esa vez.
- **En el Cronograma hay casillas con borde punteado.** Son previsiones según la frecuencia, no fechas cargadas. Las que cuentan son las pendientes (P) y vencidas (!).
- **No puedo mover un preventivo a otro equipo.** Es así: cada preventivo es de su equipo. Solo se mueve de día.
- **¿Cuántos preventivos tenemos al día?** Mirá Mantenimiento › Indicadores › "Preventivos al día". Si aparecen muchos "sin fecha", hay que completarlos en Datos faltantes.
- **En Causas de las fallas dice "Sin dato".** Son órdenes cerradas antes de que la app pidiera la causa. No se completan a ojo.
- **Me aparece "Sin acceso".** Esa pantalla es de otro sector. Pedile al administrador que te asigne el sector en Club Comofra.
- **No veo el grupo Mantenimiento en el menú.** No tenés el sector Mantenimiento. Igual podés avisar una falla (Operación › Hallazgo de mantenimiento) y completar controles (Operación › Control de equipos).
- **El menú tiene grupos cerrados.** Tocá el título del grupo para abrirlo o cerrarlo.
- **¿Puedo usar el usuario de un compañero?** No. La firma es personal, y un usuario compartido invalida el registro.
- **Avisé una falla, ¿cómo sé qué pasó?** Entrá a Operación › **Mis órdenes de mantenimiento** › "Las que avisé". Cada una dice en qué está: recibida, asignada, en reparación, falta la prueba o resuelta.
- **Avisé una falla y no me llegó el correo.** Revisá spam y que tu correo esté bien cargado en Club Comofra. Si sos el responsable de esa orden, no te llega el de "Recibimos tu aviso". Igual podés ver el estado en Mis órdenes de mantenimiento.
- **¿Me avisan cuando se arregla lo que avisé?** Sí. Cuando Mantenimiento libera la orden te llega "Tu aviso quedó resuelto", con lo que se hizo. Si la anulan, te llega el motivo.
- **No veo "Mis órdenes de mantenimiento" en el menú.** Sos del sector Mantenimiento o Administrador: usá **Mis tareas**, que tiene tus órdenes y más.
- **¿Dónde veo todo lo que le pasó a un equipo?** En la ficha de la máquina › **Historial completo del equipo**. Se puede filtrar por tipo y fechas, e imprimir.
- **En el historial una orden vieja dice "cargada el 15/11/2026".** Es del historial importado del Excel: la fecha que se muestra es la real de inicio y la aclaración dice cuándo se cargó en la app.
- **Renové un certificado, ¿se perdió el anterior?** No. Queda en la ficha, en "Versiones anteriores y anulados", y en el historial del equipo.
- **Un documento viejo no muestra si vence.** Se cargó sin fecha de vencimiento. Tocá **Renovar**, volvé a subirlo y poné la fecha "Vence": desde ahí avisa.
- **¿Cuándo avisa que vence un documento?** 30 días antes, en el tablero de alertas del Panel de mantenimiento; cuando ya venció, en rojo.
- **¿Se pueden cargar los trabajos de un proveedor externo?** Sí, desde el 30/12/2026: en la orden de trabajo, bloque "Trabajo de proveedores externos" (ver más abajo).

- **¿Dónde cargo un proveedor?** Menú › ABM › Proveedores › Nuevo proveedor. Lo pueden hacer los sectores Mantenimiento y Administrador.
- **El CUIT no me deja guardar.** Revisá los 11 números: la app controla el dígito verificador. Si no lo sabés, dejalo vacío y completalo después.
- **¿Cómo cargo el seguro o la ART del proveedor?** En su ficha › Agregar documento: elegí el tipo, subí el PDF o la foto y poné la fecha "Vence". Avisa 30 días antes en el panel de Mantenimiento.
- **Llegó la póliza nueva, ¿borro la vieja?** No. Tocá "Renovar" en el documento actual y subí el nuevo: el anterior queda guardado como versión anterior.
- **Un proveedor ya no trabaja con nosotros.** Editá sus datos y destildá "Proveedor activo". No se borra: quedan sus documentos y trabajos.
- **¿Dónde anoto que el compresor lo arregló un proveedor?** En la orden de trabajo › Trabajo de proveedores externos › Agregar trabajo de un proveedor. Elegí el proveedor, escribí qué hizo y subí su informe.
- **El equipo se fue al taller del proveedor.** Al cargar el trabajo tildá "salió de la planta" y poné "Salió el". Cuando vuelva, tocá "Registrar vuelta" en ese trabajo.
- **No me aparece el proveedor en la orden.** No está cargado o está inactivo. Cargalo o activalo en ABM › Proveedores.
- **¿Dónde veo todo lo que hizo un proveedor?** En su ficha, en "Trabajos realizados en la planta".
- **¿Se carga lo que cobró el proveedor?** Todavía no. El costo se va a cargar más adelante, con la orden de compra.
- **Tengo el sector Administrador y no puedo editar.** Revisá en Club Comofra que el sector y su asignación estén activos y sean de tu misma empresa. Si es así y sigue sin dejarte, avisá al responsable de la app.

- **¿Por qué en la tarjeta Lanzado el primer plan no es el de número más bajo?** Porque se ordenan por cuándo arrancó la producción (la primera fecha real de inicio). Los que no empezaron van al final, por número.
- **¿Qué es el número verde al lado del plan en el Tablero?** Unidades con venta (vendidas o reservadas) sobre las unidades de ese plan en esa etapa. Por ejemplo 2/4.
- **Quiero entregar un chasis y no tiene los controles de calidad.** Se puede: por ahora la entrega pide las etapas de producción completas hasta Terminado y la venta confirmada, no la calidad. El chasis queda en el aviso rojo del Tablero hasta que Calidad complete sus controles.
- **No me deja entregar.** Falta alguna etapa de producción anterior (la pantalla dice cuál) o la unidad no tiene una venta confirmada con reserva vigente. Pedile a Ventas que confirme la venta y asigne el chasis.
- **¿Calidad puede cargar los controles de un chasis ya entregado?** Sí. Cuando quedan aprobados (o "no aplica") todos los controles obligatorios, OK Calidad se cierra solo; el chasis sigue como entregado.
- **El aviso rojo de calidad pendiente tiene muchos chasis.** Son entregas registradas en la app a las que les falta OK Calidad o algún control obligatorio. Se van yendo solos cuando Calidad los completa con "Cargar calidad".
- **¿Cómo cambio el producto de un plan?** En la pantalla de unidades del plan › Cambiar producto, con el motivo. Solo si esa línea todavía no tiene unidades generadas.
- **En Ventas › Stock no aparece un chasis.** Está reservado o asignado a una venta, tiene cliente, ya se entregó, está cancelado o su plan está anulado. Las reservas no cuentan como stock.
- **En Stock un producto está en "Sin fecha".** El producto no tiene plazo cargado en ABM › Plazos y calendario. Con el plazo cargado pasa a su semana.
- **En Stock faltan semanas.** Es a propósito: solo se muestran las semanas y meses que tienen unidades disponibles con esos filtros.
- **¿Qué es "Disponible ya" en Stock?** Unidades sin venta que ya tienen OK Calidad y no tienen demoras activas: listas para entregar.
- **¿Cómo conecto mi Excel o Power BI a la app?** Menú › ABM › Exportaciones › Generar link, y en Excel: Datos › Obtener datos › Desde la web › pegar el link › Anónimo. Lo puede hacer el sector Administrador.
- **Perdí el link de la exportación.** No se puede volver a ver: revocalo en Exportaciones y generá otro. En Excel se cambia en Datos › Consultas y conexiones › editar la consulta › Origen.
- **El Excel dice que no puede acceder al link (403).** El link fue revocado o quien lo generó ya no es Administrador. Hay que generar uno nuevo.
- **¿Para Avances necesito otro link?** No: la misma clave sirve. Cambiá "unidades.csv" por "avances.csv" en el link.
- **En la exportación de Avances muchas etapas dicen "Sin plan".** Son etapas sin fecha planificada cargada (hoy la mayoría de las etapas del chasis, salvo Pintura). No es un error.
- **En la exportación una unidad entregada dice "Sin dato" en Venta.** Es del historial importado: se entregó, pero la venta no está cargada en la app.
