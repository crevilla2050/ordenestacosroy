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
        case 'getItemVariants':
            if (isset($_POST['itemId'])) getItemVariants($pdo, intval($_POST['itemId']));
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
        case 'getProductVariants':
            if (isset($_POST['productId'])) getProductVariants($pdo, intval($_POST['productId']));
            break;
        case 'saveProductVariants':
            saveProductVariants($pdo);
            break;
        case 'getProductVariantsFromView':
            if (isset($_POST['productId'])) getProductVariantsFromView($pdo, intval($_POST['productId']));
            break;
        case 'getProductById':
            if (isset($_POST['productId'])) getProductByIdHandler($pdo, intval($_POST['productId']));
            break;
    }
}

function getProductByIdHandler($pdo, $productId) {
    try {
        $stmt = $pdo->prepare("SELECT id_producto, chr_nombre_prod, precio_actual FROM vw_productos_con_precio WHERE id_producto = ? LIMIT 1");
        $stmt->execute([$productId]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($product) {
            echo json_encode($product);
        } else {
            echo json_encode(['error' => 'Product not found']);
        }
    } catch (PDOException $e) {
        echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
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

function getProductVariants($pdo, $productId) {
    try {
        $stmt = $pdo->prepare("SELECT id_variante_pl FROM tbl_prods_variantes WHERE id_producto = ? AND int_activo = 1");
        $stmt->execute([$productId]);
        $variants = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($variants);
    } catch (PDOException $e) {
        echo json_encode([]);
    }
    exit;
}

function getProductVariantsFromView($pdo, $productId) {
    try {
        error_log("getProductVariantsFromView called with productId: $productId");
        $stmt = $pdo->prepare("SELECT DISTINCT `ID Variante` AS id_variante_pl FROM vw_variantes_x_platillo WHERE `ID Producto` = ? COLLATE utf8mb4_general_ci");
        $stmt->execute([$productId]);
        $variants = $stmt->fetchAll(PDO::FETCH_ASSOC);
        error_log("Variants fetched: " . json_encode($variants));
        echo json_encode($variants);
    } catch (PDOException $e) {
        error_log("getProductVariantsFromView PDOException: " . $e->getMessage());
        echo json_encode([]);
    }
    exit;
}

function saveProductVariants($pdo) {
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        $productId = intval($input['productId'] ?? 0);
        $variants = $input['variants'] ?? [];

        if ($productId <= 0) {
            echo json_encode(['success' => false, 'error' => 'Invalid product ID']);
            exit;
        }

        // Begin transaction
        $pdo->beginTransaction();

        // Delete existing variants for product
        $stmtDelete = $pdo->prepare("DELETE FROM tbl_prods_variantes WHERE id_producto = ?");
        $stmtDelete->execute([$productId]);

        // Insert new variants
        $stmtInsert = $pdo->prepare("INSERT INTO tbl_prods_variantes (id_producto, id_variante, int_activo) VALUES (?, ?, 1)");
        foreach ($variants as $variantId) {
            $stmtInsert->execute([$productId, intval($variantId)]);
        }

        $pdo->commit();

        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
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
        // Temporarily remove bool_activo filter for testing
        $stmt = $pdo->prepare("SELECT Orden AS int_orden_id, IDPO AS id_prod_x_orden, Producto AS producto, `ID Prod` AS int_producto_id, Cantidad AS int_cantidad FROM vw_prods_x_orden WHERE Orden = ? and Activo = 1 ");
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

        $stmt = $pdo->prepare("INSERT INTO tbl_prods_x_orden (int_orden_id, int_producto_id, int_cantidad, bool_activo, dt_horafecha_pedido) VALUES (?, ?, ?, 1, NOW())");
        $stmt->execute([$orderId, $productId, $quantity]);
        $itemId = $pdo->lastInsertId();

        error_log("addItem inserted item with id: $itemId");

        if (!empty($variants) && is_array($variants)) {
            $stmtVar = $pdo->prepare("INSERT INTO tbl_prods_orden_opciones (id_prod_x_orden, id_variante_platillo) VALUES (?, ?)");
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
        // Only update bool_activo in tbl_prods_x_orden as tbl_prods_orden_opciones does not have this column
        $stmt = $pdo->prepare("UPDATE tbl_prods_x_orden SET bool_activo = 0 WHERE id_prod_x_orden = ?");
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

function getItemVariants($pdo, $itemId) {
    try {
        $stmt = $pdo->prepare("SELECT v.chr_variante_nombre AS Variante FROM tbl_prods_orden_opciones o JOIN tbl_variantes_platillos v ON o.id_variante_platillo = v.id_variante_pl WHERE o.id_prod_x_orden = ?");
        $stmt->execute([$itemId]);
        $variants = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($variants);
    } catch (PDOException $e) {
        echo json_encode([]);
    }
    exit;
}
