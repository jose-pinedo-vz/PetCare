<?php
session_start();
require_once __DIR__ . '/../../models/Publico.php';
require_once __DIR__ . '/../../models/Mascota.php';

$paginaActiva = 'adopcion';
// Solo consulta: la adopcion o compra se hace en sucursal
$animales = Publico::mascotasDisponibles();

?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Adopción y venta</title>
    <link rel="stylesheet" href="../css/v2/cliente.css?v=20261206">
</head>

<body>
    <?php include __DIR__ . '/../layout/menu_cliente.php'; ?>

    <main class="contenedor">

        <div>
            <h1 class="titulo-pagina">Mascotas en adopción y venta</h1>
            <p class="subtitulo-pagina">Conoce a las mascotas que buscan hogar. La adopción o compra se hace en la sucursal.</p>
        </div>

        <div class="grupo-botones buscador-productos">
            <input class="campo__entrada buscador-inteligente" type="search" maxlength="50" placeholder="Buscar por especie, raza o color" autocomplete="off"
                   aria-label="Buscar mascota" data-filas=".rejilla-tarjetas > .tarjeta" data-sin-resultados="sin-resultados">
        </div>

        <div class="rejilla-tarjetas">
            <?php foreach ($animales as $an):
                $img = trim((string)($an['fotografia'] ?? ''));
                $esAdopcion = $an['estado'] === 'Adopcion';
                // Si la raza ya dice la especie no se repite
                $raza = trim((string)$an['raza']);
                $titulo = stripos($raza, (string)$an['especie']) === 0 ? $raza : trim($an['especie'] . ' ' . $raza);
            ?>
            <div class="tarjeta tarjeta-mascota">
                <?php if ($img !== '' && is_file(__DIR__ . '/../../../' . ltrim($img, '/'))): ?>
                    <img class="foto-marcador foto-marcador--mascota" src="../../../<?= htmlspecialchars(ltrim($img, '/')) ?>" alt="<?= htmlspecialchars($titulo) ?>">
                <?php else: ?>
                    <div class="foto-marcador foto-marcador--mascota">Foto de la mascota</div>
                <?php endif; ?>
                <h3 class="tarjeta-mascota__nombre"><?= htmlspecialchars($titulo) ?></h3>
                <p class="tarjeta-mascota__dato"><?= htmlspecialchars((string)$an['sexo']) ?> · <?= textoEdadMascota($an['fecha_de_nacimiento']) ?> · <?= htmlspecialchars((string)$an['color']) ?></p>
                <p class="tarjeta-mascota__dato"><?= htmlspecialchars((string)$an['caracteristicas']) ?></p>
                <p class="tarjeta-mascota__dato"><?= $esAdopcion ? 'Sin costo' : '$' . number_format((float)$an['precio_de_venta'], 2) ?></p>
                <div class="grupo-etiquetas">
                    <span class="etiqueta etiqueta--exito"><?= $esAdopcion ? 'En adopción' : 'En venta' ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <!-- Lo muestra buscador_inteligente.js cuando lo escrito no coincide con ninguna tarjeta -->
        <p class="aviso" id="sin-resultados" hidden>No encontramos mascotas con esa búsqueda.</p>
        <?php if (empty($animales)): ?>
            <p class="aviso">Por ahora no hay mascotas en adopción o venta.</p>
        <?php endif; ?>
    </main>

    <footer class="pie-pagina">
        <p>&copy; 2026 Veterinaria PetCare. Todos los derechos reservados.</p>
    </footer>
    <script src="../js/buscador_inteligente.js?v=<?= filemtime(__DIR__ . '/../js/buscador_inteligente.js') ?>"></script>
</body>

</html>
