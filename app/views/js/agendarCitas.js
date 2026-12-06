document.addEventListener("DOMContentLoaded", async function()
{
    const fecha = document.getElementById('fecha');
    const responsable = document.getElementById('responsable');

    if (fecha && responsable)
    {
        const actualizarHorarios = async () =>
        {
            const fechaVal = fecha.value.trim();
            const respVal = responsable.value.trim();


            const selectHorarios = document.getElementById("horarioConsulta") || document.getElementById("orararioConsulta");
            if (!selectHorarios) return;

            if (!fechaVal || !respVal) 
            {
                selectHorarios.innerHTML = '<option value="">Seleccione una fecha primero</option>';
                return;
            }

            selectHorarios.innerHTML = '<option value="">Cargando horarios...</option>';

            try {
                // El servicio decide la duracion (catalogo) y con ella las horas libres
                const servicioVal = (document.getElementById('servicio')?.value || '').trim();
                const respuesta = await fetch(`../controllers/citas.php?accion=horario&fecha=${encodeURIComponent(fechaVal)}&responsable=${encodeURIComponent(respVal)}&servicio=${encodeURIComponent(servicioVal)}`, {
                    method: "GET"
                });
                const datos = await respuesta.json();

                selectHorarios.innerHTML = "";

                if (Array.isArray(datos) && datos.length > 0)
                {
                    const optionDefault = document.createElement("option");
                    optionDefault.value = "";
                    optionDefault.textContent = "Seleccione un horario";
                    selectHorarios.appendChild(optionDefault);

                    for (const horarioTexto of datos)
                    {
                        const option = document.createElement("option");
                        option.value = horarioTexto;
                        option.textContent = horarioTexto;
                        selectHorarios.appendChild(option);
                    }
                }
                else
                {
                    const option = document.createElement("option");
                    option.value = "";
                    option.textContent = "No hay horarios disponibles para esta fecha";
                    selectHorarios.appendChild(option);
                }
            } catch (error)
            {
                selectHorarios.innerHTML = '<option value="">Error al cargar los horarios</option>';
            }
        };

        let timerActualizar = null;
        const debouncedActualizarHorarios = () => {
            clearTimeout(timerActualizar);
            timerActualizar = setTimeout(actualizarHorarios, 300);
        };

        fecha.addEventListener('input', debouncedActualizarHorarios);
        fecha.addEventListener('change', actualizarHorarios);

        responsable.addEventListener('input', debouncedActualizarHorarios);
        responsable.addEventListener('change', actualizarHorarios);
        document.getElementById('servicio')?.addEventListener('change', debouncedActualizarHorarios);
    }
});

// const cliente = document.getElementById('claveCliente');
// console.log("¿Qué encontró el DOM?:", cliente);



// mostrar las mascotas de cada cliente en el select de mascotas
document.addEventListener("DOMContentLoaded", async function()
{
    //sconst cliente = document.getElementById('clietne');
    //console.log("¿Qué encontró el DOM?:", cliente);
    const cliente = document.getElementById('cliente');

    if (cliente)
    {
        // ===============================================================================================================

        // cambio anterior 
        // const elegir_mascota = async (mostrarMascotas) =>

        // cambio nuevo
        const elegir_mascota = async (mostrarMascotas, mascotaPreseleccionada = '') =>

        // ===============================================================================================================
        {
            //console.log("se ejecuta");
            const mascota = document.getElementById("mascota");

            if (!mostrarMascotas) {
                mascota.innerHTML = '<option value="">Seleccione un cliente primero</option>';
                return;
            }

            let datos = [];

            try
            {
                const respuesta = await fetch(`../controllers/citas.php?accion=mostrarMascota&id_cliente=${encodeURIComponent(mostrarMascotas)}`, {
                    method: "GET"
                });
                datos = await respuesta.json();

                console.log(datos);
            }
            catch (error)
            {
                // console.log(error)
                mascota.innerHTML = '<option value="">Error al cargar las mascotas</option>';
                return;
            }

            mascota.innerHTML = "";

            if (datos && datos.error === 'cliente_no_existe')
            {
                mascota.innerHTML = '<option value="">El cliente no se encuentra registrado</option>';
            }
            else if (datos.length === 0)
            {
                mascota.innerHTML = '<option value="">El cliente no tiene mascotas registradas</option>';
            }
            else
            {
                for (const item of datos)
                {
                    const option = document.createElement("option");
                    option.value = item.id_mascota;
                    option.textContent = item.nombre;
                    mascota.appendChild(option);
                }

                // ===============================================================================================================
                
                // cambio anterior
                // no habia nada

                // cambio nuevo 
                if (mascotaPreseleccionada) {
                    mascota.value = String(mascotaPreseleccionada);

                }

                // ===============================================================================================================
            }
        }
        cliente.addEventListener('change', (event) =>
        {

            elegir_mascota(event.target.value.trim());
        });

        if (cliente.value && cliente.value.trim() !== '')
        {
            // ================================================================================================================

            // cambio anterior
            // elegir_mascota(cliente.value.trim());

            // cambio nuevo 
            const mascotaInicial = document.getElementById('mascota').value;
            elegir_mascota(cliente.value.trim(), mascotaInicial);

            // ===============================================================================================================
        }
    }
});

