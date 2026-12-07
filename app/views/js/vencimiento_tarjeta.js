// Vencimiento de tarjeta como MM/AA, igual que viene impreso en la tarjeta.
// Funciona igual en Chrome y Firefox (el campo "month" en Firefox es texto libre).

// Convierte MM/AA a AAAA-MM, que es lo que espera el servidor
function vencimientoAAAAMM(valor) {
    const texto = String(valor || '').trim();
    const m = texto.match(/^(0[1-9]|1[0-2])\s*\/\s*(\d{2})$/);
    return m ? '20' + m[2] + '-' + m[1] : texto;
}

// Prepara un campo: solo numeros, la diagonal se pone sola
function prepararVencimiento(campo) {
    if (!campo || campo.dataset.listo) return;
    campo.dataset.listo = '1';
    campo.type = 'text';
    campo.inputMode = 'numeric';
    campo.maxLength = 5;
    campo.placeholder = 'MM/AA';
    campo.pattern = '(0[1-9]|1[0-2])/[0-9]{2}';
    campo.title = 'Mes y año como vienen en la tarjeta, por ejemplo 08/29';
    campo.addEventListener('input', () => {
        const d = campo.value.replace(/\D/g, '').slice(0, 4);
        campo.value = d.length > 2 ? d.slice(0, 2) + '/' + d.slice(2) : d;
        // Avisa si ya vencio
        const hoy = new Date();
        const actual = hoy.getFullYear() + '-' + String(hoy.getMonth() + 1).padStart(2, '0');
        const v = vencimientoAAAAMM(campo.value);
        campo.setCustomValidity(/^\d{4}-\d{2}$/.test(v) && v < actual ? 'La tarjeta está vencida.' : '');
    });
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-vencimiento]').forEach(prepararVencimiento);
});
