<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../db.php';

function generaHTMLVentas($rsRecords, $colsToShow, $prefijoDB, $pdo, $chkDetallado) {
    $tempHTML = "<body><table class='table table-bordered'>";
    $tempHTML .= "<tr><td colspan='4'>Reporte de ventas</td><td colspan='2'>" . htmlspecialchars($prefijoDB) . "</td></tr><tr>";

    // Get headers
    $iIndexTotal = -1;
    foreach ($colsToShow as $i => $show) {
        if ($show) {
            $colName = $rsRecords->getColumnMeta($i)['name'];
            $tempHTML .= "<td>" . htmlspecialchars($colName) . "</td>";
            if ($colName === "Total") {
                $iIndexTotal = $i;
            }
            if ($colName === "Fecha Hora") {
                $tempHTML .= "<td>Hora</td>";
            }
        }
    }
    $tempHTML .= "</tr>";

    $fTotal = 0;
    foreach ($rsRecords as $row) {
        $tempHTML .= "<tr>";
        foreach ($colsToShow as $i => $show) {
            if ($show) {
                $val = $row[$i];
                if ($val instanceof DateTime) {
                    $val = $val->format('Y-m-d');
                    $tempHTML .= "<td>" . htmlspecialchars($val) . "</td><td>" . $row[$i]->format('H:i:s') . "</td>";
                } else {
                    $tempHTML .= "<td>" . htmlspecialchars($val) . "</td>";
                }
                if ($i === $iIndexTotal) {
                    $fTotal += floatval($val);
                }
            }
        }
        $tempHTML .= "</tr>";

        if ($chkDetallado) {
            // Detailed order query and display can be implemented here
        }
    }

    $tempHTML .= "<tr><td>Registros:</td><td>" . count($rsRecords) . "</td><td>&nbsp;</td></tr>";
    $tempHTML .= "<tr><td>&nbsp;</td><td>Total:</td><td>" . $fTotal . "</td><td>&nbsp;</td></tr>";
    $tempHTML .= "</table></body>";

    return $tempHTML;
}

