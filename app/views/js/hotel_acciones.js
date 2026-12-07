document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('modal-nueva-jaula');
    const botonAbrirModal = document.getElementById('btn-abrir-modal-jaula');
    const mensajeAcciones = document.getElementById('mensaje-acciones-hotel');
    const csrf = modal ? modal.dataset.csrf : '';
    const modalExtension = document.getElementById('modal-extender-reservacion');
    const diasExtension = document.getElementById('dias-extension');
    const botonConfirmarExtension = document.getElementById('btn-confirmar-extension');
    const mensajeExtension = document.getElementById('mensaje-modal-extender');
    let idReservacionExtension = 0;

    // Muestra el aviso de la ultima accion
    const avisoHotel = document.getElementById('avisoHotel');
    const avisoGuardado = sessionStorage.getItem('avisoHotel');
    if (avisoHotel && avisoGuardado) {
        avisoHotel.textContent = avisoGuardado;
        avisoHotel.hidden = false;
        sessionStorage.removeItem('avisoHotel');
    }

    const mostrarError = (mensaje) => {
        if (mensajeAcciones) {
            mensajeAcciones.textContent = mensaje;
            mensajeAcciones.hidden = false;
            mensajeAcciones.className = 'msg-error';
        }
    };

    const enviarAccion = async (datos, boton) => {
        if (boton) {
            boton.disabled = true;
        }

        try {
            const respuesta = await fetch('../controllers/hotel_acciones.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ ...datos, csrf })
            });
            const resultado = await respuesta.json();
            if (!respuesta.ok || !resultado.exito) {
                throw new Error(resultado.mensaje || 'No fue posible completar la acción.');
            }
            // Aviso que se muestra despues de recargar
            const avisos = {
                reservacion_extender: 'Estadía extendida con éxito.',
                reservacion_cancelar: 'Reservación cancelada.',
                reservacion_no_asistio: 'Reservación marcada como No asistió.',
                reservacion_finalizar: 'Reservación finalizada.',
                reservacion_en_jaula: 'Llegada registrada: la mascota está en su jaula.'
            };
            const aviso = resultado.mensaje || avisos[datos.accion];
            if (aviso) {
                sessionStorage.setItem('avisoHotel', aviso);
            }
            window.location.reload();
        } catch (error) {
            mostrarError(error.message || 'No fue posible completar la acción.');
            if (boton) {
                boton.disabled = false;
            }
        }
    };

    if (modal && botonAbrirModal) {
        const tamano = document.getElementById('modal-tamano-jaula');
        const botonGuardar = document.getElementById('btn-guardar-jaula');
        const errores = document.getElementById('errores-modal-jaula');
        const listaErrores = document.getElementById('lista-errores-modal-jaula');
        const mensaje = document.getElementById('mensaje-modal-jaula');

        const mostrarErrores = (textos) => {
            listaErrores.replaceChildren();
            textos.forEach((texto) => {
                const item = document.createElement('li');
                item.textContent = texto;
                listaErrores.appendChild(item);
            });
            errores.hidden = textos.length === 0;
            mensaje.hidden = true;
        };

        botonAbrirModal.addEventListener('click', () => {
            mostrarErrores([]);
            tamano.value = '';
            modal.showModal();
            tamano.focus();
        });
        modal.querySelectorAll('[data-cerrar-modal-jaula]').forEach((boton) => {
            boton.addEventListener('click', () => modal.close());
        });

        botonGuardar.addEventListener('click', async () => {
            if (!tamano.value) {
                mostrarErrores(['Selecciona un tamaño de jaula.']);
                tamano.focus();
                return;
            }
            botonGuardar.disabled = true;
            mostrarErrores([]);
            mensaje.textContent = 'Guardando jaula...';
            mensaje.hidden = false;
            try {
                const respuesta = await fetch('../controllers/hotel_acciones.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ accion: 'jaula_crear', tamano: tamano.value, csrf })
                });
                const resultado = await respuesta.json();
                if (!respuesta.ok || !resultado.exito) {
                    throw new Error(resultado.mensaje || 'No fue posible guardar la jaula.');
                }
                window.location.reload();
            } catch (error) {
                mostrarErrores([error.message || 'No fue posible guardar la jaula.']);
                botonGuardar.disabled = false;
            }
        });
    }

    if (modalExtension && diasExtension && botonConfirmarExtension) {
        modalExtension.querySelectorAll('[data-cerrar-extender]').forEach((boton) => {
            boton.addEventListener('click', () => modalExtension.close());
        });

        botonConfirmarExtension.addEventListener('click', () => {
            const dias = Number(diasExtension.value);
            if (!Number.isInteger(dias) || dias < 1 || dias > 365) {
                mensajeExtension.textContent = 'Indica entre 1 y 365 días para la extensión.';
                mensajeExtension.className = 'msg-error';
                mensajeExtension.hidden = false;
                diasExtension.focus();
                return;
            }

            mensajeExtension.hidden = true;
            enviarAccion(
                { accion: 'reservacion_extender', id: idReservacionExtension, dias },
                botonConfirmarExtension
            );
        });
    }

    document.addEventListener('click', (evento) => {
        const botonExtender = evento.target.closest('[data-hotel-extender]');
        if (botonExtender) {
            idReservacionExtension = Number(botonExtender.dataset.id);
            diasExtension.value = '1';
            mensajeExtension.hidden = true;
            modalExtension.showModal();
            diasExtension.focus();
            return;
        }

        const boton = evento.target.closest('[data-hotel-accion]');
        if (!boton || boton.disabled) {
            return;
        }

        const accion = boton.dataset.hotelAccion;
        const id = Number(boton.dataset.id);
        const confirmaciones = {
            jaula_eliminar: '¿Eliminar definitivamente esta jaula?',
            reservacion_cancelar: '¿Cancelar esta reservación?',
            reservacion_no_asistio: '¿Marcar esta reservación como No asistió?',
            reservacion_finalizar: '¿Finalizar esta reservación?',
            reservacion_en_jaula: '¿Confirmas que la mascota ya llegó y está en su jaula?'
        };
        if (confirmaciones[accion] && !window.confirm(confirmaciones[accion])) {
            return;
        }
        enviarAccion({ accion, id }, boton);
    });

    if (csrf) {
        fetch('../controllers/hotel_acciones.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ accion: 'avisar_salidas', csrf })
        })
            .then(async (respuesta) => {
                const resultado = await respuesta.json();
                if (!respuesta.ok || !resultado.exito) {
                    throw new Error(resultado.mensaje || 'No se pudieron revisar los avisos de salida.');
                }

                (resultado.notificadas || []).forEach((id) => {
                    const fila = document.querySelector(`[data-id-reservacion="${Number(id)}"]`);
                    const acciones = fila && fila.querySelector('.acciones');
                    const estadosAbiertos = [
                        'por pagar',
                        'pagado',
                        'activo',
                        'pendiente de pago',
                        'pendiente cartilla',
                        'confirmada',
                        'en jaula'
                    ];
                    if (
                        !acciones
                        || !estadosAbiertos.includes(fila.dataset.estado)
                        || acciones.querySelector('[data-hotel-extender]')
                    ) {
                        return;
                    }

                    const boton = document.createElement('button');
                    boton.type = 'button';
                    boton.className = 'btn btn-chico';
                    boton.dataset.hotelExtender = '';
                    boton.dataset.id = String(id);
                    boton.textContent = 'Extender días';
                    acciones.appendChild(boton);
                });

                if (resultado.fallidas > 0) {
                    mostrarError('No se pudieron enviar algunos avisos de salida. Verifica los correos de los clientes y la configuración del correo.');
                }
            })
            .catch((error) => {
                mostrarError(error.message || 'No se pudieron revisar los avisos de salida.');
            });
    }
});
