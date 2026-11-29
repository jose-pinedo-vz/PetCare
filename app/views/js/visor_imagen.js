document.addEventListener('DOMContentLoaded', function () {
  var modal = document.getElementById('modal-visor-imagen');
  if (!modal) {
    modal = document.createElement('div');
    modal.id = 'modal-visor-imagen';
    modal.className = 'modal-visor';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.setAttribute('aria-label', 'Visor de imagen');
    modal.innerHTML =
      '<span class="btn-cerrar-visor" title="Cerrar (Esc)">&times;</span>' +
      '<div class="visor-contenido">' +
      '<img id="imagen-ampliada" src="" alt="Imagen ampliada" title="Haz clic para cerrar">' +
      '<div id="pie-imagen-ampliada" class="pie-visor"></div>' +
      '</div>';
    document.body.appendChild(modal);
  }

  var imgAmpliada = document.getElementById('imagen-ampliada');
  var pie = document.getElementById('pie-imagen-ampliada');
  var btnCerrar = modal.querySelector('.btn-cerrar-visor');

  function abrirModal(src, titulo) {
    imgAmpliada.src = src;
    pie.textContent = titulo || '';
    modal.classList.add('activo');
    document.body.style.overflow = 'hidden';
  }

  function cerrarModal() {
    modal.classList.remove('activo');
    document.body.style.overflow = '';
    imgAmpliada.src = '';
  }

  document.addEventListener('click', function (e) {
    var target = e.target;
    if (target && target.classList.contains('foto-miniatura')) {
      abrirModal(target.getAttribute('data-full') || target.src, target.getAttribute('data-title') || '');
    }
  });

  btnCerrar.addEventListener('click', function (e) {
    e.stopPropagation();
    cerrarModal();
  });

  modal.addEventListener('click', function (e) {
    if (e.target === modal || e.target === imgAmpliada || e.target.classList.contains('visor-contenido')) {
      cerrarModal();
    }
  });

  document.addEventListener('keydown', function (e) {
    if ((e.key === 'Escape' || e.key === 'Esc') && modal.classList.contains('activo')) {
      cerrarModal();
    }
  });
});
