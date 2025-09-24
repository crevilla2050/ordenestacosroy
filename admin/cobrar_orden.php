<?php
// cobrar_orden.php
// Order payment processing page converted from Gambas3 layout and logic

session_start();
require_once 'db.php';
require_once 'functions.php';

// Check user authentication and authorization
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Removed duplicate session_start and require_once calls
// require_once 'actions.php';   // Removed to prevent redirect conflicts

// Initialize variables
$fTotal = 0.0;
$fSubTotal = 0.0;
$fPagosRecibidos = 0.0;
$fRecibido = 0.0;
$fCambio = 0.0;
$fAcumPagosRecibidos = 0.0;
$fDescuento = 0.0;
$iOrdenCerrada = 0;
$iMyBol = 0;
$iFormaPago = 0;

$myOrder = isset($_GET['orden_id']) ? intval($_GET['orden_id']) : 0;
$myTicket = 0; // To be set from DB or session as needed

// Use $pdo from db.php as database connection
$conn = $pdo;

// Set idControlFecha from session
$idControlFecha = isset($_SESSION['id_control_fecha']) ? intval($_SESSION['id_control_fecha']) : 0;

// Get int_consecutivo (ticket number) for the order to use as id_ticket_IDNr
$idTicket = 0;
try {
    $stmtTicket = $conn->prepare("SELECT int_consecutivo FROM tbl_ordenes WHERE id_orden_id = ?");
    $stmtTicket->execute([$myOrder]);
    $rowTicket = $stmtTicket->fetch(PDO::FETCH_ASSOC);
    if ($rowTicket && isset($rowTicket['int_consecutivo'])) {
        $intConsecutivo = intval($rowTicket['int_consecutivo']);
        // Check if intConsecutivo exists in tbl_ticket_cons
        $stmtCheck = $conn->prepare("SELECT id_ticketNrConsecutivo FROM tbl_ticket_cons WHERE chr_ticketConsecutivo = ?");
        $stmtCheck->execute([strval($intConsecutivo)]);
        $rowCheck = $stmtCheck->fetch(PDO::FETCH_ASSOC);
        if ($rowCheck && isset($rowCheck['id_ticketNrConsecutivo'])) {
            $idTicket = intval($rowCheck['id_ticketNrConsecutivo']);
        } else {
            // Insert new ticket consecutivo
            $stmtInsert = $conn->prepare("INSERT INTO tbl_ticket_cons (chr_ticketConsecutivo) VALUES (?)");
            $stmtInsert->execute([strval($intConsecutivo)]);
            // Fetch the inserted id_ticketNrConsecutivo
            $stmtGetId = $conn->prepare("SELECT id_ticketNrConsecutivo FROM tbl_ticket_cons WHERE chr_ticketConsecutivo = ?");
            $stmtGetId->execute([strval($intConsecutivo)]);
            $rowGetId = $stmtGetId->fetch(PDO::FETCH_ASSOC);
            if ($rowGetId && isset($rowGetId['id_ticketNrConsecutivo'])) {
                $idTicket = intval($rowGetId['id_ticketNrConsecutivo']);
            } else {
                $idTicket = 0;
            }
        }
    }
} catch (Exception $e) {
    // Log error and keep $idTicket as 0
}

// Helper functions

