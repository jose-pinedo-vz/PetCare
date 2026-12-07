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
        return limpio === '' ? 'Sin dato' : limpio;
    };

    const fecha = (valor) => {
        const limpio = String(valor ?? '').trim();
        if (limpio === '') return 'Sin dato';
        const partes = limpio.slice(0, 10).split('-');
        if (partes.length !== 3) return limpio;
        const hora = limpio.length > 10 ? ' ' + limpio.slice(11, 16) : '';
        return partes[2] + '/' + partes[1] + '/' + partes[0] + (hora === ' 00:00' ? '' : hora);
    };

    const edad = (valor) => {
        const nacimiento = new Date(String(valor ?? '').slice(0, 10) + 'T00:00:00');
        if (Number.isNaN(nacimiento.getTime())) return 'Sin dato';
        const hoy = new Date();
        let meses = (hoy.getFullYear() - nacimiento.getFullYear()) * 12 + (hoy.getMonth() - nacimiento.getMonth());
        if (hoy.getDate() < nacimiento.getDate()) meses -= 1;
        if (meses < 0) return 'Sin dato';
        if (meses < 12) return meses + (meses === 1 ? ' mes' : ' meses');
        const anios = Math.floor(meses / 12);
        return anios + (anios === 1 ? ' año' : ' años');
    };

    const crear = (etiqueta, clase, contenidoTexto) => {
        const elemento = document.createElement(etiqueta);
        if (clase) elemento.className = clase;
        if (contenidoTexto !== undefined) elemento.textContent = contenidoTexto;
        return elemento;
    };

    const seccion = (titulo, datos, destacada) => {
        const caja = crear('section', 'ficha-hotel-seccion' + (destacada ? ' ficha-hotel-seccion--destacada' : ''));
        caja.appendChild(crear('h4', '', titulo));
        const lista = crear('dl', 'ficha-hotel-datos');
        datos.forEach(([nombre, valor]) => {
            const fila = crear('div');
            fila.appendChild(crear('dt', '', nombre));
            fila.appendChild(crear('dd', '', valor));
            lista.appendChild(fila);
        });
        caja.appendChild(lista);
        return caja;
    };

    const mostrar = (id) => {
        const f = fichas[id];
        if (!f) return;
        contenido.replaceChildren();

        const cabecera = crear('div', 'ficha-hotel-cabecera');
        if (f.fotografia && String(f.fotografia).trim() !== '') {
            const foto = crear('img');
            foto.src = '../../' + String(f.fotografia).trim();
            foto.alt = 'Foto de ' + texto(f.mascota);
            cabecera.appendChild(foto);
        }
        const titulo = crear('div');
        titulo.appendChild(crear('h3', '', texto(f.mascota)));
        titulo.appendChild(crear('p', '', [f.especie, f.raza, f.sexo].map((v) => String(v ?? '').trim()).filter(Boolean).join(' · ') || 'Sin dato'));
        titulo.appendChild(crear('p', '', 'HT-' + f.id_reservacion + ' · Jaula J-' + texto(f.id_jaula) + ' · ' + texto(f.estado)));
        cabecera.appendChild(titulo);
        contenido.appendChild(cabecera);

        contenido.appendChild(seccion('Alimentación', [
            ['Alimento habitual', texto(f.alimentacion_habitual)],
            ['Cantidad', texto(f.cantidad_alimento)],
            ['Horario de alimentación', texto(f.horario_alimentacion)],
        ], true));

        contenido.appendChild(seccion('Medicamentos', [
            ['Medicamentos durante la estancia', texto(f.medicamentos_estancia)],
            ['Horario de medicamentos', texto(f.horario_medicamentos)],
            ['Medicamentos habituales', texto(f.medicamentos_mascota)],
        ], true));

        contenido.appendChild(seccion('Estancia', [
            ['Entrada', fecha(f.fecha_entrada)],
            ['Salida', fecha(f.fecha_salida)],
            ['Noches', texto(f.num_noches)],
            ['Servicios adicionales', texto(f.servicios_adicionales)],
            ['Necesidades especiales', texto(f.necesidades_especiales)],
            ['Observaciones de la estancia', texto(f.observaciones_estancia)],
        ]));

        contenido.appendChild(seccion('Salud y cuidado', [
            ['Edad', edad(f.edad)],
            ['Peso', f.peso ? f.peso + ' kg' : 'Sin dato'],
            ['Tamaño', texto(f.tamanio)],
            ['Color', texto(f.color)],
            ['Temperamento', texto(f.temperamento)],
            ['Restricciones para manejo', texto(f.restricciones_para_manejo)],
            ['Alergias', texto(f.alergias)],
            ['Enfermedades', texto(f.enfermedades)],
            ['Condiciones especiales', texto(f.condiciones_especiales)],
            ['Última desparasitación', fecha(f.ultima_desparasitacion)],
        ]));

        const cajaVacunas = crear('section', 'ficha-hotel-seccion');
        cajaVacunas.appendChild(crear('h4', '', 'Vacunas'));
        if (Array.isArray(f.vacunas) && f.vacunas.length) {
            const lista = crear('ul', 'ficha-hotel-vacunas');
            f.vacunas.forEach((v) => {
                lista.appendChild(crear('li', '', texto(v.nombre) + ': aplicada ' + fecha(v.fecha_aplicacion) + (v.fecha_proxima ? ', próxima ' + fecha(v.fecha_proxima) : '')));
            });
            cajaVacunas.appendChild(lista);
        } else {
            cajaVacunas.appendChild(crear('p', '', 'Sin vacunas registradas.'));
        }
        contenido.appendChild(cajaVacunas);

        contenido.appendChild(seccion('Contacto', [
            ['Dueño', texto(f.cliente)],
            ['Teléfono del dueño', texto(f.telefono_cliente)],
            ['Correo', texto(f.correo)],
            ['Persona que recoge', texto(f.persona_recoge)],
            ['Teléfono de emergencia', texto(f.telefono_emergencia)],
        ]));

        if (String(f.observaciones_mascota ?? '').trim() !== '') {
            contenido.appendChild(seccion('Observaciones de la mascota', [['Observaciones', texto(f.observaciones_mascota)]]));
        }

        contenido.scrollTop = 0;
        modal.showModal();
    };

    document.addEventListener('click', (evento) => {
        const boton = evento.target.closest('[data-ficha-hotel]');
        if (boton) {
            mostrar(boton.dataset.fichaHotel);
            return;
        }
        if (evento.target.closest('[data-cerrar-ficha-hotel]')) {
            modal.close();
        }
    });

    modal.addEventListener('click', (evento) => {
        if (evento.target === modal) modal.close();
    });
});