// mostrar los clientes
document.addEventListener("DOMContentLoaded", async function()
{
    //console.log("se ejecuta");
    const cliente = document.getElementById('cliente');

    if (cliente)
    {
        const mas_servicios = async (masServicios) =>
        {
            let datos = [];

            try
            {
                const respuesta = await fetch('../controllers/citas.php?accion=mostrarCliente',
                    {method: "GET"
                });

                datos = await respuesta.json();

                for (const item of datos)
                {

                    // ===============================================================================================================

                    // cambio anterior
                    // no habia nada
                    
                    // cambio nuevo
                    if (cliente.querySelector(`option[value="${item.id_cliente}"]`)) continue;

                    // ===============================================================================================================

                    const option = document.createElement("option");
                    option.value = item.id_cliente;
                    option.textContent = item.id_cliente + " - " + item.nombre + " " + item.apellido ;
                    cliente.appendChild(option);
                }
            }
            catch (error)
            {

            }
        }
        mas_servicios();
    }
});










// mostrar todos los servicios en el select de servicios
document.addEventListener("DOMContentLoaded", async function()
{
    //console.log("se ejecuta");
    const servicio = document.getElementById('servicio');

    if (servicio)
    {
        const mas_servicios = async (masServicios) =>
        {
            let datos = [];

            try
            {
                const respuesta = await fetch('../controllers/citas.php?accion=mostrarServicio',
                    {method: "GET"
                });

                datos = await respuesta.json();

                // servicio que ya viene elegido desde Servicios
                const elegido = servicio.value;

                for (const item of datos)
                {
                    if (elegido !== '' && String(item.id_servicio) === elegido) continue;
                    const option = document.createElement("option");
                    option.value = item.id_servicio;
                    option.textContent = item.nombre;
                    servicio.appendChild(option);
                }

                // carga duracion y responsables del servicio elegido
                if (elegido !== '') servicio.dispatchEvent(new Event('change'));
            }
            catch (error)
            {

            }
        }
        mas_servicios();
    }
});



// mostrar responsable
document.addEventListener("DOMContentLoaded", async function()
{
    //const valorAnterior = responsable.value();
    const servicio_listo = document.getElementById('servicio');
    const responsable = document.getElementById('responsable');

    if (servicio_listo)
    {
        const responsables = async (evet) =>
        {
            const valorAnterior = responsable.value;
            let datos = [];
            try
            {
                responsable.innerHTML = '<option value="">Seleccione un responsable</option>';
                const respuesta = await fetch(`../controllers/citas.php?accion=mostrarResponsable&servicio=${encodeURIComponent(evet)}`, {
                    method: "GET"
                });
                datos = await respuesta.json();
                console.log(datos);


                for (const item of datos)
                {
                    const option = document.createElement('option');
                    option.value = item.id_empleado;
                    option.textContent = item.nombre;
                    responsable.appendChild(option);
                }

                if ([...responsable.options].some(o => o.value === valorAnterior))
                {
                    responsable.value = valorAnterior;
                    responsable.dispatchEvent(new Event('change'));
                }

            }
            catch (error)
            {
                console.log(error);
                responsable.innerHTML = '<option value="">Error al cargar los responsables</option>';
            }
        }

        servicio_listo.addEventListener('change', (event) =>
        {
            responsables(event.target.value.trim());
        });
    }
});