$ctrlPressed = false;
$fechaUnica = true;
$fechaInicio = null;
$fechaFin = null;
$results = [];
$message = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ctrlPressed = isset($_POST['ctrlPressed']) && $_POST['ctrlPressed'] === '1';
    $fechaUnica = isset($_POST['fechaUnica']) && $_POST['fechaUnica'] === '1';
    if ($fechaUnica) {
        $fechaInicio = $_POST['fechaUnicaValue'] ?? null;
        $fechaFin = $fechaInicio;
    } else {
        $fechaInicio = $_POST['fechaInicio'] ?? null;
        $fechaFin = $_POST['fechaFin'] ?? null;
    }

    if ($fechaInicio && $fechaFin) {
        try {
            if ($ctrlPressed) {
                // msControl = 1 query
                $sql = "SELECT 
                    tbl_ordenes_cerradas.id_orden_id AS 'ID Orden',
                    tbl_ordenes_cerradas.id_orden_cerrada AS 'ID ORC',
                    tbl_ticket_cons.chr_ticketConsecutivo AS 'Ticket',
                    tbl_ordenes.int_nr_comanda AS 'Comanda',
                    tbl_ordenes_cerradas.dt_horafecha_cierre_orden AS 'Fecha Hora',
                    tbl_ordenes_cerradas.fl_total AS 'Total',
                    tbl_mesas.chr_mesa AS 'Mesa',
                    tbl_ordenes_cerradas.bool_factura AS 'Factura',
                    tbl_ordenes_cerradas.chr_referencia_notas AS 'Referencia',
                    tbl_ordenes.chr_status_orden AS 'Status',
                    tbl_ordenes_cerradas.id_control_fecha AS 'Control Fecha',
                    tbl_formas_pago.chr_forma_pago AS 'Forma Pago',
                    tbl_formas_pago.id_forma_pago AS 'ID Pago'
                    FROM tbl_ordenes_cerradas
                    LEFT JOIN tbl_ordenes ON tbl_ordenes.id_orden_id = tbl_ordenes_cerradas.id_orden_id
                    LEFT JOIN tbl_ticket_cons ON tbl_ticket_cons.id_ticketNrConsecutivo = tbl_ordenes.int_consecutivo
                    LEFT JOIN tbl_mesas ON tbl_mesas.id_mesa_id = tbl_ordenes.int_mesa
                    LEFT JOIN tbl_formas_pago ON tbl_formas_pago.id_forma_pago = tbl_ordenes_cerradas.int_forma_pago
                    WHERE tbl_ordenes_cerradas.id_control_fecha >= :fechaInicio AND tbl_ordenes_cerradas.id_control_fecha <= :fechaFin
                    ORDER BY tbl_ordenes.int_nr_comanda ASC";
            } else {
                // msControl = 0 query
                $sql = "SELECT 
                    tbl_orcon.id_orcon AS 'Orcon',
                    tbl_ordenes_cerradas.id_orden_id AS 'ID Orden',
                    tbl_ordenes_cerradas.id_orden_cerrada AS 'ID ORC',
                    tbl_orcon.id_cons AS 'ID Cons',
                    tbl_consecutivo.chr_consecutivo AS 'Ticket',
                    tbl_ordenes.int_nr_comanda AS 'Comanda',
                    tbl_ordenes_cerradas.dt_horafecha_cierre_orden AS 'Fecha Hora',
                    tbl_ordenes_cerradas.fl_total AS 'Total',
                    tbl_mesas.chr_mesa AS 'Mesa',
                    tbl_ordenes_cerradas.bool_factura AS 'Factura',
                    tbl_ordenes_cerradas.chr_referencia_notas AS 'Referencia',
                    tbl_ordenes.chr_status_orden AS 'Status',
                    tbl_ordenes_cerradas.id_control_fecha AS 'Control Fecha',
                    tbl_formas_pago.chr_forma_pago AS 'Forma Pago',
                    tbl_formas_pago.id_forma_pago AS 'ID Pago'
                    FROM tbl_orcon
                    LEFT JOIN tbl_ordenes_cerradas ON tbl_orcon.id_orden = tbl_ordenes_cerradas.id_orden_cerrada
                    LEFT JOIN tbl_ordenes ON tbl_ordenes.id_orden_id = tbl_ordenes_cerradas.id_orden_id
                    LEFT JOIN tbl_consecutivo ON tbl_consecutivo.id_consecutivo = tbl_orcon.id_cons
                    LEFT JOIN tbl_mesas ON tbl_mesas.id_mesa_id = tbl_ordenes.int_mesa
                    LEFT JOIN tbl_formas_pago ON tbl_formas_pago.id_forma_pago = tbl_ordenes_cerradas.int_forma_pago
                    WHERE tbl_ordenes_cerradas.id_control_fecha >= :fechaInicio AND tbl_ordenes_cerradas.id_control_fecha <= :fechaFin
                    ORDER BY tbl_ordenes_cerradas.dt_horafecha_cierre_orden ASC";
            }

            $stmt = $pdo->prepare($sql);
            $stmt->execute(['fechaInicio' => $fechaInicio, 'fechaFin' => $fechaFin]);
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $message = "Error in query: " . $e->getMessage();
        }
    } else {
        $message = "Please provide valid dates.";
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>FCargador Reportes</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script>
        function toggleDateInputs() {
            const fechaUnica = document.getElementById('fechaUnica').checked;
            document.getElementById('singleDateGroup').style.display = fechaUnica ? 'block' : 'none';
            document.getElementById('rangeDateGroup').style.display = fechaUnica ? 'none' : 'block';
        }

        window.onload = function() {
            toggleDateInputs();

            const buscarBtn = document.querySelector('button[type="submit"]');
            buscarBtn.addEventListener('click', function(event) {
                const ctrlPressed = event.ctrlKey ? '1' : '0';
                document.getElementById('ctrlPressed').value = ctrlPressed;
                // Submit the form normally
                document.getElementById('reportForm').submit();
            });
        };
    </script>
</head>
<body class="container mt-4">
    <h1>Reportes</h1>
    <?php if ($message): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <form id="reportForm" method="post">
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="fechaUnica" id="fechaUnica" value="1" <?= $fechaUnica ? 'checked' : '' ?> onclick="toggleDateInputs()">
            <label class="form-check-label" for="fechaUnica">Unica fecha</label>
        </div>
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="fechaUnica" id="fechaRango" value="0" <?= !$fechaUnica ? 'checked' : '' ?> onclick="toggleDateInputs()">
            <label class="form-check-label" for="fechaRango">Rango de Fechas</label>
        </div>

        <div id="singleDateGroup" class="mb-3 mt-3">
            <label for="fechaUnicaValue" class="form-label">Fecha:</label>
            <input type="date" class="form-control" id="fechaUnicaValue" name="fechaUnicaValue" value="<?= htmlspecialchars($fechaInicio ?? '') ?>">
        </div>

        <div id="rangeDateGroup" class="mb-3 mt-3">
            <label for="fechaInicio" class="form-label">Desde:</label>
            <input type="date" class="form-control" id="fechaInicio" name="fechaInicio" value="<?= htmlspecialchars($fechaInicio ?? '') ?>">
            <label for="fechaFin" class="form-label mt-2">Hasta:</label>
            <input type="date" class="form-control" id="fechaFin" name="fechaFin" value="<?= htmlspecialchars($fechaFin ?? '') ?>">
        </div>

        <input type="hidden" id="ctrlPressed" name="ctrlPressed" value="0">

        <button type="submit" class="btn btn-primary" id="btnBuscar">Buscar</button>
    </form>

    <script>
        let ctrlPressed = false;

        window.addEventListener('keydown', function(event) {
            if (event.key === "Control") {
                ctrlPressed = true;
            }
        });

        window.addEventListener('keyup', function(event) {
            if (event.key === "Control") {
                ctrlPressed = false;
            }
        });

        document.getElementById('reportForm').addEventListener('submit', function(event) {
            document.getElementById('ctrlPressed').value = ctrlPressed ? '1' : '0';
        });
    </script>

    <?php if (!empty($results)): ?>
        <h2 class="mt-4">Resultados</h2>
        <table class="table table-striped table-bordered">
            <thead>
                <tr>
                    <?php foreach (array_keys($results[0]) as $colName): ?>
                        <th><?= htmlspecialchars($colName) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($results as $row): ?>
                    <tr>
                        <?php foreach ($row as $val): ?>
                            <td><?= htmlspecialchars($val) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php elseif ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
        <p>No se encontraron resultados para los criterios seleccionados.</p>
    <?php endif; ?>
</body>
</html>
