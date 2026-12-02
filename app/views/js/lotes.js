const dialogoLote = document.getElementById('dialogo-lote');
const busquedaProducto = document.getElementById('lote-producto');
const idProducto = document.getElementById('lote-producto-id');
const campoProveedor = document.getElementById('lote-proveedor');
const campoCantidad = document.getElementById('lote-cantidad');
const errorLimiteCantidad = document.getElementById('error-limite-cantidad');
const formularioLote = document.getElementById('formulario-lote');
const listaProductos = document.getElementById('lista_productos_lote');
const productos = listaProductos.getElementsByTagName('li');

function ocultarErrorLimiteCantidad() {
    if (errorLimiteCantidad) {
        errorLimiteCantidad.hidden = true;
        errorLimiteCantidad.textContent = '';
    }
}

function actualizarLimiteCantidad(producto) {
    if (!campoCantidad) {
        return;
    }
    ocultarErrorLimiteCantidad();
    if (!producto) {
        campoCantidad.removeAttribute('max');
        return;
    }

    const existenciaMaxima = Number(producto.dataset.existenciaMaxima);
    if (!Number.isFinite(existenciaMaxima) || existenciaMaxima <= 0) {
        campoCantidad.removeAttribute('max');
        return;
    }

    campoCantidad.max = String(existenciaMaxima);
}

campoCantidad.addEventListener('input', ocultarErrorLimiteCantidad);

formularioLote.addEventListener('submit', (evento) => {
    if (campoCantidad.max === '' || campoCantidad.value === ''
        || Number(campoCantidad.value) <= Number(campoCantidad.max)) {
        return;
    }

    evento.preventDefault();
    if (errorLimiteCantidad) {
        errorLimiteCantidad.textContent = `No puedes registrar una cantidad mayor a la permitida del producto, solo puedes agregar un máximo de ${campoCantidad.max}.`;
        errorLimiteCantidad.hidden = false;
    }
    campoCantidad.focus();
});

busquedaProducto.addEventListener('focus', () => {
    document.querySelectorAll('.lista-resultados').forEach((lista) => {
        lista.style.display = 'none';
    });
    listaProductos.style.display = 'block';
});

busquedaProducto.addEventListener('input', () => {
    idProducto.value = '';
    campoProveedor.value = '';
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
document.getElementById('cerrar-dialogo-lote').addEventListener('click', () => dialogoLote.close());

const productoRestaurado = Array.from(productos).find((producto) => producto.dataset.id === idProducto.value);
if (productoRestaurado) {
    busquedaProducto.value = productoRestaurado.textContent.trim();
    campoProveedor.value = productoRestaurado.dataset.proveedor;
    actualizarLimiteCantidad(productoRestaurado);
}

if (dialogoLote.dataset.abrir === '1') {
    dialogoLote.showModal();
}