function fChecaPagos($conn, $intOrdenID) {
    $fAcumulado = 0.0;
    $query = "SELECT tbl_ordenes_cerradas.fl_total AS Pago
              FROM tbl_ordenes_cerradas
              WHERE tbl_ordenes_cerradas.id_orden_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->execute([$intOrdenID]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($results as $row) {
        $fAcumulado += floatval($row['Pago']);
    }
    $stmt->closeCursor();
    return $fAcumulado;
}

function findPrice($pdo, $iIDProducto, $iTipoPrecio, $iControlFechaStart, $iControlFechaEnd = null) {
    $flMyPrice = -1;
    $sQuery = "SELECT 
                ANY_VALUE(tbl_control_fechas.id_control_fechas) AS IDCF,
                ANY_VALUE(tbl_productos.id_producto) AS ID_Prod,
                ANY_VALUE(tbl_productos.chr_nombre_prod) AS Producto,
                ANY_VALUE(tbl_precios_productos.dbl_precio) AS Precio,
                ANY_VALUE(tbl_precios_productos.dat_fecha_precio_activo) AS Fecha_Precio,
                ANY_VALUE(tbl_precios_productos.int_tipo_precio) AS Tipo_Precio,
                ANY_VALUE(tbl_precios_productos.bit_activo) AS Activo
               FROM tbl_precios_productos
               LEFT JOIN tbl_productos ON tbl_productos.id_producto = tbl_precios_productos.id_producto
               LEFT JOIN tbl_control_fechas ON DATE(tbl_control_fechas.dt_fecha_calendario) = DATE(tbl_precios_productos.dat_fecha_precio_activo)
               WHERE tbl_productos.int_activo = 1
                 AND tbl_productos.id_producto = ?
                 AND tbl_precios_productos.int_tipo_precio = ?
               ORDER BY tbl_control_fechas.id_control_fechas ASC";

    $stmt = $pdo->prepare($sQuery);
    $stmt->execute([$iIDProducto, $iTipoPrecio]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($results as $row) {
        if ($row['IDCF'] !== null && $row['IDCF'] <= $iControlFechaStart && $row['Activo'] == 1) {
            return floatval($row['Precio']);
        }
    }

    if ($flMyPrice == -1) {
        foreach ($results as $row) {
            if ($row['Activo'] == 1 && $row['Tipo_Precio'] == $iTipoPrecio) {
                return floatval($row['Precio']);
            }
        }
    }

    return 0.0;
}

function sCalculaCosto($conn, $intOrdenID) {
    $docV = array("", "0");
    $fTotal = 0.0;

    // Query products and prices for the order
    $query = "SELECT pxo.int_cantidad AS Cantidad, prod.chr_nombre_prod AS Producto, 
                     pxo.int_producto_id AS ID_Prod, pxo.bool_activo AS Activo, 
                     pxo.id_prod_x_orden AS IDPO
              FROM tbl_prods_x_orden pxo
              LEFT JOIN tbl_productos prod ON pxo.int_producto_id = prod.id_producto
              WHERE pxo.int_orden_id = ?
              ORDER BY pxo.id_prod_x_orden";

    if ($stmt = $conn->prepare($query)) {
        $stmt->execute([$intOrdenID]);
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($result as $row) {
            $cantidad = intval($row['Cantidad']);
            $producto = htmlspecialchars($row['Producto']);
            $activo = intval($row['Activo']);
            $precioUnitario = findPrice($conn, $row['ID_Prod'], 1, 0); // Example control date 0, price type 1
            $flTemporal = $precioUnitario * $cantidad;

            if ($activo === 1) {
                $fTotal += $flTemporal;
                $style = "font-size: medium;";
            } else {
                $style = "font-size: medium; text-decoration: line-through;";
            }

            $docV[0] .= "<tr style=\"$style\">";
            $docV[0] .= "<td align=\"center\" width=\"20%\">{$cantidad} x </td>";
            $docV[0] .= "<td width=\"65%\">{$producto}</td>";
            $docV[0] .= "<td align=\"right\" width=\"15%\">$ " . number_format($flTemporal, 2) . "</td>";
            $docV[0] .= "</tr>";
        }
        $stmt->closeCursor();
    }

    $docV[1] = strval($fTotal);
    return $docV;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_payment'])) {
    $fRecibido = floatval($_POST['txtRecibido'] ?? 0);
    $iFormaPago = intval($_POST['forma_pago'] ?? 0);
    $txtReferencia = trim($_POST['txtReferencia'] ?? '');
    $txtDescuento = floatval($_POST['txtDescuento'] ?? 0);
    $chkFactura = isset($_POST['chkFactura']) ? true : false;

    $fPagosRecibidos = fChecaPagos($conn, $myOrder);
    $fAcumPagosRecibidos = $fPagosRecibidos + $fRecibido;

    $flTemporal = sCalculaCosto($conn, $myOrder);
    $fTotal = floatval($flTemporal[1]);

    $fCambio = 0.0;
    $btnOKEnabled = false;
    $btnAddPagoEnabled = true;

    if ($fRecibido <= 0) {
        $errorMsg = "Por favor ingrese una cantidad válida";
    } else {
        // Payment logic simplified for PHP
        if ($fAcumPagosRecibidos >= $fTotal) {
            $fCambio = $fAcumPagosRecibidos - $fTotal;
            $fToRegister = $fRecibido - $fCambio;
        } else {
            $fToRegister = $fRecibido;
        }

        // Insert payment record
        $conn->beginTransaction();

        // Debug log for idTicket
        error_log('Inserting payment with idTicket: ' . $idTicket);

        if ($idTicket <= 0) {
            throw new Exception('Invalid ticket ID for payment insertion.');
        }

        $stmt = $conn->prepare("INSERT INTO tbl_ordenes_cerradas (id_orden_id, dt_horafecha_cierre_orden, fl_total, bool_factura, chr_referencia_notas, int_lvl_report, id_ticket_IDNr, id_control_fecha, int_forma_pago) VALUES (?, NOW(), ?, ?, ?, 1, ?, ?, ?)");
        $boolFactura = $chkFactura ? 1 : 0;
        $stmt->execute([$myOrder, $fToRegister, $boolFactura, $txtReferencia, $idTicket, $idControlFecha, $iFormaPago]);
        $conn->commit();
        $stmt->closeCursor();

        $btnOKEnabled = true;
        $btnAddPagoEnabled = $fCambio <= 0;
    }
}

// Fetch payment methods for radio buttons
$paymentMethods = [];
$result = $conn->query("SELECT id_forma_pago, chr_forma_pago FROM tbl_formas_pago WHERE int_activo = 1 ORDER BY id_forma_pago ASC");
if ($result) {
    $paymentMethods = $result->fetchAll(PDO::FETCH_ASSOC);
    $result->closeCursor();
}

// Calculate total cost for the order to display correctly
$flTemporal = sCalculaCosto($conn, $myOrder);
$fTotal = floatval($flTemporal[1]);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['finalizar_pago'])) {
    $iFormaPago = intval($_POST['forma_pago'] ?? 0);
    $txtReferencia = trim($_POST['txtReferencia'] ?? '');
    $txtDescuento = floatval($_POST['txtDescuento'] ?? 0);
    $chkFactura = isset($_POST['chkFactura']) ? true : false;

    if ($iFormaPago <= 0) {
        $errorMsg = "Por favor elija una forma de pago";
    } else {
        try {
            $conn->beginTransaction();

            // Handle special payment types
            if ($iFormaPago === 3) { // Courtesy
                $stmt = $conn->prepare("INSERT INTO tbl_ordenes_cerradas (id_orden_id, dt_horafecha_cierre_orden, fl_total, bool_factura, chr_referencia_notas, int_lvl_report, id_ticket_IDNr, id_control_fecha, int_forma_pago) VALUES (?, NOW(), ?, 0, 'Cortesía', 1, ?, ?, ?)");
                $stmt->execute([$myOrder, $fTotal, $idTicket, $idControlFecha, $iFormaPago]);
            } elseif ($iFormaPago === 4) { // Discount (assuming 4 is discount)
                // Insert into tbl_ordenes_cerradas with discount
                $stmt = $conn->prepare("INSERT INTO tbl_ordenes_cerradas (id_orden_id, dt_horafecha_cierre_orden, fl_total, bool_factura, chr_referencia_notas, int_lvl_report, id_ticket_IDNr, id_control_fecha, int_forma_pago) VALUES (?, NOW(), ?, 0, ?, 1, ?, ?, ?)");
                $stmt->execute([$myOrder, $fTotal - $txtDescuento, "Descuento aplicado", $idTicket, $idControlFecha, $iFormaPago]);

                // Insert discount record
                $stmtDisc = $conn->prepare("INSERT INTO tbl_ordenes_descuento (id_orden_cerrada_id, fl_descuento_aplicado) VALUES (LAST_INSERT_ID(), ?)");
                $stmtDisc->execute([$txtDescuento]);
            } else {
                // Normal payment
                $stmt = $conn->prepare("INSERT INTO tbl_ordenes_cerradas (id_orden_id, dt_horafecha_cierre_orden, fl_total, bool_factura, chr_referencia_notas, int_lvl_report, id_ticket_IDNr, id_control_fecha, int_forma_pago) VALUES (?, NOW(), ?, ?, ?, 1, ?, ?, ?)");
                $boolFactura = $chkFactura ? 1 : 0;
                $stmt->execute([$myOrder, $fTotal, $boolFactura, $txtReferencia, $idTicket, $idControlFecha, $iFormaPago]);
            }

            // Update order status
            $sQuery = "UPDATE tbl_ordenes SET chr_status_orden = ? WHERE id_orden_id = ?";
            $status = $txtReferencia === "" ? "Pagado" : $txtReferencia;
            $stmtUpdate = $conn->prepare($sQuery);
            $stmtUpdate->execute([$status, $myOrder]);

            // Insert invoice record if requested
            if ($chkFactura) {
                $stmtFact = $conn->prepare("INSERT INTO tbl_facturas (id_orden, bit_realizada, chr_nr_factura) VALUES (?, 0, 'SN')");
                $stmtFact->execute([$myOrder]);
            }

            $conn->commit();

            // Redirect to print_order.php to print the ticket
            header("Location: print_order.php?order_id=$myOrder&ticket_id=$idTicket");
            exit;
        } catch (Exception $e) {
            $conn->rollBack();
            $errorMsg = "Error al finalizar el pago: " . $e->getMessage();
        }
    }
}

