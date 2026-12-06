// Venta y adopcion de mascotas (pestana 6 de Ventas)
(function () {
    const modal = document.getElementById('modalEntregarMascota');
    if (!modal) return;

    const form = document.getElementById('formEntregarMascota');
    const resumen = document.getElementById('resumenEntregaMascota');
    const inputTel = document.getElementById('telefonoClienteMascota');
    const textoCliente = document.getElementById('clienteMascotaEncontrado');
    const inputNombre = document.getElementById('nombreMascotaNueva');
    const selTamanio = document.getElementById('tamanioMascotaNueva');
    const bloqueCobro = document.getElementById('cobroMascota');
    const selMetodo = document.getElementById('metodoPagoMascota');
    const inputRecibido = document.getElementById('recibidoMascota');
    const error = document.getElementById('errorEntregaMascota');
    const btnConfirmar = document.getElementById('confirmarEntregarMascota');
    const mensaje = document.getElementById('mensajeMascotasVenta');
    const dinero = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });

    let fila = null;
    let idCliente = 0;

    // Mensaje que quedo de la operacion anterior
    try {
        const guardado = sessionStorage.getItem('mensajeMascotas');
        if (guardado && mensaje) {
            mensaje.textContent = guardado;
            sessionStorage.removeItem('mensajeMascotas');
        }
    } catch (e) {}

    async function llamar(datos) {
        try {
            const r = await fetch('../controllers/venta_mascotas.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(datos)
            });
            return await r.json();
        } catch (e) {
            return { ok: false, error: 'No se pudo conectar con el servidor.' };
        }
    }

    function mostrarError(texto) {
        error.textContent = texto;
        error.hidden = !texto;
        if (texto) error.scrollIntoView({ block: 'nearest' });
    }

    function verMetodo() {
        const m = selMetodo.value;
        document.getElementById('efectivoMascota').hidden = m !== 'efectivo';
        document.getElementById('tarjetaMascota').hidden = m !== 'tarjeta';
        document.getElementById('transferenciaMascota').hidden = m !== 'transferencia';
    }

    function limpiar() {
        form.reset();
        idCliente = 0;
        textoCliente.textContent = '';
        mostrarError('');
        btnConfirmar.disabled = false;
        verMetodo();
    }

    // Abrir el modal desde la fila
    document.querySelectorAll('[data-entregar-mascota]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            limpiar();
            fila = boton.closest('tr');
            const adopcion = fila.dataset.adopcion === '1';
            const precio = Number(fila.dataset.precio);
            resumen.textContent = (adopcion ? 'Adopción (sin costo): ' : 'Venta por ' + dinero.format(precio) + ': ') + fila.dataset.descripcion;
            bloqueCobro.hidden = adopcion;
            btnConfirmar.textContent = adopcion ? 'Confirmar adopción' : 'Cobrar y entregar';
            // El tamaño sale del peso registrado
            selTamanio.value = fila.dataset.tamanio || '';
            selTamanio.disabled = true;
            modal.showModal();
            inputTel.focus();
        });
    });

    // Solo numeros en telefono, tarjeta y CVV
    ['telefonoClienteMascota', 'numeroTarjetaMascota', 'cvvTarjetaMascota'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', function (e) {
            e.target.value = e.target.value.replace(/\D/g, '');
        });
    });
    // El aviso se quita en cuanto se corrige algun dato
    form.addEventListener('input', function () {
        mostrarError('');
    });

    // Si cambia el telefono hay que volver a buscar
    inputTel.addEventListener('input', function () {
        idCliente = 0;
        textoCliente.textContent = '';
    });

    document.getElementById('buscarClienteMascota').addEventListener('click', async function () {
        mostrarError('');
        if (!/^\d{10}$/.test(inputTel.value)) {
            mostrarError('Escribe el teléfono de 10 dígitos del cliente.');
            return;
        }
        const r = await llamar({ accion: 'buscar_cliente', telefono: inputTel.value });
        if (!r.ok) {
            idCliente = 0;
            textoCliente.textContent = '';
            mostrarError(r.error + ' Regístralo primero en Clientes.');
            return;
        }
        idCliente = r.cliente.id_cliente;
        textoCliente.textContent = 'Cliente: ' + r.cliente.nombre + ' ' + r.cliente.apellido;
    });

    selMetodo.addEventListener('change', verMetodo);
    document.getElementById('cerrarEntregarMascota').addEventListener('click', function () { modal.close(); });
    document.getElementById('cancelarEntregarMascota').addEventListener('click', function () { modal.close(); });

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        mostrarError('');
        if (!fila) return;
        if (!idCliente) {
            mostrarError('Busca y selecciona un cliente registrado.');
            return;
        }
        const nombre = inputNombre.value.trim();
        if (!/^[A-Za-zÁÉÍÓÚÜÑáéíóúüñ ]{2,20}$/.test(nombre)) {
            mostrarError('El nombre de la mascota debe tener de 2 a 20 letras.');
            return;
        }
        if (!selTamanio.value) {
            mostrarError('Selecciona el tamaño de la mascota.');
            return;
        }
        const adopcion = fila.dataset.adopcion === '1';
        const precio = Number(fila.dataset.precio);
        const metodo = selMetodo.value;
        if (!adopcion && metodo === 'efectivo') {
            const recibidoTexto = inputRecibido.value.trim();
            if (!/^\d+(\.\d{1,2})?$/.test(recibidoTexto)) {
                mostrarError('Escribe el monto recibido con máximo dos decimales.');
                return;
            }
            if (!(Number(recibidoTexto) >= precio)) {
                mostrarError('El monto recibido debe cubrir ' + dinero.format(precio) + '.');
                return;
            }
            if (Number(recibidoTexto) > 999999.99) {
                mostrarError('El monto recibido no es válido.');
                return;
            }
        }
        // Mismas reglas que el servidor para tarjeta y transferencia
        if (!adopcion && metodo === 'tarjeta') {
            const numero = document.getElementById('numeroTarjetaMascota').value.replace(/\D/g, '');
            const titular = document.getElementById('titularTarjetaMascota').value.trim().replace(/\s+/g, ' ');
            const vencimiento = vencimientoAAAAMM(document.getElementById('vencimientoTarjetaMascota').value);
            const cvv = document.getElementById('cvvTarjetaMascota').value;
            const hoy = new Date();
            const mesActual = hoy.getFullYear() + '-' + String(hoy.getMonth() + 1).padStart(2, '0');
            if (!/^\d{13,19}$/.test(numero)) {
                mostrarError('El número de tarjeta debe tener de 13 a 19 dígitos.');
                return;
            }
            if (!/^[A-Za-zÁÉÍÓÚÜÑáéíóúüñ][A-Za-zÁÉÍÓÚÜÑáéíóúüñ .'-]{2,59}$/.test(titular)) {
                mostrarError('El titular debe tener de 3 a 60 caracteres y solo letras, espacios, punto, apóstrofo o guion.');
                return;
            }
            if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(vencimiento)) {
                mostrarError('Escribe el vencimiento como MM/AA, por ejemplo 08/29.');
                return;
            }
            if (vencimiento < mesActual) {
                mostrarError('La tarjeta está vencida.');
                return;
            }
            if (!/^\d{3,4}$/.test(cvv)) {
                mostrarError('El CVV debe tener 3 o 4 dígitos.');
                return;
            }
        }
        if (!adopcion && metodo === 'transferencia') {
            const referencia = document.getElementById('referenciaMascota').value.trim();
            if (!/^(?=.*[A-Za-z0-9])[A-Za-z0-9-]{6,30}$/.test(referencia)) {
                mostrarError('La referencia debe tener de 6 a 30 caracteres, con letras o números (puede llevar guiones).');
                return;
            }
        }

        btnConfirmar.disabled = true;
        const r = await llamar({
            accion: 'entregar',
            id_animal: Number(fila.dataset.id),
            id_cliente: idCliente,
            nombre: nombre,
            tamanio: selTamanio.value,
            metodo: adopcion ? '' : metodo,
            recibido: Number(inputRecibido.value) || 0,
            pago: {
                numero: document.getElementById('numeroTarjetaMascota').value,
                titular: document.getElementById('titularTarjetaMascota').value,
                vencimiento: vencimientoAAAAMM(document.getElementById('vencimientoTarjetaMascota').value),
                cvv: document.getElementById('cvvTarjetaMascota').value,
                referencia: document.getElementById('referenciaMascota').value.trim()
            }
        });
        btnConfirmar.disabled = false;
        if (!r.ok) {
            // El modal se queda abierto con los datos para reintentar
            mostrarError(r.error || 'No se pudo completar la operación.');
            return;
        }

        let texto = r.adopcion
            ? nombre + ' fue dada en adopción y ya aparece en Mascotas.'
            : 'Venta ' + r.folio + ' por ' + dinero.format(r.total) + '. ' + nombre + ' ya aparece en Mascotas.';
        if (r.cambio > 0) texto += ' Cambio: ' + dinero.format(r.cambio) + '.';
        if (r.autorizacion) texto += ' Autorización del banco: ' + r.autorizacion + '.';
        try { sessionStorage.setItem('mensajeMascotas', texto); } catch (e2) {}
        modal.close();
        window.location.hash = '#mascotas';
        window.location.reload();
    });

    modal.addEventListener('close', function () {
        // No deja datos de tarjeta en pantalla
        ['numeroTarjetaMascota', 'cvvTarjetaMascota'].forEach(function (id) {
            document.getElementById(id).value = '';
        });
    });
})();
