<?php

if (session_status() === PHP_SESSION_NONE)
{
    
    session_start();
    
}
require_once '../models/conexion_db.php';
require_once '../models/Cliente.php';
$conexion=ConexionDB::obtenerConexion();
$action=$_GET['action'] ?? '';

if ($action==='logout')
{
    $_SESSION=array();
    if (ini_get("session.use_cookies"))
    {
        $params=session_get_cookie_params();
        setcookie(session_name(),'',time()-42000,$params["path"],$params["domain"],$params["secure"],$params["httponly"]);
    }
    session_destroy();
    header("Location: ../views/login.php");
    exit();
}

if (isset($_SESSION['usuario']) && $_SERVER['REQUEST_METHOD'] !== 'POST')
{
    header("Location: ../views/inicio.php");
    exit();
}
 
$error='';

if ($_SERVER['REQUEST_METHOD']==='POST')
{
    $usuario=trim($_POST['usuario'] ?? '');
    $password=trim($_POST['password'] ?? '');
    if (empty($usuario) || empty($password))
    {
        $error='ingrese su usuario y contraseña.';
    }
    else
    {
        $datosUsuario=ConexionDB::buscarUsuarioPorNombre($conexion, $usuario);

        if ($datosUsuario)
        {
            if ($datosUsuario['estado'] !== 'activo')
            {
                $error="La cuenta se encuentra inactiva.";
            }
            elseif (password_verify($password, $datosUsuario['contrasena'])
                || (!password_get_info((string)$datosUsuario['contrasena'])['algo'] && hash_equals((string)$datosUsuario['contrasena'], $password)))
            {
                // Si la contrasena estaba guardada sin cifrar (cuentas viejas), se cifra en este momento
                if (!password_get_info((string)$datosUsuario['contrasena'])['algo'])
                {
                    $cifrar=$conexion->prepare("UPDATE usuarios SET contrasena = ? WHERE id_usuario = ?");
                    $cifrar->execute([password_hash($password, PASSWORD_DEFAULT), $datosUsuario['id_usuario']]);
                }
                session_regenerate_id(true);
                ConexionDB::registrarUltimoAcceso($conexion, $datosUsuario['id_usuario']);
                session_unset();
                $_SESSION['id_usuario']=$datosUsuario['id_usuario'];
                $_SESSION['empleado_asociado']=$datosUsuario['nombre_empleado'] ?? null;
                $_SESSION['horario_empleado']=$datosUsuario['horario_empleado'] ?? null;
                $_SESSION['puesto_empleado']=$datosUsuario['puesto_empleado'] ?? null;
                $_SESSION['id_empleado']=$datosUsuario['id_empleado'] ?? null;
                $_SESSION['usuario']=$usuario;
                $_SESSION['rol']=$datosUsuario['rol'];
                if ($_SESSION['rol'] === 'cliente')
                {
                    header("Location: ../views/cliente/index.php");
                    exit();
                }
                else
                {
                    header("Location: ../views/inicio.php");
                    exit();
                }
            }
            else
            {
                // Mismo mensaje que cuando el usuario no existe: no se revela que usuarios hay
                $error="usuario o contraseña incorrectos.";
            }
        }
        else
        {
            // no es empleado: se busca entre los clientes (su usuario y contrasena estan en la tabla clientes)
            $cliente=Cliente::obtenerPorUsuario($usuario);

            if ($cliente && password_verify($password, $cliente['contrasena']))
            {
                session_regenerate_id(true);
                session_unset();
                // solo id_cliente: sin $_SESSION['usuario'] no puede abrir las paginas de empleados
                $_SESSION['id_cliente']=$cliente['id_cliente'];
                Cliente::registrarUltimoAcceso((int)$cliente['id_cliente']);
                $_SESSION['cliente_nombre']=$cliente['nombre'];
                header("Location: ../views/cliente/mis_mascotas.php");
                exit();
            }
            else
            {
                $error="usuario o contraseña incorrectos.";
            }
        }
    }
}

// el login es uno solo: el error se muestra ahi
if ($error !== '')
{
    $_SESSION['errores']=[ucfirst($error)];
    // se recuerda el usuario escrito (nunca la contraseña) para no volver a teclearlo
    $_SESSION['old']=['usuario'=>is_string($_POST['usuario'] ?? null) ? trim($_POST['usuario']) : ''];
}
header("Location: ../views/login.php");
exit();