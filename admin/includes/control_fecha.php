<?php
// includes/control_fecha.php

function initializeControlFecha($pdo) {
    $idControlFechaResult = getAndStoreLastControlFechaId();
    if ($idControlFechaResult === false || !isset($_SESSION['id_control_fecha']) || $_SESSION['id_control_fecha'] <= 0) {
        try {
            $stmt = $pdo->prepare("INSERT INTO tbl_control_fechas (dt_fecha_calendario, dt_comienzo_labores) VALUES (CURDATE(), NOW())");
            $stmt->execute();
            $newId = $pdo->lastInsertId();
            $_SESSION['id_control_fecha'] = $newId;
            return $newId;
        } catch (Exception $e) {
            error_log('Error inserting control fecha: ' . $e->getMessage());
            $_SESSION['id_control_fecha'] = 0;
            return 0;
        }
    }
    return $_SESSION['id_control_fecha'];
}
