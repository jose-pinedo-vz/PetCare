// Hotel: pestanas (Hotel / Detalles hotel) y acciones de Detalles hotel
document.addEventListener('DOMContentLoaded', () => {
    // ---------- Pestanas ----------
    const pestanas = [
        { enlace: document.getElementById('pestanaHotel'), panel: document.getElementById('panel-hotel') },
        { enlace: document.getElementById('pestanaDetalles'), panel: document.getElementById('panel-detalles') }
    ];

    function activarPestana() {
        const indiceActivo = window.location.hash === '#detalles' ? 1 : 0;
        pestanas.forEach(({ enlace, panel }, indice) => {
            if (!enlace || !panel) return;
            const activa = indice === indiceActivo;
            enlace.classList.toggle('activa', activa);
            if (activa) enlace.setAttribute('aria-current', 'page');
            else enlace.removeAttribute('aria-current');
            panel.hidden = !activa;
        });
    }
    window.addEventListener('hashchange', activarPestana);
    activarPestana();

    // ---------- Acciones ----------
    const modalJaula = document.getElementById('modal-nueva-jaula');
    const csrf = modalJaula ? modalJaula.dataset.csrf : '';
    const mensaje = document.getElementById('mensaje-detalles-hotel');

    const mostrarMensaje = (texto, esError) => {
        if (!mensaje) return;
        mensaje.textContent = texto;
        mensaje.className = esError ? 'msg-error' : 'msg-success';
        mensaje.hidden = false;
        mensaje.scrollIntoView({ block: 'nearest' });
    };

    const enviar = async (datos) => {
        const respuesta = await fetch('../controllers/hotel_acciones.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ...datos, csrf })
        });
        let resultado = {};
        try {
            resultado = await respuesta.json();
        } catch (e) {
            resultado = {};
        }
        if (!respuesta.ok || !resultado.exito) {
            throw new Error(resultado.mensaje || 'No fue posible completar la acción.');
        }
        return resultado;
    };

    // Recarga y se queda en Detalles hotel mostrando el resultado
    const recargarConMensaje = (texto) => {
        try {
            sessionStorage.setItem('mensajeDetallesHotel', texto);
        } catch (e) {}
        window.location.hash = '#detalles';
        window.location.reload();
    };
    try {
        const guardado = sessionStorage.getItem('mensajeDetallesHotel');
        if (guardado) {
            sessionStorage.removeItem('mensajeDetallesHotel');
            mostrarMensaje(guardado, false);
        }
    } catch (e) {}

    document.querySelectorAll('[data-detalle-accion]').forEach((boton) => {
        boton.addEventListener('click', async () => {
            const accion = boton.dataset.detalleAccion;
            const extra = {};
            // Venta: pide el precio
            if (accion === 'detalle_adopcion' && boton.dataset.destino === 'venta') {
                const precio = window.prompt('Precio de venta de ' + (boton.dataset.mascota || 'la mascota') + ' ($):', '');
                if (precio === null) {
                    return;
                }
                extra.destino = 'venta';
                extra.precio = precio.trim();
            }
            const destino = extra.destino === 'venta' ? 'venta' : 'adopción';
            if (accion === 'detalle_adopcion'
                && !window.confirm('¿Pasar a ' + (boton.dataset.mascota || 'la mascota') + ' a ' + destino + '? El dueño ya no podrá recogerla en el sistema.')) {
                return;
            }
            boton.disabled = true;
            try {
                const r = await enviar({ accion, id: Number(boton.dataset.id), ...extra });
                recargarConMensaje(r.mensaje || 'Listo.');
            } catch (error) {
                mostrarMensaje(error.message, true);
                boton.disabled = false;
            }
        });
    });

    // Fallecimiento
    const modalFallecida = document.getElementById('modal-fallecida');
    const causa = document.getElementById('causa-fallecida');
    const textoModal = document.getElementById('texto-modal-fallecida');
    const errorModal = document.getElementById('mensaje-modal-fallecida');
    const botonConfirmar = document.getElementById('btn-confirmar-fallecida');
    let idFallecida = 0;

    const errorFallecida = (texto) => {
        errorModal.textContent = texto;
        errorModal.className = 'msg-error';
        errorModal.hidden = !texto;
    };

    document.querySelectorAll('[data-detalle-fallecida]').forEach((boton) => {
        boton.addEventListener('click', () => {
            idFallecida = Number(boton.dataset.id);
            textoModal.textContent = 'Mascota: ' + (boton.dataset.mascota || '') + ' (HT-' + idFallecida + ')';
            causa.value = '';
            errorFallecida('');
            botonConfirmar.disabled = false;
            modalFallecida.showModal();
            causa.focus();
        });
    });
    if (modalFallecida) {
        modalFallecida.querySelectorAll('[data-cerrar-fallecida]').forEach((b) => b.addEventListener('click', () => modalFallecida.close()));
        botonConfirmar.addEventListener('click', async () => {
            const texto = causa.value.trim();
            if (texto.length < 10 || texto.length > 500) {
                errorFallecida('Escribe cómo o por qué falleció (de 10 a 500 caracteres).');
                causa.focus();
                return;
            }
            botonConfirmar.disabled = true;
            errorFallecida('');
            try {
                const r = await enviar({ accion: 'detalle_fallecida', id: idFallecida, causa: texto });
                modalFallecida.close();
                recargarConMensaje(r.mensaje || 'Listo.');
            } catch (error) {
                errorFallecida(error.message);
                botonConfirmar.disabled = false;
            }
        });
    }

    // Seguro por mascota
    const botonSeguro = document.getElementById('btn-guardar-seguro');
    const montoSeguro = document.getElementById('monto-seguro');
    if (botonSeguro && montoSeguro) {
        botonSeguro.addEventListener('click', async () => {
            const valor = montoSeguro.value.trim();
            if (!/^\d+(\.\d{1,2})?$/.test(valor) || Number(valor) > 999999.99) {
                mostrarMensaje('El seguro debe ser un monto entre $0.00 y $999,999.99 con máximo dos decimales.', true);
                montoSeguro.focus();
                return;
            }
            botonSeguro.disabled = true;
            try {
                const r = await enviar({ accion: 'seguro_guardar', monto: valor });
                recargarConMensaje(r.mensaje || 'Seguro actualizado.');
            } catch (error) {
                mostrarMensaje(error.message, true);
                botonSeguro.disabled = false;
            }
        });
    }
});