// duracion del servicio
document.addEventListener("DOMContentLoaded", async function()
{
    const servicio_listo = document.getElementById('servicio');
    const duracion = document.getElementById('duracion');

    if (servicio_listo)
    {
        const consultarDuracion = async (evet) =>
        {
            let datos = [];
            try
            {
                duracion.innerHTML = '';
                const respuesta = await fetch(`../controllers/citas.php?accion=mostrarDuracion&servicio=${encodeURIComponent(evet)}`, {
                    method: "GET"
                });
                datos = await respuesta.json();
                console.log("duracino" + datos);
                duracion.value = datos.duracion || '';

            }
            catch (error)
            {
               duracion.value = '';
            }
        }

        servicio_listo.addEventListener('change', (event) =>
        {
            consultarDuracion(event.target.value.trim());
        });
    }
});








// reprogramar horarios 


document.addEventListener("DOMContentLoaded", async function()
{
    const fecha = document.getElementById('reprogramar_fecha');
    const responsable = document.getElementById('responsable_reprogramar');

    //responsable_reprogramar
    

    if (fecha && responsable)
    {
        const actualizarHorarios = async () =>
        {
            const fechaVal = fecha.value.trim();
            const respVal = responsable.value.trim();


            const selectHorarios = document.getElementById("reprogramarHorario");
            if (!selectHorarios) return;

            if (!fechaVal) {
                selectHorarios.innerHTML = '<option value="">Seleccione una fecha primero</option>';
                return;
            }

            selectHorarios.innerHTML = '<option value="">Cargando horarios...</option>';

            try {
                // Reprogramar: el servidor toma el servicio y el empleado de la cita
                const idConsultaVal = (document.querySelector('input[name="id_consulta"]')?.value || '').trim();
                const respuesta = await fetch(`../controllers/citas.php?accion=horario&fecha=${encodeURIComponent(fechaVal)}&responsable=${encodeURIComponent(respVal)}&id_consulta=${encodeURIComponent(idConsultaVal)}`, {
                    method: "GET"
                });
                const datos = await respuesta.json();

                selectHorarios.innerHTML = "";

                if (Array.isArray(datos) && datos.length > 0)
                {
                    const optionDefault = document.createElement("option");
                    optionDefault.value = "";
                    optionDefault.textContent = "Seleccione un horario";
                    selectHorarios.appendChild(optionDefault);

                    for (const horarioTexto of datos)
                    {
                        const option = document.createElement("option");
                        option.value = horarioTexto;
                        option.textContent = horarioTexto;
                        selectHorarios.appendChild(option);
                    }
                }
                else
                {
                    const option = document.createElement("option");
                    option.value = "";
                    option.textContent = "No hay horarios disponibles para esta fecha";
                    selectHorarios.appendChild(option);
                }
            } catch (error)
            {
                selectHorarios.innerHTML = '<option value="">Error al cargar los horarios</option>';
            }
        };

        let timerReprogramar = null;
        const debouncedReprogramar = () => {
            clearTimeout(timerReprogramar);
            timerReprogramar = setTimeout(actualizarHorarios, 300);
        };

        fecha.addEventListener('input', debouncedReprogramar);
        fecha.addEventListener('change', actualizarHorarios);

        // responsable.addEventListener('input', actualizarHorarios);
        // responsable.addEventListener('change', actualizarHorarios);
    }
});


async function datosServicio(idServicio)
{
    console.log("se mandan llamar los datos");
    const respuesta = await fetch(`../controllers/citas.php?accion=datos_Servicio&id_Servicio=${encodeURIComponent(idServicio)}`, {
        method: "GET"
    });
    const datos = await respuesta.json();
    console.log(datos);
    return datos;

}



