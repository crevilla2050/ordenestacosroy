<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include_once __DIR__ . '/db.php';

function printOrderElements($orderId, $printAll = true) {
    global $pdo;

    try {
        // Get table number for the order
        $stmt = $pdo->prepare("SELECT int_mesa FROM tbl_ordenes WHERE id_orden_id = ?");
        $stmt->execute([$orderId]);
        $table = $stmt->fetchColumn();

        // Print header info with styling
        echo "<div style='text-align: center; font-family: Arial, sans-serif;'>";
        echo "<div style='font-size: 24px; font-weight: bold;'>Orden: $orderId</div>";
        echo "<div style='font-size: 24px; font-weight: bold;'>Mesa: $table</div>";
        echo "<div style='margin: 10px 0;'>" . date('l d F Y, H:i:s') . "</div>";

        // Prepare query for order items
        if ($printAll) {
            $stmt = $pdo->prepare("SELECT * FROM vw_prods_x_orden WHERE `Orden` = ? AND `Activo` = '1'");
            $stmt->execute([$orderId]);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM vw_prods_x_orden WHERE `Orden` = ? AND `Activo` = '1' AND `Impreso` = 0");
            $stmt->execute([$orderId]);
        }

        $items = $stmt->fetchAll();

        if (!$items) {
            echo "<div>No hay productos para imprimir.</div>";
            echo "</div>";
            return;
        }

        echo "<div style='text-align: center; margin-top: 20px;'>";
        foreach ($items as $item) {
            echo "<div style='font-size: 18px; margin-bottom: 5px;'>" . htmlspecialchars($item['Cantidad']) . " x " . htmlspecialchars($item['Producto']) . "</div>";

            // Get variants/options for the item
            $stmtVar = $pdo->prepare("SELECT TxtTicket FROM vw_opciones_platillos_ticket WHERE IDPO = ?");
            $stmtVar->execute([$item['IDPO']]);
            $variants = $stmtVar->fetchAll(PDO::FETCH_COLUMN);

            if ($variants) {
                echo "<div style='font-size: 14px; color: #555; margin-left: 15px; margin-bottom: 10px;'>Opciones: " . htmlspecialchars(implode(" -- ", $variants)) . "</div>";
            }

            // Mark item as printed
            $stmtUpdate = $pdo->prepare("UPDATE tbl_prods_x_orden SET bool_impreso = 1 WHERE int_orden_id = ?");
            $stmtUpdate->execute([$orderId]);
        }
        echo "</div></div>";

    } catch (PDOException $e) {
        echo "ERROR: " . $e->getMessage() . "\n";
    }
}

// New code to call the function based on GET parameters and output the result
if (isset($_GET['order_id'])) {
    header('Content-Type: text/html; charset=utf-8');
    $orderId = intval($_GET['order_id']);
    printOrderElements($orderId, true);
} else {
    echo "Parámetros inválidos. Se requiere order_id.\n";
}
?>
