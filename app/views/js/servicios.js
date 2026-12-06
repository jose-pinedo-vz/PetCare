
// desplegables listos, aquiq solo hay que mandar llamar este archivo dentro de js
// lo unico que se teene que hacer es agregarle el atributo data-otro al select que se quiera convertir en input
// de esta manera
// <select data-otro>...</select>


// modifica el select para que se conbierta en un input
function otroTipoCorte(select, maxLen = 100)
{
    if (!select) return;

    const opcionOtro = [...select.options].find(o => o.value === 'Otro');
    if (!opcionOtro) return;

    const input = document.createElement('input');
    input.type = 'text';
    input.className = select.className;
    input.placeholder = 'Escribe cuál';
    input.maxLength = maxLen;
    input.style.display = 'none';
    select.insertAdjacentElement('afterend', input);

    select.addEventListener('change', () =>
    {
        const elegida = select.selectedOptions[0];

        // recuperar elementos despues de la pagina se alla recargado
        const repetida = elegida && [...select.options].filter(o => o.value === elegida.value).length > 1;

        if (elegida && elegida.value !== '' && elegida.value !== 'Otro' && !repetida)
        {
            input.value = elegida.value;
            opcionOtro.value = elegida.value;
            elegida.remove();
            opcionOtro.selected = true;
            input.style.display = '';
            input.required = true;
        }

        const esOtro = select.selectedOptions[0] === opcionOtro;
        input.style.display = esOtro ? '' : 'none';
        input.required = esOtro;
        if (esOtro)
        {
            input.focus();
        }
        else
        {
            opcionOtro.value = 'Otro';
            input.value = '';
        }
    });

    input.addEventListener('input', () =>
    {
        opcionOtro.value = input.value.trim() || 'Otro';
    });
}



// manda llamar la funcion y le pasa el id
document.addEventListener('DOMContentLoaded', () =>
{
    document.querySelectorAll('select[data-otro]').forEach(s => otroTipoCorte(s));
});