?>


<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8" />
<title>Cobrar Orden</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<style>
/* Remove custom styles that conflict with Bootstrap */
body { font-family: Arial, sans-serif; }
.gridPagos { margin-top: 15px; }
</style>
</head>
<body>

<div class="container mt-4">
    <div class="row align-items-center mb-3">
        <div class="col-auto">
            <h1>Cobrar Orden #<?php echo htmlspecialchars($myOrder); ?></h1>
        </div>
        <div class="col-auto">
            <h4 class="mb-0">Total: $<?php echo number_format($fTotal, 2); ?></h4>
        </div>
    </div>

    <div class="row">
        <div class="col-md-6">
=======

    <form method="post" action="cobrar_orden.php?orden_id=<?php echo $myOrder; ?>">
        <fieldset class="mb-3">
            <legend>Forma de Pago</legend>
            <?php foreach ($paymentMethods as $method): ?>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="forma_pago" id="forma_pago_<?php echo $method['id_forma_pago']; ?>" value="<?php echo $method['id_forma_pago']; ?>" <?php if ($iFormaPago == $method['id_forma_pago']) echo 'checked'; ?>>
                    <label class="form-check-label" for="forma_pago_<?php echo $method['id_forma_pago']; ?>">
                        <?php echo htmlspecialchars($method['chr_forma_pago']); ?>
                    </label>
                </div>
            <?php endforeach; ?>
        </fieldset>

        <div class="mb-3">
            <label for="txtRecibido" class="form-label">Cantidad Recibida:</label>
            <input type="number" step="0.01" class="form-control" name="txtRecibido" id="txtRecibido" value="<?php echo htmlspecialchars($_POST['txtRecibido'] ?? ''); ?>" required>
        </div>

        <div class="mb-3">
            <label for="txtReferencia" class="form-label">Referencia:</label>
            <input type="text" class="form-control" name="txtReferencia" id="txtReferencia" value="<?php echo htmlspecialchars($_POST['txtReferencia'] ?? ''); ?>">
        </div>

        <div class="mb-3">
            <label for="txtDescuento" class="form-label">Descuento:</label>
            <input type="number" step="0.01" class="form-control" name="txtDescuento" id="txtDescuento" value="<?php echo htmlspecialchars($_POST['txtDescuento'] ?? ''); ?>">
        </div>

        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="chkFactura" id="chkFactura" <?php if (isset($_POST['chkFactura'])) echo 'checked'; ?>>
            <label class="form-check-label" for="chkFactura">
                ¿El cliente desea factura?
            </label>
        </div>

        <button type="submit" name="add_payment" class="btn btn-primary" <?php echo isset($btnAddPagoEnabled) && !$btnAddPagoEnabled ? 'disabled' : ''; ?>>Agregar Pago</button>
        <button type="submit" name="finalizar_pago" class="btn btn-success" <?php echo isset($btnOKEnabled) && $btnOKEnabled ? '' : 'disabled'; ?>>Finalizar Pago</button>
    </form>

