<?php
// includes/new_order.php

function handleNewOrder($pdo) {
    try {
        $comandaNumber = isset($_POST['comanda_number']) ? trim($_POST['comanda_number']) : '';
        $tipoPrecioId = isset($_POST['tipo_precio_id']) ? intval($_POST['tipo_precio_id']) : 0;
        $intMesa = isset($_POST['table_id']) && ctype_digit($_POST['table_id']) ? intval($_POST['table_id']) : null;

        if ($comandaNumber === '' || !ctype_digit($comandaNumber) || strlen($comandaNumber) > 6) {
            $_SESSION['error'] = 'Número de comanda inválido. Debe ser numérico y hasta 6 dígitos.';
            header('Location: main.php');
            exit;
        }
        if ($tipoPrecioId <= 0 || $intMesa === null) {
            $_SESSION['error'] = 'Tipo de precio o mesa inválida.';
            header('Location: main.php');
            exit;
        }

        // Get next ticket number
        $stmtMax = $pdo->prepare("SELECT MAX(chr_ticketConsecutivo) AS maxConsec FROM tbl_ticket_cons");
        $stmtMax->execute();
        $maxConsecRow = $stmtMax->fetch(PDO::FETCH_ASSOC);
        $nextConsec = isset($maxConsecRow['maxConsec']) ? intval($maxConsecRow['maxConsec']) + 1 : 1;

        $pdo->beginTransaction();
        $stmtConsec = $pdo->prepare("INSERT INTO tbl_ticket_cons (chr_ticketConsecutivo) VALUES (?)");
        $stmtConsec->execute([$nextConsec]);
        $intConsecutivo = $pdo->lastInsertId();

        $idControlFecha = $_SESSION['id_control_fecha'] ?? 0;
        if ($idControlFecha <= 0) {
            $stmtInsertControl = $pdo->prepare("INSERT INTO tbl_control_fechas (dt_fecha_calendario, dt_comienzo_labores) VALUES (CURDATE(), NOW())");
            $stmtInsertControl->execute();
            $idControlFecha = $pdo->lastInsertId();
            $_SESSION['id_control_fecha'] = $idControlFecha;
        }

        $stmtInsert = $pdo->prepare("INSERT INTO tbl_ordenes (int_nr_comanda, chr_status_orden, int_consecutivo, id_control_fecha, int_mesa, dt_horafecha_orden) VALUES (?, 'Abierta', ?, ?, ?, NOW())");
        $stmtInsert->execute([$comandaNumber, $intConsecutivo, $idControlFecha, $intMesa]);
        $newOrderId = $pdo->lastInsertId();

        $stmtInsertTipo = $pdo->prepare("INSERT INTO tbl_precio_tipo_ordenes (id_orden, id_tipo_precio) VALUES (?, ?)");
        $stmtInsertTipo->execute([$newOrderId, $tipoPrecioId]);

        $pdo->commit();
        header('Location: llenaorden.php?order_id=' . $newOrderId);
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Error creating new order: ' . $e->getMessage());
        $_SESSION['error'] = 'Error al crear la orden: ' . $e->getMessage();
        header('Location: main.php');
        exit;
    }
}
