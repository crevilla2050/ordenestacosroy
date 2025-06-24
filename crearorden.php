<?php
session_start();
require_once 'db.php';
require_once 'functions.php';

// Check user authentication and authorization
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Set control fecha session variable
$idControlFechaResult = getAndStoreLastControlFechaId();
if ($idControlFechaResult === false) {
    $_SESSION['id_control_fecha'] = 0; // Set default or handle error as needed
}
$idControlFecha = $_SESSION['id_control_fecha'];

// Get selected table from GET parameter
if (!isset($_GET['selected_table']) || empty($_GET['selected_table'])) {
    // No table selected, redirect back to main.php with error
    header('Location: main.php?error=no_table_selected');
    exit;
}

$mesa = intval($_GET['selected_table']);

try {
    $pdo->beginTransaction();

    // Get last ticket number
    $stmt = $pdo->query("SELECT * FROM tbl_ticket_cons ORDER BY id_ticketNrConsecutivo DESC LIMIT 1");
    $lastTicket = $stmt->fetch(PDO::FETCH_ASSOC);
    $newTicketNumber = $lastTicket ? intval($lastTicket['chr_ticketConsecutivo']) + 1 : 1;

    // Insert new ticket consecutive
    $stmt = $pdo->prepare("INSERT INTO tbl_ticket_cons (chr_ticketConsecutivo) VALUES (:ticketNumber)");
    $stmt->execute(['ticketNumber' => $newTicketNumber]);

    $newTicketId = $pdo->lastInsertId();

    // Insert new consecutivo
    $stmt = $pdo->prepare("INSERT INTO tbl_consecutivo (chr_consecutivo) VALUES (:consecutivo)");
    $stmt->execute(['consecutivo' => $newTicketId + 1]);

    // Insert new order
    $now = date('Y-m-d H:i:s');
    $status = 'Abierta';

    $stmt = $pdo->prepare("INSERT INTO tbl_ordenes (dt_horafecha_orden, int_mesa, int_consecutivo, chr_status_orden, id_control_fecha) VALUES (:now, :mesa, :consecutivo, :status, :idControlFecha)");
    $stmt->execute([
        'now' => $now,
        'mesa' => $mesa,
        'consecutivo' => $newTicketId,
        'status' => $status,
        'idControlFecha' => $idControlFecha
    ]);

    $newOrderId = $pdo->lastInsertId();

    // Assign order to personal (user)
    $userId = $_SESSION['user_id'];
    $stmt = $pdo->prepare("INSERT INTO tbl_ordenes_personal (id_orden_id, id_personal) VALUES (:orderId, :userId)");
    $stmt->execute(['orderId' => $newOrderId, 'userId' => $userId]);

    $pdo->commit();

    header('Location: llenaorden.php?order_id=' . $newOrderId);
    exit;
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['error'] = 'Error creating new order: ' . $e->getMessage();
    header('Location: main.php');
    exit;
}
?>