<?php if (!empty($errorMsg)): ?>
    <div class="alert alert-danger mt-3"><?php echo htmlspecialchars($errorMsg); ?></div>
<?php endif; ?>

        </div>
        <div class="col-md-6">
            <table class="table table-striped table-bordered gridPagos">
                <thead class="table-dark">
                    <tr>
                        <th>ID Orden</th>
                        <th>Mesa</th>
                        <th>Hora y Fecha</th>
                        <th>Pago</th>
                        <th>Tipo</th>
                        <th>Ticket</th>
                    </tr>
                </thead>
                <tbody>
    <?php
    $queryPagos = "SELECT oc.id_orden_cerrada, o.int_mesa, oc.dt_horafecha_cierre_orden, oc.fl_total, fp.chr_forma_pago, oc.id_ticket_IDNr
                   FROM tbl_ordenes_cerradas oc
                   LEFT JOIN tbl_ordenes o ON oc.id_orden_id = o.id_orden_id
                   LEFT JOIN tbl_formas_pago fp ON oc.int_forma_pago = fp.id_forma_pago
                   WHERE oc.id_orden_id = ?";
    $stmt = $conn->prepare($queryPagos);
    $stmt->execute([$myOrder]);
    $resultPagos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($resultPagos as $row) {
        echo "<tr>";
        echo "<td>" . htmlspecialchars($row['id_orden_cerrada']) . "</td>";
        echo "<td>" . htmlspecialchars($row['int_mesa']) . "</td>";
        echo "<td>" . htmlspecialchars($row['dt_horafecha_cierre_orden']) . "</td>";
        echo "<td>$" . number_format($row['fl_total'], 2) . "</td>";
        echo "<td>" . htmlspecialchars($row['chr_forma_pago']) . "</td>";
        echo "<td>" . htmlspecialchars($row['id_ticket_IDNr']) . "</td>";
        echo "</tr>";
    }
    $stmt->closeCursor();
    ?>
    </tbody>
