document.addEventListener("DOMContentLoaded", () => {
    const normalizar = (texto) => (texto || '').normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();
    const buscador = document.querySelector(".buscador-inteligente");
    // Por defecto filtra filas de tabla; otra página puede indicar qué filtrar con data-filas (ej. tarjetas)
    // Opcional: data-sin-resultados con el id de un mensaje que se muestra si nada coincide
    const sinResultados = document.getElementById(buscador?.dataset.sinResultados || "");
    // El mensaje de "no se encontró" no se filtra como si fuera una fila más
    const filas = [...document.querySelectorAll(buscador?.dataset.filas || ".tabla-envoltura tbody tr")].filter(f => f !== sinResultados);

    if (buscador && filas.length > 0) {
        buscador.addEventListener("input", (e) => {
            const palabras = normalizar(e.target.value).split(/\s+/).filter(Boolean);
            let visibles = 0;
            
            filas.forEach(fila => {
                const textoFila = normalizar(fila.textContent);

                if (palabras.length === 0 || palabras.every(p => textoFila.includes(p))) {
                    fila.style.display = ""; 
                    visibles++;
                } else {
                    fila.style.display = "none"; 
                }
            });

            if (sinResultados) sinResultados.hidden = visibles > 0;
        });
    }
});


/*document.addEventListener("DOMContentLoaded", () => {
    const buscador = document.querySelector(".buscador-inteligente");

    if (buscador) {
        buscador.addEventListener("input", (e) => {
            const textoBusqueda = e.target.value.toLowerCase().trim();
            const filas = document.querySelectorAll(".tabla-ancha tbody tr");

            filas.forEach(fila => {
                // Obtenemos únicamente la columna 1 donde se encuentra el ID y la columna 2 donde se encuentra el nombre
                const id = fila.querySelector("td:nth-child(1)")?.textContent.toLowerCase() || "";
                const nombre = fila.querySelector("td:nth-child(2)")?.textContent.toLowerCase() || "";
                
                // Combinamos solo esos dos textos para evaluar la coincidencia
                const textoFila = id + " " + nombre;

                if (textoBusqueda === "" || textoFila.includes(textoBusqueda)) {
                    fila.style.display = ""; 
                } else {
                    fila.style.display = "none"; 
                }
            });
        });
    }
});*/