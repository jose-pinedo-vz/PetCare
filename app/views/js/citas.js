
// funcion encarfada de mostrar y ocultar los elemtos con el nombre espesificado
// resice 2 datos, nombre a buscar y mostrar y las tarjetas o divs de los nombres

function mostrarSeccion(nombre, evento) {
  const secciones = {
    espera: 'seccion_espera',
    atendidas: 'seccion_atendidos',
    canseladas: 'seccion_canselado',
    no_asistio: 'seccion_no_asitio'
  };
  document.querySelectorAll('.seccion-panel').forEach(s => s.classList.add('oculto'));
  document.getElementById(secciones[nombre]).classList.remove('oculto');
  document.querySelectorAll('.btn_active').forEach(b => b.classList.remove('active'));
  evento.currentTarget.classList.add('active');
}



function mostrarNombre(nombre,tarjetas)
{
    const normalizar = (s) => (s || '').normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();
    if(nombre)
    {
        nombre.addEventListener('input', (evento) => 
        {
            const palabras = normalizar(evento.target.value).split(/\s+/).filter(Boolean);
            tarjetas.forEach(tarjeta =>
                {
                    const texto = normalizar(tarjeta.textContent || tarjeta.getAttribute('data-nombre'));
                    if (palabras.length === 0 || palabras.every(p => texto.includes(p)))
                    {
                        tarjeta.classList.remove("oculto");
                    }
                    else
                    {
                        tarjeta.classList.add('oculto');
                    }
                }
            );
        });
    }
}

// escuchardor de el nombre dentro de citas
// manda 2 datos nombres a mostrart y los divs donde estan
document.addEventListener('DOMContentLoaded', function()
{
    const nombre = document.getElementById('buscarNombre');
    //const tarjetas = document.querySelectorAll('.Card_cita');
    const tarjetas = document.querySelectorAll('.Card_cita, tr[data-fecha]');

    mostrarNombre(nombre, tarjetas)
});



// ocultar citas entre atendidas y en espera
// function mostrarSeccion(tipo, evt)
// {
//     const seccionEspera = document.getElementById("seccion_espera");
//     const seccionAtendidos = document.getElementById('seccion_atendidos');
//     const botones = document.querySelectorAll('.btn_active');

//     botones.forEach(btn => btn.classList.remove('active'));
//     evt.target.classList.add('active');

//     if (tipo === 'espera') {
//         seccionEspera.classList.remove('oculto');
//         seccionAtendidos.classList.add('oculto');
//     } else if (tipo === 'atendidas') {
//         seccionAtendidos.classList.remove('oculto');
//         seccionEspera.classList.add('oculto');
//     }
// }



// busqueda por dias 
document.addEventListener('DOMContentLoaded', function() 
{
    const fecha = document.getElementById('fecha');

    if (fecha)
    {
        fecha.addEventListener("change", (evento) => 
        {
            evento.target.value.toLowerCase().trim();
            // const valor = document.getElementById('fecha');
            const tarjetas = document.querySelectorAll('.Card_cita, tr[data-fecha]');
            const option = evento.target.value;

            switch (option) 
            {
                case 'hoy':
                    tarjetas.forEach(tarjeta =>
                        {
                            const nombreDuenio = tarjeta.getAttribute('data-fecha');
                            const fechaActual = new Date();
                            const anio = fechaActual.getFullYear();
                            const mes = String(fechaActual.getMonth() + 1).padStart(2, '0');
                            const dia = String(fechaActual.getDate()).padStart(2, '0');

                            const hoy = `${anio}-${mes}-${dia}`;
                            if (nombreDuenio && nombreDuenio.substring(0,10) === hoy)
                            {
                                tarjeta.classList.remove("oculto");
                            }
                            else
                            {
                                tarjeta.classList.add('oculto');
                            }
                        }
                    );
                    break;
                case 'semana':
                    const curr = new Date();
                    const primerDia = new Date(curr.setDate(curr.getDate() - curr.getDay() + (curr.getDay() === 0 ? -6 : 1)));
                    const ultimoDia = new Date(primerDia);
                    ultimoDia.setDate(primerDia.getDate() + 6);

                    const formatearFecha = (d) => {
                        const anio = d.getFullYear();
                        const mes = String(d.getMonth() + 1).padStart(2, '0');
                        const dia = String(d.getDate()).padStart(2, '0');
                        return `${anio}-${mes}-${dia}`;
                    };

                    const inicioStr = formatearFecha(primerDia);
                    const finStr = formatearFecha(ultimoDia);


                    tarjetas.forEach(tarjeta => {
                        const fechaTarjeta = tarjeta.getAttribute('data-fecha');
                        if (fechaTarjeta) {
                            const soloFechaTarjeta = fechaTarjeta.substring(0, 10);
                            
                            if (soloFechaTarjeta >= inicioStr && soloFechaTarjeta <= finStr) {
                                tarjeta.classList.remove("oculto");
                            } else {
                                tarjeta.classList.add('oculto');
                            }
                        }
                    });
                    break;
                case 'mes':
                    const fechaActual = new Date();
                    const anio = fechaActual.getFullYear();
                    const mes = String(fechaActual.getMonth() + 1).padStart(2, '0');
                    const mesActualStr = `${anio}-${mes}`;

                    tarjetas.forEach(tarjeta => {
                        const fechaTarjeta = tarjeta.getAttribute('data-fecha');
                        if (fechaTarjeta) {
                            const mesTarjeta = fechaTarjeta.substring(0, 7);
                            
                            if (mesTarjeta === mesActualStr) {
                                tarjeta.classList.remove("oculto");
                            } else {
                                tarjeta.classList.add('oculto');
                            }
                        }
                    });
                    break;
                case 'todos':
                    tarjetas.forEach(tarjeta => {
                        tarjeta.classList.remove("oculto");
                    });
                    break;

                default:
                    break;
            } 
        }); 
    }
});



