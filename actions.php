<?php
error_log('actions.php loaded');
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
error_log('Request method: ' . $_SERVER['REQUEST_METHOD']);
error_log('Session user_id: ' . (isset($_SESSION['user_id']) ? $_SESSION['user_id'] : 'not set'));
require_once 'db.php';
require_once 'functions.php';

// Check user authentication and authorization
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Set control fecha session variable
$idControlFechaResult = getAndStoreLastControlFechaId();
error_log('getAndStoreLastControlFechaId() returned: ' . var_export($idControlFechaResult, true));
if ($idControlFechaResult === false || !isset($_SESSION['id_control_fecha']) || $_SESSION['id_control_fecha'] <= 0) {
    // Insert new control fecha record if invalid or missing
    try {
        $stmtInsertControl = $pdo->prepare("INSERT INTO tbl_control_fechas (dt_fecha_calendario, dt_comienzo_labores) VALUES (CURDATE(), NOW())");
        $stmtInsertControl->execute();
        $newControlFechaId = $pdo->lastInsertId();
        $_SESSION['id_control_fecha'] = $newControlFechaId;
        $idControlFecha = $newControlFechaId;
        error_log('Inserted new control fecha with id: ' . $newControlFechaId);
    } catch (Exception $e) {
        error_log('Error inserting new control fecha: ' . $e->getMessage());
        $_SESSION['id_control_fecha'] = 0;
        $idControlFecha = 0;
    }
} else {
    $idControlFecha = $_SESSION['id_control_fecha']; // Guarda el ID de control de fecha en la sesión
        }
        error_log('POST data received: ' . json_encode($_POST));

        // New endpoints for llenaorden.php AJAX and form actions

        if (isset($_POST['action'])) {
            $action = $_POST['action'];

            if ($action === 'getProducts' && isset($_POST['categoryId'])) {
                $categoryId = intval($_POST['categoryId']);
                $stmt = $pdo->prepare("SELECT * FROM vw_products_catprecio WHERE CatID = ? AND Activo = 1 ORDER BY Ordenar");
                $stmt->execute([$categoryId]);
                $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
                header('Content-Type: application/json');
                echo json_encode($products);
                exit;
            }

            if ($action === 'getOrderItems' && isset($_POST['orderId'])) {
                $orderId = intval($_POST['orderId']);
                $stmt = $pdo->prepare("
                    SELECT 
                        pxo.id_prod_x_orden,
                        pxo.int_cantidad,
                        p.Producto AS producto,
                        pxo.int_producto_id
                    FROM tbl_prods_x_orden pxo
                    LEFT JOIN vw_products_catprecio p ON p.ID = pxo.int_producto_id
                    WHERE pxo.int_orden_id = ? AND pxo.bool_activo = 1
                    ORDER BY pxo.id_prod_x_orden ASC
                ");
                $stmt->execute([$orderId]);
                $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
                header('Content-Type: application/json');
                echo json_encode($items);
                exit;
            }

            if ($action === 'addItem' && isset($_POST['orderId'], $_POST['productId'], $_POST['quantity'])) {
                $orderId = intval($_POST['orderId']);
                $productId = intval($_POST['productId']);
                $quantity = intval($_POST['quantity']);
                $variants = isset($_POST['variants']) ? $_POST['variants'] : [];
                if ($quantity <= 0) {
                    http_response_code(400);
                    echo json_encode(['error' => 'Cantidad debe ser mayor que cero']);
                    exit;
                }
                try {
                    $pdo->beginTransaction();
                    // Insert item into tbl_prods_x_orden
                    $stmt = $pdo->prepare("INSERT INTO tbl_prods_x_orden (int_orden_id, int_producto_id, int_cantidad, bool_activo, dt_horafecha_pedido, bool_impreso, int_tipo_precio) VALUES (?, ?, ?, 1, NOW(), 0, 1)");
                    $stmt->execute([$orderId, $productId, $quantity]);
                    $lastInsertId = $pdo->lastInsertId();

                    // Insert variants if any
                    if (!empty($variants) && is_array($variants)) {
                        $stmtVar = $pdo->prepare("INSERT INTO tbl_opciones_platillos (id_prod_x_orden, id_variante) VALUES (?, ?)");
                        foreach ($variants as $variantId) {
                            $stmtVar->execute([$lastInsertId, intval($variantId)]);
                        }
                    }
                    $pdo->commit();
                    echo json_encode(['success' => true]);
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    http_response_code(500);
                    echo json_encode(['error' => 'Error al agregar el producto: ' . $e->getMessage()]);
                }
                exit;
            }
            if ($action === 'getVariants' && isset($_POST['productId'])) {
                $productId = intval($_POST['productId']);
                $stmt = $pdo->prepare("
                    SELECT 
                        pv.id_variante AS variant_id,
                        v.chr_variante_nombre AS variant_name
                    FROM tbl_prods_variantes pv
                    JOIN tbl_variantes_platillos v ON pv.id_variante = v.id_variante_pl
                    WHERE pv.id_producto = ? AND pv.int_activo = 1
                    group by pv.id_variante
                    ORDER BY v.fl_ordenar
                ");
                $stmt->execute([$productId]);
                $variants = $stmt->fetchAll(PDO::FETCH_ASSOC);
                header('Content-Type: application/json');
                echo json_encode($variants);
                exit;
            }

            if ($action === 'deleteItem' && isset($_POST['itemId'])) {
                $itemId = intval($_POST['itemId']);
                $stmt = $pdo->prepare("UPDATE tbl_prods_x_orden SET bool_activo = 0 WHERE id_prod_x_orden = ?");
                $stmt->execute([$itemId]);
                echo json_encode(['success' => true]);
                exit;
            }

            if ($action === 'saveOrder' && isset($_POST['orderId'])) {
                $orderId = intval($_POST['orderId']);
                // Commit items logic (simplified)
                // For now, just respond success
                echo json_encode(['success' => true]);
                exit;
            }

            if ($action === 'printOrder' && isset($_POST['orderId'])) {
                $orderId = intval($_POST['orderId']);
                // Redirect to print_order.php with order_id
                header('Location: print_order.php?order_id=' . $orderId);
                exit;
            }
        }

        // New action: verifyElevatedUser
        if ($action === 'verifyElevatedUser' && isset($_POST['username'], $_POST['password'])) {
            $username = trim($_POST['username']);
            $password = $_POST['password'];

            // Verify credentials and user_level >= 3
            $stmtUser = $pdo->prepare("SELECT id_usuario, chr_username, chr_password_hash, int_status FROM tbl_usuarios WHERE chr_username = ?");
            $stmtUser->execute([$username]);
            $user = $stmtUser->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['chr_password_hash']) && intval($user['int_status']) >= 3) {
                // Success
                header('Content-Type: application/json');
                echo json_encode(['success' => true]);
                exit;
            } else {
                // Failure
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Credenciales inválidas o usuario no autorizado.']);
                exit;
            }
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        // New endpoints for llenaorden.php AJAX and form actions

        if (isset($_POST['action'])) {
            $action = $_POST['action'];

            if ($action === 'getProducts' && isset($_POST['categoryId'])) {
                $categoryId = intval($_POST['categoryId']);
                $stmt = $pdo->prepare("SELECT * FROM vw_products_catprecio WHERE CatID = ? AND Activo = 1 ORDER BY Ordenar");
                $stmt->execute([$categoryId]);
                $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
                header('Content-Type: application/json');
                echo json_encode($products);
                exit;
            }

            if ($action === 'getOrderItems' && isset($_POST['orderId'])) {
                $orderId = intval($_POST['orderId']);
                $stmt = $pdo->prepare("
                    SELECT 
                        pxo.id_prod_x_orden,
                        pxo.int_cantidad,
                        p.Producto AS producto,
                        pxo.int_producto_id
                    FROM tbl_prods_x_orden pxo
                    LEFT JOIN vw_products_catprecio p ON p.ID = pxo.int_producto_id
                    WHERE pxo.int_orden_id = ? AND pxo.bool_activo = 1
                    ORDER BY pxo.id_prod_x_orden ASC
                ");
                $stmt->execute([$orderId]);
                $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
                header('Content-Type: application/json');
                echo json_encode($items);
                exit;
            }

            if ($action === 'addItem' && isset($_POST['orderId'], $_POST['productId'], $_POST['quantity'])) {
                $orderId = intval($_POST['orderId']);
                $productId = intval($_POST['productId']);
                $quantity = intval($_POST['quantity']);
                $variants = isset($_POST['variants']) ? $_POST['variants'] : [];
                if ($quantity <= 0) {
                    http_response_code(400);
                    echo json_encode(['error' => 'Cantidad debe ser mayor que cero']);
                    exit;
                }
                try {
                    $pdo->beginTransaction();
                    // Insert item into tbl_prods_x_orden
                    $stmt = $pdo->prepare("INSERT INTO tbl_prods_x_orden (int_orden_id, int_producto_id, int_cantidad, bool_activo, dt_horafecha_pedido, bool_impreso, int_tipo_precio) VALUES (?, ?, ?, 1, NOW(), 0, 1)");
                    $stmt->execute([$orderId, $productId, $quantity]);
                    $lastInsertId = $pdo->lastInsertId();

                    // Insert variants if any
                    if (!empty($variants) && is_array($variants)) {
                        $stmtVar = $pdo->prepare("INSERT INTO tbl_opciones_platillos (id_prod_x_orden, id_variante) VALUES (?, ?)");
                        foreach ($variants as $variantId) {
                            $stmtVar->execute([$lastInsertId, intval($variantId)]);
                        }
                    }
                    $pdo->commit();
                    echo json_encode(['success' => true]);
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    http_response_code(500);
                    echo json_encode(['error' => 'Error al agregar el producto: ' . $e->getMessage()]);
                }
                exit;
            }
            if ($action === 'getVariants' && isset($_POST['productId'])) {
                $productId = intval($_POST['productId']);
                $stmt = $pdo->prepare("
                    SELECT 
                        pv.id_variante AS variant_id,
                        v.chr_variante_nombre AS variant_name
                    FROM tbl_prods_variantes pv
                    JOIN tbl_variantes_platillos v ON pv.id_variante = v.id_variante_pl
                    WHERE pv.id_producto = ? AND pv.int_activo = 1
                    group by pv.id_variante
                    ORDER BY v.fl_ordenar
                ");
                $stmt->execute([$productId]);
                $variants = $stmt->fetchAll(PDO::FETCH_ASSOC);
                header('Content-Type: application/json');
                echo json_encode($variants);
                exit;
            }

            if ($action === 'deleteItem' && isset($_POST['itemId'])) {
                $itemId = intval($_POST['itemId']);
                $stmt = $pdo->prepare("UPDATE tbl_prods_x_orden SET bool_activo = 0 WHERE id_prod_x_orden = ?");
                $stmt->execute([$itemId]);
                echo json_encode(['success' => true]);
                exit;
            }

            if ($action === 'saveOrder' && isset($_POST['orderId'])) {
                $orderId = intval($_POST['orderId']);
                // Commit items logic (simplified)
                // For now, just respond success
                echo json_encode(['success' => true]);
                exit;
            }

            if ($action === 'printOrder' && isset($_POST['orderId'])) {
                $orderId = intval($_POST['orderId']);
                // Redirect to print_order.php with order_id
                header('Location: print_order.php?order_id=' . $orderId);
                exit;
            }

            // New action: verifyElevatedUser
            if ($action === 'verifyElevatedUser' && isset($_POST['username'], $_POST['password'])) {
                $username = trim($_POST['username']);
                $password = $_POST['password'];

                // Verify credentials and user_level >= 3
                $stmtUser = $pdo->prepare("SELECT id_usuario, chr_username, chr_password_hash, int_status FROM tbl_usuarios WHERE chr_username = ?");
                $stmtUser->execute([$username]);
                $user = $stmtUser->fetch(PDO::FETCH_ASSOC);

                if ($user && password_verify($password, $user['chr_password_hash']) && intval($user['int_status']) >= 3) {
                    // Success
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true]);
                    exit;
                } else {
                    // Failure
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Credenciales inválidas o usuario no autorizado.']);
                    exit;
                }
            }
        }

if (isset($_POST['new_order']) && $_POST['new_order'] == '1') {
    error_log('New order creation block entered');
    error_log('Received comanda_number: ' . (isset($_POST['comanda_number']) ? $_POST['comanda_number'] : 'not set'));
    error_log('Received tipo_precio_id: ' . (isset($_POST['tipo_precio_id']) ? $_POST['tipo_precio_id'] : 'not set'));
    error_log('Received table_id: ' . (isset($_POST['table_id']) ? $_POST['table_id'] : 'not set'));
    error_log('Session id_control_fecha: ' . (isset($_SESSION['id_control_fecha']) ? $_SESSION['id_control_fecha'] : 'not set'));

    // Handle new order creation with comanda number and tipo_precio_id
    $comandaNumber = isset($_POST['comanda_number']) ? trim($_POST['comanda_number']) : '';
    $tipoPrecioId = isset($_POST['tipo_precio_id']) ? intval($_POST['tipo_precio_id']) : 0;
    if ($comandaNumber === '' || !ctype_digit($comandaNumber) || strlen($comandaNumber) > 6) {
        $_SESSION['error'] = 'Número de comanda inválido. Debe ser numérico y hasta 6 dígitos.';
        header('Location: main.php');
        exit;
    }
    if ($tipoPrecioId <= 0) {
        $_SESSION['error'] = 'Tipo de precio inválido.';
        header('Location: main.php');
        exit;
    }
    try {
        // Insert new consecutive number into tbl_ticket_cons to get next int_consecutivo
        // Get max chr_ticketConsecutivo to increment
        $stmtMax = $pdo->prepare("SELECT MAX(chr_ticketConsecutivo) AS maxConsec FROM tbl_ticket_cons");
        $stmtMax->execute();
        $maxConsecRow = $stmtMax->fetch(PDO::FETCH_ASSOC);
        if (!$maxConsecRow || !isset($maxConsecRow['maxConsec'])) {
            $nextConsec = 1;
        } else {
            $maxConsecValue = $maxConsecRow['maxConsec'];
            if ($maxConsecValue === null) {
                $nextConsec = 1;
            } else {
                $nextConsec = intval($maxConsecValue) + 1;
            }
        }

        $stmtConsec = $pdo->prepare("INSERT INTO tbl_ticket_cons (chr_ticketConsecutivo) VALUES (?)");
        $stmtConsec->execute([$nextConsec]);
        $intConsecutivo = $pdo->lastInsertId();

        // Get id_control_fecha from session
        $idControlFecha = isset($_SESSION['id_control_fecha']) ? intval($_SESSION['id_control_fecha']) : 0;

        // If id_control_fecha is 0 or invalid, insert a new control fecha record
        if ($idControlFecha <= 0) {
            try {
                $stmtInsertControl = $pdo->prepare("INSERT INTO tbl_control_fechas (dt_fecha_calendario, dt_comienzo_labores) VALUES (CURDATE(), NOW())");
                $stmtInsertControl->execute();
                $newControlFechaId = $pdo->lastInsertId();
                $_SESSION['id_control_fecha'] = $newControlFechaId;
                $idControlFecha = $newControlFechaId;
                error_log('Inserted new control fecha with id: ' . $newControlFechaId);
            } catch (Exception $e) {
                error_log('Error inserting new control fecha before order insert: ' . $e->getMessage());
                $_SESSION['error'] = 'Error interno al crear la orden.';
                header('Location: main.php');
                exit;
            }
        }

        // Get int_mesa from POST data
        $intMesa = isset($_POST['table_id']) && ctype_digit($_POST['table_id']) ? intval($_POST['table_id']) : null;
        if ($intMesa === null) {
            error_log('int_mesa (table_id) is missing or invalid in POST data');
            $_SESSION['error'] = 'Mesa inválida o no seleccionada.';
            header('Location: main.php');
            exit;
        }

        // Insert new order with comanda number, int_consecutivo, id_control_fecha, int_mesa, dt_horafecha_orden
        $stmtInsert = $pdo->prepare("INSERT INTO tbl_ordenes (int_nr_comanda, chr_status_orden, int_consecutivo, id_control_fecha, int_mesa, dt_horafecha_orden) VALUES (?, 'Abierta', ?, ?, ?, NOW())");
        $stmtInsert->execute([$comandaNumber, $intConsecutivo, $idControlFecha, $intMesa]);
        $newOrderId = $pdo->lastInsertId();
        if ($newOrderId) {
            // Insert into tbl_precio_tipo_ordenes
            $stmtInsertTipo = $pdo->prepare("INSERT INTO tbl_precio_tipo_ordenes (id_orden, id_tipo_precio) VALUES (?, ?)");
            $stmtInsertTipo->execute([$newOrderId, $tipoPrecioId]);

            header('Location: llenaorden.php?order_id=' . $newOrderId);
            exit;
        } else {
            $_SESSION['error'] = 'Error al crear la orden.';
            header('Location: main.php');
            exit;
        }
    } catch (Exception $e) {
        error_log('Error creating new order: ' . $e->getMessage());
        $_SESSION['error'] = 'Error al crear la orden: ' . $e->getMessage();
        header('Location: main.php');
        exit;
    }
}

        if (isset($_POST['modify_order'])) {
            // Implement Post/Redirect/Get pattern to avoid form resubmission on back/refresh
            if (isset($_POST['selected_table']) && !empty($_POST['selected_table'])) {
                $tableId = intval($_POST['selected_table']);
                $stmt = $pdo->prepare("SELECT id_orden_id FROM tbl_ordenes WHERE int_mesa = ? AND chr_status_orden = 'Abierta' LIMIT 1");
                $stmt->execute([$tableId]);
                $existingOrder = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($existingOrder) {
                    header('Location: llenaorden.php?order_id=' . $existingOrder['id_orden_id']);
                    exit;
                } else {
                    // Create new order for the selected table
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
        if (isset($_POST['cancel_order'])) {
            error_log('Cancel order block entered');
            $orderId = isset($_POST['order_id']) ? intval($_POST['order_id']) : 0;
            error_log('Cancel order for orderId: ' . $orderId);

            // Check current user level
            $currentUserId = $_SESSION['user_id'];
            $stmtUser = $pdo->prepare("SELECT int_status FROM tbl_usuarios WHERE id_usuario = ?");
            $stmtUser->execute([$currentUserId]);
            $currentUser = $stmtUser->fetch(PDO::FETCH_ASSOC);
            $currentUserLevel = $currentUser ? intval($currentUser['int_status']) : 0;

            // Check if elevated user verification is provided
            $elevatedUserVerified = isset($_POST['elevated_user_verified']) && $_POST['elevated_user_verified'] == '1';

            if ($orderId > 0) {
                if ($currentUserLevel >= 3 || $elevatedUserVerified) {
                    try {
                        $stmt = $pdo->prepare("UPDATE tbl_ordenes SET chr_status_orden = 'Cancelada' WHERE id_orden_id = ?");
                        $stmt->execute([$orderId]);
                        error_log('Order cancellation query executed');
                        $_SESSION['message'] = 'Orden cancelada correctamente.';
                    } catch (Exception $e) {
                        error_log('Error canceling order: ' . $e->getMessage());
                        $_SESSION['error'] = 'Error al cancelar la orden: ' . $e->getMessage();
                    }
                } else {
                    error_log('User not authorized to cancel order');
                    $_SESSION['error'] = 'No está autorizado para cancelar esta orden. Se requiere autenticación de un usuario con nivel 3 o superior.';
                }
            } else {
                error_log('Invalid order ID for cancellation');
                $_SESSION['error'] = 'ID de orden inválido para cancelar.';
            }
            error_log('Redirecting to main.php after cancellation');
            header('Location: main.php');
            exit;
        }


    } catch (Exception $e) {
        error_log('Exception caught in actions.php: ' . $e->getMessage());
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['error'] = 'Error processing action: ' . $e->getMessage();
        header('Location: main.php');
        exit;
    }
} else {
    header('Location: main.php');
    exit;
}
?>