// =============================================================
// elementos del modal

 // Elementos de la pagina
    const inputBuscar = document.getElementById('buscarProducto');
    const tbodyResultados = document.getElementById('resultadosProductos');
    const mensajeBusqueda = document.getElementById('mensajeBusqueda');
    const modalBuscar = document.getElementById('modalBuscarProducto');
    const btnBuscarProducto = document.getElementById('btnBuscarProducto');
    const tbodyCarrito = document.getElementById('cartTableBody');
    const mensajeVenta = document.getElementById('ventaMensaje');
    const inputCodigo = document.getElementById('barcodeInput');
    const inputCliente = document.getElementById('clienteInput');
    const lblItems = document.getElementById('lblItems');
    const lblSubtotal = document.getElementById('lblSubtotal');
    const lblIva = document.getElementById('lblIva');
    const lblTotal = document.getElementById('lblTotal');
    const btnNueva = document.getElementById('btnNuevaVenta');
    const btnCancelar = document.getElementById('btnCancelarVenta');
    const btnCobrar = document.getElementById('btnCobrar');

    // Elementos del buscador de servicios
    const inputBuscarServ = document.getElementById('buscarServicio');
    const tbodyServicios = document.getElementById('resultadosServicios');
    const mensajeBusquedaServ = document.getElementById('mensajeBusquedaServicio');
    const modalBuscarServ = document.getElementById('modalBuscarServicio');
    const btnAgregarServicio = document.getElementById('btnAgregarServicio');

    // Elementos del modal de pago
    const modalPago = document.getElementById('modalPagarVenta');
    const inputMonto = document.getElementById('montoRecibido');
    const btnConfirmar = modalPago.querySelector('.pago-confirmar');
    const tbodyPago = modalPago.querySelector('.pago-tabla tbody');
    const totalesPago = modalPago.querySelectorAll('.pago-totales strong');
    const totalPagar = modalPago.querySelector('.pago-calculo-monto > strong');
    const cambioPago = modalPago.querySelector('.pago-cambio > span');
    const metodos = modalPago.querySelectorAll('.pago-metodo');




// ================================================================================================================
// adelanto
// llamas modal 

