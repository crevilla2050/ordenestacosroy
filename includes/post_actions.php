<?php
// includes/post_actions.php

function handlePostAction($pdo) {
    $action = $_POST['action'];

    switch ($action) {
        case 'getProducts':
            if (isset($_POST['categoryId'])) getProductsHandler($pdo, intval($_POST['categoryId']));
            break;
        case 'getOrderItems':
            if (isset($_POST['orderId'])) getOrderItems($pdo, intval($_POST['orderId']));
            break;
        case 'addItem':
            if (isset($_POST['orderId'], $_POST['productId'], $_POST['quantity'])) addItem($pdo);
            break;
        case 'getVariants':
            if (isset($_POST['productId'])) getVariants($pdo, intval($_POST['productId']));
            break;
        case 'deleteItem':
            if (isset($_POST['itemId'])) deleteItem($pdo, intval($_POST['itemId']));
            break;
        case 'cancel_order':
            if (isset($_POST['order_id'])) handleCancelOrder($pdo, intval($_POST['order_id']));
            break;
        case 'saveOrder':
            echo json_encode(['success' => true]);
            exit;
        case 'printOrder':
            if (isset($_POST['orderId'])) {
                header('Location: print_order.php?order_id=' . intval($_POST['orderId']));
                exit;
            }
            break;
        case 'verifyElevatedUser':
            verifyElevatedUser($pdo);
            break;
    }
}

function handleCancelOrder($pdo, $orderId) {
    try {
        $stmt = $pdo->prepare("UPDATE tbl_ordenes SET chr_status_orden = 'Cancelada' WHERE int_order_id = ?");
        $stmt->execute([$orderId]);
        echo json_encode(['success' => true, 'message' => 'Orden cancelada correctamente']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Error al cancelar la orden: ' . $e->getMessage()]);
    }
    exit;
}

function getProductsHandler($pdo, $categoryId) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM vw_productos_con_precio WHERE id_categoria = ? AND int_activo = 1 AND tipo_precio = 'Normal' ORDER BY fl_ordenar");
        $stmt->execute([$categoryId]);
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($products);
    } catch (PDOException $e) {
        echo json_encode([]);
    }
    exit;
}

function getOrderItems($pdo, $orderId) {
    try {
        $stmt = $pdo->prepare("SELECT id_prod_x_orden, int_cantidad, producto, int_producto_id FROM vw_order_items WHERE int_order_id = ?");
        $stmt->execute([$orderId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($items);
    } catch (PDOException $e) {
        echo json_encode([]);
    }
    exit;
}

function addItem($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);

        $orderId = intval($input['orderId'] ?? 0);
        $productId = intval($input['productId'] ?? 0);
        $quantity = intval($input['quantity'] ?? 0);
        $variants = $input['variants'] ?? [];

        error_log("addItem called with orderId: $orderId, productId: $productId, quantity: $quantity, variants: " . json_encode($variants));

        if ($orderId <= 0 || $productId <= 0 || $quantity <= 0) {
            error_log("addItem failed due to invalid parameters");
            echo json_encode(['success' => false, 'error' => 'Invalid orderId, productId, or quantity']);
            exit;
        }

        $stmt = $pdo->prepare("INSERT INTO tbl_prods_x_orden (int_order_id, int_producto_id, int_cantidad, bool_activo) VALUES (?, ?, ?, 1)");
        $stmt->execute([$orderId, $productId, $quantity]);
        $itemId = $pdo->lastInsertId();

        error_log("addItem inserted item with id: $itemId");

        if (!empty($variants) && is_array($variants)) {
            $stmtVar = $pdo->prepare("INSERT INTO tbl_variantes_x_producto_x_orden (id_prod_x_orden, id_variante) VALUES (?, ?)");
            foreach ($variants as $variantId) {
                $stmtVar->execute([$itemId, intval($variantId)]);
                error_log("addItem inserted variant $variantId for item $itemId");
            }
        }

        echo json_encode(['success' => true, 'itemId' => $itemId]);
    } catch (PDOException $e) {
        error_log("addItem PDOException: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

function getVariants($pdo, $productId) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM vw_variantes_x_platillo WHERE `ID Producto` = ? COLLATE utf8mb4_general_ci AND `Tipo Precio` = ? COLLATE utf8mb4_general_ci");
        if (!$stmt->execute([$productId, 1])) {
            error_log("getVariants execute failed: " . implode(", ", $stmt->errorInfo()));
        }
        $variants = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($variants === false) {
            error_log("getVariants fetchAll failed: " . implode(", ", $stmt->errorInfo()));
            $variants = [];
        }
        echo json_encode($variants);
    } catch (PDOException $e) {
        error_log("getVariants PDOException: " . $e->getMessage());
        echo json_encode([]);
    }
    exit;
}

function deleteItem($pdo, $itemId) {
    try {
        $stmtVar = $pdo->prepare("DELETE FROM tbl_prods_orden_opciones WHERE id_prod_x_orden = ?");
        $stmtVar->execute([$itemId]);

        $stmt = $pdo->prepare("DELETE FROM tbl_prods_x_orden WHERE id_prod_x_orden = ?");
        $stmt->execute([$itemId]);

        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

function verifyElevatedUser($pdo) {
    // Implementation placeholder
}