</table>
<h2 class="mt-4">Pagos Recibidos: $<?php echo number_format(fChecaPagos($conn, $myOrder), 2); ?></h2>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnFinalizarPago = document.querySelector('button[name="finalizar_pago"]');
    const inputRecibido = document.getElementById('txtRecibido');

    // Get pagos recibidos and total from data attributes
    const pagosRecibidos = parseFloat('<?php echo number_format(fChecaPagos($conn, $myOrder), 2, ".", ""); ?>');
    const totalOrden = parseFloat('<?php echo number_format($fTotal, 2, ".", ""); ?>');

    // Function to update button state
    function updateButtonState() {
        // Validate inputRecibido value
        let recibidoValue = parseFloat(inputRecibido.value);
        if (isNaN(recibidoValue) || recibidoValue < 0) {
            recibidoValue = 0;
            inputRecibido.value = '';
        }

        // Enable button if pagos recibidos + recibidoValue >= totalOrden
        if ((pagosRecibidos + recibidoValue) >= totalOrden) {
            btnFinalizarPago.disabled = false;
        } else {
            btnFinalizarPago.disabled = true;
        }
    }

    // Initial button state update on page load
    updateButtonState();

    // Add event listener to inputRecibido for validation and button update
    inputRecibido.addEventListener('input', function() {
        // Allow only numeric input >= 0
        if (this.value === '') {
            btnFinalizarPago.disabled = pagosRecibidos < totalOrden;
            return;
        }
        if (!/^\d*\.?\d*$/.test(this.value)) {
            this.value = this.value.slice(0, -1);
            return;
        }
        updateButtonState();
    });
});
</script>
</body>
</html>
