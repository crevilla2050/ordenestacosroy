<?php
// includes/modify_order.php

function handleModifyOrder($pdo) {
    if (isset($_POST['selected_table']) && !empty($_POST['selected_table'])) {
        $tableId = intval($_POST['selected_table']);
        $stmt = $pdo->prepare("SELECT id_orden_id FROM tbl_ordenes WHERE int_mesa = ? AND chr_status_orden = 'Abierta' LIMIT 1");
        $stmt->execute([$tableId]);
        $existingOrder = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($existingOrder) {
            header('Location: llenaorden.php?order_id=' . $existingOrder['id_orden_id']);
            exit;
        } else {
            $stmtInsert = $pdo->prepare("INSERT INTO tbl_ordenes (int_mesa, chr_status_orden, dt_fecha_creacion) VALUES (?, 'Abierta', NOW())");
            $stmtInsert->execute([$tableId]);
            $newOrderId = $pdo->lastInsertId();
            if ($newOrderId) {
                header('Location: llenaorden.php?order_id=' . $newOrderId);
                exit;
            } else {
                header('Location: main.php?error=order_creation_failed');
                exit;
            }
        }
    } elseif (isset($_POST['order_id']) && !empty($_POST['order_id'])) {
        $orderId = intval($_POST['order_id']);
        header('Location: llenaorden.php?order_id=' . $orderId);
        exit;
    } else {
        header('Location: main.php');
        exit;
    }
}
