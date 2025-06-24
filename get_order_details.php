<?php
session_start();
require_once 'db.php';

// Check user authentication
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json');

if (!isset($_GET['order_id'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing order_id parameter']);
    exit;
}

$orderId = intval($_GET['order_id']);

try {
    // Debug: log received order_id
    error_log("get_order_details.php called with order_id: " . $orderId);

    $stmt = $pdo->prepare("SELECT `Orden`, `Comanda`, `Consecutivo`, `Mesa`, `Cantidad`, `Producto`, `HoraFecha` FROM vw_prods_x_orden WHERE Orden = :order_id AND Activo = 1 ORDER BY HoraFecha ASC");
    $stmt->execute(['order_id' => $orderId]);
    $orderDetails = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Debug: log number of rows returned
    error_log("Number of order details rows: " . count($orderDetails));

    // Return order details as JSON with debug info
    echo json_encode([
        'order_id_received' => $orderId,
        'rows_returned' => count($orderDetails),
        'orderDetails' => $orderDetails
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
}
?>
