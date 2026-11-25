<script>
(() => {
    const formulario = document.getElementById('planificacion-plan');
    if (!formulario) return;
    const boton = document.getElementById('guardar-planificacion');
    const estado = document.getElementById('estado-planificacion');
    const fechas = Array.from(document.querySelectorAll('[data-fecha-planificada]'));
    let enviando = false;
    const actualizar = () => {
        const modificadas = new Set();
        fechas.forEach(campo => {
            const inicio = campo.name.endsWith('[fecha_inicio_planificada]');
            const original = formulario.elements.namedItem(`etapas[${campo.dataset.etapa}][${inicio ? 'inicio_original' : 'fin_original'}]`);
            const cambiado = campo.value !== original.value;
            campo.classList.toggle('border-primary', cambiado);
            if (cambiado) modificadas.add(campo.dataset.etapa);
        });
        estado.textContent = modificadas.size ? `${modificadas.size} etapas con cambios sin guardar.` : 'No hay cambios pendientes.';
    };
    fechas.forEach(campo => campo.addEventListener('input', actualizar));
    formulario.addEventListener('submit', evento => {
        if (enviando) { evento.preventDefault(); return; }
        if (evento.defaultPrevented) return;
        enviando = true;
        boton.disabled = true;
        boton.textContent = 'Guardando planificacion...';
    });
    window.addEventListener('pageshow', () => {
        enviando = false;
        boton.disabled = false;
        boton.textContent = 'Guardar toda la planificacion';
        actualizar();
    });
    actualizar();
})();
</script>
