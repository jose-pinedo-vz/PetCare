<?php
// El boton Consulta ahora usa atender_cita.php
header('Location: atender_cita.php?id_consulta=' . (int)($_GET['id_consulta'] ?? 0));
exit();
