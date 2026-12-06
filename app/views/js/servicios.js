
// desplegables listos, aquiq solo hay que mandar llamar este archivo dentro de js
// lo unico que se teene que hacer es agregarle el atributo data-otro al select que se quiera convertir en input
// de esta manera
// <select data-otro>...</select>


// modifica el select: con "Otro" aparece una caja para escribir el valor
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

    // Muestra u oculta la caja segun la opcion elegida
    function actualizar()
    {
        const esOtro = select.selectedOptions[0] === opcionOtro;
        input.style.display = esOtro ? '' : 'none';
        input.required = esOtro;
        if (!esOtro)
        {
            opcionOtro.value = 'Otro';
            input.value = '';
        }
        else
        {
            opcionOtro.value = input.value.trim() || 'Otro';
        }
    }

    // Valor anterior tras un error: viene como primera opcion
    const primera = select.options[0];
    if (primera && primera.value !== '' && primera !== opcionOtro)
    {
        const igual = [...select.options].find(o => o !== primera && o.value === primera.value);
        const texto = primera.value;
        primera.remove();
        if (igual)
        {
            igual.selected = true;
        }
        else
        {
            // Era un valor escrito en "Otro"
            opcionOtro.selected = true;
            input.value = texto;
        }
    }

    select.addEventListener('change', () =>
    {
        actualizar();
        if (select.selectedOptions[0] === opcionOtro) input.focus();
    });

    input.addEventListener('input', () =>
    {
        opcionOtro.value = input.value.trim() || 'Otro';
    });

    actualizar();
}



// manda llamar la funcion y le pasa el id
document.addEventListener('DOMContentLoaded', () =>
{
    document.querySelectorAll('select[data-otro]').forEach(s => otroTipoCorte(s));
});