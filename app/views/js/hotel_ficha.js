document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('modal-ficha-hotel');
    const contenido = document.getElementById('contenido-ficha-hotel');
    const fuente = document.getElementById('datos-fichas-hotel');
    if (!modal || !contenido || !fuente) return;

    let fichas = {};
    try {
        fichas = JSON.parse(fuente.textContent || '{}') || {};
    } catch (error) {
        fichas = {};
    }

    const texto = (valor) => {
        const limpio = String(valor ?? '').trim();
        return limpio === '' ? '-' : limpio;
    };

    const fecha = (valor) => {
        const limpio = String(valor ?? '').trim();
        if (limpio === '') return '-';
        const partes = limpio.slice(0, 10).split('-');
        if (partes.length !== 3) return limpio;
        const hora = limpio.length > 10 ? limpio.slice(11, 16) : '';
        return partes[2] + '/' + partes[1] + '/' + partes[0] + (hora && hora !== '00:00' ? ' ' + hora : '');
    };

    const campo = (etiqueta, valor, completo) => {
        const caja = document.createElement('div');
        if (completo) caja.className = 'campo-completo';
        const titulo = document.createElement('span');
        titulo.className = 'label-campo';
        titulo.textContent = etiqueta;
        const dato = document.createElement('span');
        dato.textContent = valor;
        caja.append(titulo, dato);
        return caja;
    };

    const mostrar = (id) => {
        const f = fichas[id];
        if (!f) return;
        const vacunas = Array.isArray(f.vacunas) && f.vacunas.length
            ? f.vacunas.map((v) => texto(v.nombre) + ' (' + fecha(v.fecha_aplicacion) + ')').join(', ')
            : '-';
        const medicamentos = [f.medicamentos_estancia, f.medicamentos_mascota]
            .map((v) => String(v ?? '').trim())
            .filter((v, i, lista) => v !== '' && lista.indexOf(v) === i)
            .join(' / ');
        const observaciones = [f.observaciones_estancia, f.observaciones_mascota]
            .map((v) => String(v ?? '').trim())
            .filter((v, i, lista) => v !== '' && lista.indexOf(v) === i)
            .join(' / ');

        contenido.replaceChildren(
            campo('Nombre', texto(f.mascota)),
            campo('Dueño', texto(f.cliente)),
            campo('Especie', texto(f.especie)),
            campo('Raza', texto(f.raza)),
            campo('Sexo', texto(f.sexo)),
            campo('Color', texto(f.color)),
            campo('Peso (kg)', texto(f.peso)),
            campo('Tamaño', texto(f.tamanio)),
            campo('Folio', 'HT-' + f.id_reservacion),
            campo('Jaula', f.id_jaula ? 'J-' + f.id_jaula : '-'),
            campo('Entrada', fecha(f.fecha_entrada)),
            campo('Salida', fecha(f.fecha_salida)),
            campo('Alimento habitual', texto(f.alimentacion_habitual)),
            campo('Cantidad de alimento', texto(f.cantidad_alimento)),
            campo('Horario de alimentación', texto(f.horario_alimentacion)),
            campo('Horario de medicamentos', texto(f.horario_medicamentos)),
            campo('Persona que recoge', texto(f.persona_recoge)),
            campo('Teléfono de emergencia', texto(f.telefono_emergencia)),
            campo('Temperamento', texto(f.temperamento)),
            campo('Última desparasitación', fecha(f.ultima_desparasitacion)),
            campo('Medicamentos', texto(medicamentos), true),
            campo('Alergias', texto(f.alergias), true),
            campo('Enfermedades', texto(f.enfermedades), true),
            campo('Necesidades especiales', texto(f.necesidades_especiales), true),
            campo('Servicios adicionales', texto(f.servicios_adicionales), true),
            campo('Vacunas', vacunas, true),
            campo('Observaciones', texto(observaciones), true)
        );
        modal.scrollTop = 0;
        modal.showModal();
    };

    document.addEventListener('click', (evento) => {
        const boton = evento.target.closest('[data-ficha-hotel]');
        if (boton) mostrar(boton.dataset.fichaHotel);
    });
});
