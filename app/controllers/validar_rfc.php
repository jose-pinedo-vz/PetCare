<?php
function validarRfc(string $palabra)
{
    $errores=[];
    $largo=strlen($palabra);
    if($largo<12||$largo>13)
    {
        $errores[]="El RFC debe tener 12 o 13 caracteres.";
        return $errores;
    }
    
    if($largo==12)
    {
        if(!ctype_alpha($palabra[0])||!ctype_alpha($palabra[1])||!ctype_alpha($palabra[2]))
        {
            $errores[]="Los 3 primeros caracteres deben ser letras (persona moral).";
        }
        $inicioNum=3;
    }
    if ($largo==13)
    {
        if(!ctype_alpha($palabra[0])||!ctype_alpha($palabra[1])||!ctype_alpha($palabra[2])||!ctype_alpha($palabra[3]))
        {
            $errores[]="Los 4 primeros caracteres deben ser letras (persona física).";
        }
        $inicioNum=4;
    }
    
    $numerosValidos = true;
    for($i=0;$i<6;$i++)
    {
        if(!ctype_digit($palabra[$i+$inicioNum]))
        {
            $numerosValidos = false;
        }
    }
    if(!$numerosValidos)
    {
        $errores[]="Después de las letras deben ir 6 números con la fecha en formato AAMMDD.";
    }
    else
    {
        $fecha=substr($palabra,$inicioNum,6);
        $año=(int) substr($fecha,0,2);
        $mes=(int) substr($fecha,2,2);
        $dia=(int) substr($fecha,4,2);

        if ($mes>12||$mes<1)
        {
            $errores[]="El mes de la fecha del RFC debe estar entre 01 y 12.";
        }
        if ($dia>31||$dia<1)
        {
            $errores[]="El día de la fecha del RFC debe estar entre 01 y 31.";
        }
    }

    $ultimo=substr($palabra,-3);
    if (!ctype_alnum($ultimo)) 
    {
        $errores[]= "Los últimos 3 caracteres (homoclave) solo pueden ser letras o números.";
    }
    return $errores;
}