async function cancelarCita(idCita, event)
{
    event.preventDefault();
    mostrarModalCancelarCita(idCita);
}

function mostrarModalCancelarCita(idCita) 
{
    const contenedor = document.getElementById('contenedor-modal');
    const main = document.getElementById('mainAOcultar');

    main.classList.add('oculto');
    contenedor.innerHTML = `
        <div class="tarjeta">
            <fieldset>
                <p>
                    ¿Está seguro de que desea cancelar esta cita? 
                    Esta acción no se puede deshacer y el anticipo pagado no se devuelve.
                </p>
            </fieldset>
            <div class="acciones-formulario">
                <button type="button" class="btn-secundario" onclick="window.location.href='citas.php'">Regresar</button>
                <button type="button" class="btn" onclick="ejecutarFetchCancelacion(${idCita})">Continuar</button>
            </div>
        </div>
    `;
}

async function ejecutarFetchCancelacion(idCita) {
    const respuesta = await fetch(`../controllers/citas.php?accion=cancelarCita&id_cita=${encodeURIComponent(idCita)}`, {
        method: "GET"
    });
    // Se recarga sin el aviso de "agendada" y con el resultado
    window.location.href = respuesta.ok ? 'citas.php?exito=3' : 'citas.php?exito=0';
}





// no asistio algien
async function noAsistioCita(idCita, event)
{
    event.preventDefault();
    mostrarModalNoAsistio(idCita);
}

function mostrarModalNoAsistio(idCita)
{
    const contenedor = document.getElementById('contenedor-modal');
    const main = document.getElementById('mainAOcultar');

    main.classList.add('oculto');
    contenedor.innerHTML = `
        <div class="tarjeta">
            <fieldset>
                <p>¿Marcar esta cita como "No asistió"?
                    Esta acción no se puede deshacer.
                </p>
            </fieldset>
            <div class="acciones-formulario">
                <button type="button" class="btn-secundario" onclick="window.location.href='citas.php'">Regresar</button>
                <button type="button" class="btn" onclick="ejecutarFetchNoAsistio(${idCita})">Continuar</button>
            </div>
        </div>
    `;
}

async function ejecutarFetchNoAsistio(idCita) {
    const respuesta = await fetch(`../controllers/citas.php?accion=noAsistio&id_cita=${encodeURIComponent(idCita)}`, {
        method: "GET"
    });
    window.location.href = respuesta.ok ? 'citas.php?exito=4' : 'citas.php?exito=0';
}

// Muestra "No hay coincidencias" en cada tabla cuando la busqueda oculta todas sus citas
function actualizarSinCoincidencias()
{
    document.querySelectorAll('tbody').forEach(tbody =>
    {
        const filas = tbody.querySelectorAll('tr[data-fecha]');
        if (!filas.length) return;
        let aviso = tbody.querySelector('tr.sin-coincidencias');
        if (!aviso)
        {
            aviso = document.createElement('tr');
            aviso.className = 'sin-coincidencias';
            const celda = document.createElement('td');
            celda.colSpan = tbody.closest('table')?.querySelectorAll('thead th').length || 1;
            celda.textContent = 'No hay coincidencias para la búsqueda.';
            aviso.appendChild(celda);
            tbody.appendChild(aviso);
        }
        aviso.hidden = [...filas].some(f => !f.classList.contains('oculto'));
    });
}

document.addEventListener('DOMContentLoaded', function()
{
    const nombre = document.getElementById('buscarNombre');
    const fecha = document.getElementById('fecha');
    if (nombre) nombre.addEventListener('input', actualizarSinCoincidencias);
    if (fecha) fecha.addEventListener('change', actualizarSinCoincidencias);
});
