const dialogoLote = document.getElementById('dialogo-lote');
const busquedaProducto = document.getElementById('lote-producto');
const idProducto = document.getElementById('lote-producto-id');
const campoProveedor = document.getElementById('lote-proveedor');
const campoPrecio = document.getElementById('lote-precio');
const campoUbicacion = document.getElementById('lote-ubicacion');
const campoCantidad = document.getElementById('lote-cantidad');
const listaProductos = document.getElementById('lista_productos_lote');
const productos = listaProductos.getElementsByTagName('li');

function actualizarLimiteCantidad(producto) {
    if (!campoCantidad) {
        return;
    }
    if (!producto) {
        campoCantidad.removeAttribute('max');
        return;
    }

    const existenciaMaxima = Number(producto.dataset.existenciaMaxima);
    if (!Number.isFinite(existenciaMaxima) || existenciaMaxima <= 0) {
        campoCantidad.removeAttribute('max');
        return;
    }

    // Solo cabe lo que falta para llegar al maximo
    const existenciaActual = Number(producto.dataset.existenciaActual) || 0;
    campoCantidad.max = String(Math.max(0, existenciaMaxima - existenciaActual));
}

busquedaProducto.addEventListener('focus', () => {
    document.querySelectorAll('.lista-resultados').forEach((lista) => {
        lista.style.display = 'none';
    });
    listaProductos.style.display = 'block';
});

busquedaProducto.addEventListener('input', () => {
    idProducto.value = '';
    campoProveedor.value = '';
    campoPrecio.value = '';
    campoUbicacion.value = '';
    actualizarLimiteCantidad(null);
    const textoFiltro = busquedaProducto.value.toLocaleLowerCase('es');
    listaProductos.style.display = 'block';

    for (const producto of productos) {
        producto.style.display = producto.textContent.toLocaleLowerCase('es').includes(textoFiltro)
            ? ''
            : 'none';
    }
});

for (const producto of productos) {
    producto.addEventListener('click', () => {
        busquedaProducto.value = producto.textContent.trim();
        idProducto.value = producto.dataset.id;
        campoProveedor.value = producto.dataset.proveedor;
        const precioCompra = Number(producto.dataset.precioCompra);
        campoPrecio.value = precioCompra > 0 ? precioCompra.toFixed(2) : '';
        campoUbicacion.value = producto.dataset.ubicacion || '';
        actualizarLimiteCantidad(producto);
        listaProductos.style.display = 'none';
    });
}

document.addEventListener('click', (evento) => {
    if (!evento.target.closest('.contenedor-buscador')) {
        listaProductos.style.display = 'none';
    }
});

document.getElementById('abrir-formulario-lote').addEventListener('click', () => dialogoLote.showModal());
document.getElementById('cerrar-dialogo-lote').addEventListener('click', () => {
    const erroresLote = dialogoLote.querySelector('.msg-error');
    if (erroresLote) {
        erroresLote.remove();
    }
    document.getElementById('formulario-lote').reset();
    busquedaProducto.value = '';
    idProducto.value = '';
    campoProveedor.value = '';
    document.getElementById('lote-caducidad').value = '';
    document.getElementById('lote-precio').value = '';
    document.getElementById('lote-ubicacion').value = '';
    campoCantidad.value = '';
    actualizarLimiteCantidad(null);
    listaProductos.style.display = 'none';
    for (const producto of productos) {
        producto.style.display = '';
    }
    dialogoLote.close();
});

const productoRestaurado = Array.from(productos).find((producto) => producto.dataset.id === idProducto.value);
if (productoRestaurado) {
    busquedaProducto.value = productoRestaurado.textContent.trim();
    campoProveedor.value = productoRestaurado.dataset.proveedor;
    actualizarLimiteCantidad(productoRestaurado);
}

if (dialogoLote.dataset.abrir === '1') {
    dialogoLote.showModal();
}
