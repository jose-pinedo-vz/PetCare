(() => {
    document.querySelectorAll('[data-grafica-vista]').forEach((boton) => {
        boton.addEventListener('click', () => {
            const grupo = boton.closest('[data-grafica-grupo]');
            if (!grupo) return;

            const vista = boton.dataset.graficaVista;
            grupo.querySelectorAll('[data-grafica-vista]').forEach((opcion) => {
                const activa = opcion === boton;
                opcion.classList.toggle('activa', activa);
                opcion.setAttribute('aria-pressed', String(activa));
            });
            grupo.querySelectorAll('[data-grafica-panel]').forEach((panel) => {
                const ocultar = panel.dataset.graficaPanel !== vista;
                panel.hidden = ocultar;
                panel.style.display = ocultar ? 'none' : '';
            });
        });
    });

    document.querySelectorAll('[data-grafica-vista].activa').forEach((boton) => boton.click());
})();
