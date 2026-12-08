document.addEventListener("DOMContentLoaded", async function ()
{
    const producto = document.getElementById('ProductoUtilizado');
    if (!producto) return;
    const piezas = document.getElementById('Piezas');
    const costo = document.getElementById('costoPiezas');

    // Muestra el costo del producto y limita las piezas a la existencia
    function actualizarCosto()
    {
        const opcion = producto.selectedOptions[0];
        if (!piezas || !costo) return;
        if (!opcion || !opcion.dataset.precio) {
            // Antes decia: Se suma al total de la cita.
            costo.textContent = 'Incluido en el precio del servicio.';
            return;
        }
        const existencia = Number(opcion.dataset.existencia);
        piezas.max = String(Math.min(99, existencia));
        const cantidad = Number(piezas.value) || 0;
        piezas.setCustomValidity(cantidad > existencia ? 'Solo hay ' + existencia + ' pieza(s) disponibles.' : '');
        costo.textContent = 'Costo del producto: $' + (cantidad * Number(opcion.dataset.precio)).toFixed(2) + ' (incluido en el precio del servicio).'; // antes: se suma al total de la cita
    }
    producto.addEventListener('change', actualizarCosto);
    if (piezas) piezas.addEventListener('input', actualizarCosto);

    try
    {
        const respuesta = await fetch('../controllers/servicioDesparacitacion.php?accion=mostrarProductos');
        const datos = await respuesta.json();
        const aviso = document.getElementById('avisoSinProductos');

        if (!datos.length) {
            if (aviso) aviso.hidden = false;
            return;
        }

        const valorAnterior = producto.dataset.old || '';
        for (const item of datos)
        {
            const option = document.createElement('option');
            option.value = item.id_producto;
            option.textContent = item.nombre + ' ($' + Number(item.precio_venta).toFixed(2) + ' c/u, ' + item.existencia + ' disp.)';
            option.dataset.precio = item.precio_venta;
            option.dataset.existencia = item.existencia;
            if (String(item.id_producto) === valorAnterior) option.selected = true;
            producto.appendChild(option);
        }
        actualizarCosto();
    }
    catch (error)
    {
        producto.innerHTML = '<option value="">Error al cargar los productos</option>';
    }
});