document.addEventListener("DOMContentLoaded", () => {
    const modalPagarVenta = document.getElementById('modalPagarVenta');
    if (!modalPagarVenta) return;

    const metodosPago = [...document.querySelectorAll('[data-metodo-pago]')];
    const detallesTarjeta = document.getElementById('detallesTarjeta');
    const detallesTransferencia = document.getElementById('detallesTransferencia');
    const botonAnticipo = document.getElementById('btnAnticipo');

    function seleccionarMetodoPago(metodo) {
        metodosPago.forEach((boton) => {
            const sel = boton.dataset.metodoPago === metodo;
            boton.classList.toggle('seleccionado', sel);
            boton.setAttribute('aria-pressed', String(sel));
        });
        if (detallesTarjeta) detallesTarjeta.hidden = metodo !== 'Tarjeta';
        if (detallesTransferencia) detallesTransferencia.hidden = metodo !== 'Transferencia';
    }

    metodosPago.forEach((boton) => {
        boton.addEventListener('click', () => seleccionarMetodoPago(boton.dataset.metodoPago));
    });

    const idEmpleado = Number(document.getElementById('datosSesion')?.dataset.idEmpleado) || 0;

    const btnConfirmar = modalPagarVenta.querySelector('.pago-confirmar');
    const totalPagar = modalPagarVenta.querySelector('.pago-calculo-monto > strong');
    const inputMonto = document.getElementById('montoRecibido');
    const totalesPago = modalPagarVenta.querySelectorAll('.pago-totales strong');
    let totalIva = 0;


    // datos para mandar a servidor
    btnConfirmar?.addEventListener('click', async () => 
        {
            const metodoSeleccionado = document.querySelector('.pago-metodo.seleccionado')?.dataset.metodoPago;

            // montos elegidos 
            const total = Number(totalPagar.textContent.replace('$', '')) || 0;
            const MontoResivido = Number(inputMonto.value) || 0;

            const idCliente = Number(document.getElementById('cliente')?.value) || 0;
            //const idCliente = Number(document.getElementById('claveCliente')?.value) || 0;
            const idEmpleado = Number(document.getElementById('datosSesion')?.dataset.idEmpleado) || 0;

            // estraer datos segun metodo seleccionard

            let referencia = '';
            let numTarjeta = '';
            let titular = '';

            if (metodoSeleccionado === "Transferencia")
            {
                referencia = document.querySelector('#detallesTransferencia input')?.value.trim() || '';
                //referencia = document.querySelector('#detallesTransferencia input')?.value.text.trim() || '';
            }
            else if (metodoSeleccionado === "Tarjeta")
            { 
                var inputsTarjeta = document.querySelectorAll('#detallesTarjeta input');
                numTarjeta = inputsTarjeta[0]?.value.replace(/\s+/g, '') || '';
                var terminacion = numTarjeta.slice(-4); // Solo últimos 4 dígitos por seguridad
                titular = inputsTarjeta[1]?.value.trim() || '';
                referencia = `${titular} (****${terminacion})`;
            }

            const iva = Number(totalesPago[1].textContent.replace('$', '')) || 0;

            if (total === 0) {alert("Ingrese un total válido por favor."); return;}
            if (MontoResivido === 0) {alert("Ingrese un monto válido por favor."); return;}
            if (metodoSeleccionado === "Efectivo" && MontoResivido > 10000) { alert("El monto recibido no puede ser mayor a 10000."); return; }
            // if (iva === 0) {alert("Ingrese un monto valido por favor."); return;}
            if (MontoResivido < total) { alert("El monto recibido es menor al total."); return; }
            if (MontoResivido > 10000) { alert("El monto recibido es demasiado grande."); return; }
            if (idCliente <= 0) { alert("Seleccione a un cliente por favor."); return; }


            

            if (metodoSeleccionado === "Tarjeta")
            {
                //if (inputsTarjeta === "") {alert("Ingrese una tarjeta por favor."); return;}
                if (numTarjeta === "") {alert("Ingrese una tarjeta por favor."); return;}
                if (titular === "") {alert("Ingrese un titular válido por favor."); return;}
            }
            // console.log("Listo para enviar:", {
            //     idEmpleado,
            //     idCliente,
            //     metodoSeleccionado,
            //     total,
            //     MontoResivido,
            //     iva,
            //     referencia
            // });


            // mandar datos 
            const form = document.getElementById('formCita');

            if (!form.checkValidity()) {
                modalPagarVenta.close();
                form.reportValidity();
                return;
            }

            // elementos cargador en la interfarz para mandar al server
            document.getElementById('hMetodoPago').value = metodoSeleccionado ?? '';
            document.getElementById('hMontoRecibido').value = MontoResivido;
            document.getElementById('hReferencia').value = referencia;
            document.getElementById('hNumeroTarjeta').value = numTarjeta;
            const vencTxt = document.getElementById('vencimientoTarjeta')?.value || '';
            document.getElementById('hVencimiento').value = typeof vencimientoAAAAMM === 'function' ? vencimientoAAAAMM(vencTxt) : vencTxt;
            document.getElementById('hCvv').value = document.getElementById('cvvTarjeta')?.value || '';
            document.getElementById('hTitular').value = titular;

            btnConfirmar.disabled = true;
            modalPagarVenta.close();
            form.submit();
            


            // try
            // {
            //     const respuesta = await fetch('../controllers/abonoCitas.php', {
            //         method: 'POST',
            //         body: datosPago
            //     });

            //     const data = await respuesta.json();
            //     console.log("respuerst:", data);

            //     if (data.ok) {
            //         modalPagarVenta.close();
            //     } else {
            //         alert(data.mensaje || "No se pudo registrar el anticipo.");
            //     }
            // }
            // catch (error)
            // {
            //     console.log("hubo un error" + error);
            //     alert("Hubo un error.")
            // }
        })

    // mostrar el cambio devuelro de el pago
    inputMonto?.addEventListener('input', () => {
        const recibido = Number(inputMonto.value) || 0;
        const total = Number(totalPagar?.textContent.replace('$', '')) || totalIva || 0;
        const cambio = Math.max(0, recibido - total);
        const cambioEl = document.getElementById('cambioPago');
        if (cambioEl) {
            cambioEl.innerHTML = `$${cambio.toFixed(2)} <small>MXN</small>`;
        }
    });

    // cargar los datos del anticipo en la ventana de pago
    botonAnticipo?.addEventListener('click', async () => {
        const idServicio = document.getElementById('servicio').value;
        const motivo = document.getElementById('motivoConsulta').value.trim();
        if (motivo.length < 5 || motivo.length > 250) 
        {
            alert('La observación debe tener entre 5 y 250 caracteres.');
            return;
        }


        if (idServicio === '') {
            alert('Selecciona un servicio primero.');
            return;
        }

        const respuestaServicio = await datosServicio(idServicio);
        const precio = Number(respuestaServicio?.precio ?? respuestaServicio) * 0.10;

        // precio ottal iva izqu
        //totalIva = precio * 1.16; 

        const subtotal = precio / 1.16;
        var iva = precio - subtotal;
        totalIva = precio;          

        // insertar los totales en la ventana
        const totalesPago = modalPagarVenta.querySelectorAll('.pago-totales strong');
        if (totalesPago.length >= 3) {
            //totalesPago[0].textContent = '$' + precio.toFixed(2); // subotoal 1
            totalesPago[0].textContent = '$' + (precio / 1.16).toFixed(2); 
            totalesPago[1].textContent = '$' + iva.toFixed(2);
            totalesPago[2].textContent = '$' + totalIva.toFixed(2);
        }

        // const totalPagar = modalPagarVenta.querySelector('.pago-calculo-monto > strong');
        // const inputMonto = document.getElementById('montoRecibido');

        if (totalPagar) totalPagar.textContent = '$' + totalIva.toFixed(2);
        if (inputMonto) inputMonto.value = totalIva.toFixed(2);


        // precio de inva en tabla 
        // elimina campos incesesarios para productos
        document.querySelectorAll('#tablaResumenPago thead th:nth-child(2), #tablaResumenPago thead th:nth-child(3)')
            .forEach(th => th.style.display = 'none');

        document.querySelectorAll('#tablaResumenPago tbody td:nth-child(2), #tablaResumenPago tbody td:nth-child(3)')
            .forEach(td => td.style.display = 'none');
        // ocultar el "Cód. 12345"
        const codigo = document.querySelector('#tablaResumenPago .pago-producto-detalle small');
        if (codigo) codigo.style.display = 'none';
        // ocultar el cuadro vacio que sale a lado del servicio
        const iconoServicio = document.querySelector('#tablaResumenPago .pago-producto-icono');
        if (iconoServicio) iconoServicio.style.display = 'none';

        const icono = document.querySelector('#tablaResumenPagos .pago-producto-icono');
        if (icono) icono.style.display = 'none';



        // cambier el titulo de la ventana 
        document.getElementById('tituloPagarVenta').textContent = 'Pagar anticipo (10%)';
        document.getElementById('etiquetaResumenPago').textContent = 'Resumen del anticipo';

        // datos
        const selectServicio = document.getElementById('servicio');
        const nombreServicio = selectServicio.options[selectServicio.selectedIndex].text;
        document.querySelector('#tablaResumenPago .pago-producto-detalle strong').textContent = nombreServicio;
        document.querySelector('#tablaResumenPago tbody td:nth-child(4)').textContent = '$' + precio.toFixed(2);
        modalPagarVenta.showModal();
    });
    document.getElementById('cerrarModalPago')?.addEventListener('click', () => modalPagarVenta.close());
    document.getElementById('cancelarPago')?.addEventListener('click', () => modalPagarVenta.close());
    modalPagarVenta.querySelector('.pago-cerrar')?.addEventListener('click', () => modalPagarVenta.close());
});



