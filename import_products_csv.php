<?php
// import_products_csv_fixed.php - Import products from CSV to update database
// This version handles the actual export format from export_products_csv.php
require_once 'db.php';

// Set maximum execution time for large files
set_time_limit(300);

// Initialize variables
$message = '';
$errors = [];
$success_count = 0;
$update_count = 0;
$skip_count = 0;

// Check if form was submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['csv_file']['tmp_name'];
        
        // Validate file type
        $file_info = pathinfo($_FILES['csv_file']['name']);
        $extension = strtolower($file_info['extension']);
        
        if (!in_array($extension, ['csv', 'txt'])) {
            $errors[] = "Por favor, suba un archivo CSV válido.";
        } else {
            // Open the CSV file
            if (($handle = fopen($file, "r")) !== FALSE) {
                // Read and validate header - using TAB delimiter
                $header = fgetcsv($handle, 0, "\t");
                
                if ($header === FALSE) {
                    $errors[] = "No se pudo leer el archivo CSV.";
                } else {
                    // Expected headers for the actual export format
                    $expected_headers = [
                        'ID_Producto',
                        'Nombre_Producto',
                        'Descripcion',
                        'ID_Categoria',
                        'Categoria',
                        'Precio',
                        'Estado_Activo',
                        'Orden_Visual'
                    ];
                    
                    // Clean headers - remove BOM, quotes, and whitespace
                    $cleaned_headers = [];
                    foreach ($header as $h) {
                        // Remove BOM, quotes, and extra whitespace
                        $cleaned = trim($h, "\"\xEF\xBB\xBF\xEF\xBB\xBF\t\n\r\0\x0B");
                        $cleaned = str_replace('"', '', $cleaned);
                        $cleaned_headers[] = $cleaned;
                    }
                    
                    // Debug: Log the actual headers found
                    $errors[] = "DEBUG - Headers found: " . implode(', ', $cleaned_headers);
                    
                    // Check if headers match expected format
                    $header_matched = true;
                    foreach ($expected_headers as $index => $expected) {
                        if (!isset($cleaned_headers[$index]) || strcasecmp($cleaned_headers[$index], $expected) !== 0) {
                            $header_matched = false;
                            $errors[] = "Header mismatch at index $index: expected '$expected', got '" . ($cleaned_headers[$index] ?? 'undefined') . "'";
                            break;
                        }
                    }
                    
                    if (!$header_matched) {
                        $errors[] = "El formato del archivo CSV no coincide. Asegúrese de usar el formato de exportación actual.";
                    } else {
                        // Process each row
                        $pdo->beginTransaction();
                        
                        try {
                            while (($data = fgetcsv($handle, 0, "\t")) !== FALSE) {
                                // Skip empty rows
                                if (empty($data[0])) continue;
                                
                                // Validate required fields
                                if (empty($data[1])) {
                                    $errors[] = "Fila " . ($success_count + $skip_count + 2) . ": Nombre del producto es requerido.";
                                    $skip_count++;
                                    continue;
                                }
                                
                                // Validate price is a valid number
                                $price_raw = trim($data[5], '"');
                                $price_clean = str_replace(['$', ','], ['', '.'], $price_raw);
                                if (!is_numeric($price_clean) || floatval($price_clean) < 0) {
                                    $errors[] = "Fila " . ($success_count + $skip_count + 2) . ": Precio inválido '$price_raw'. Debe ser un número positivo.";
                                    $skip_count++;
                                    continue;
                                }
                                
                                // Extract data with defaults - remove quotes and handle comma decimal
                                $id_producto = intval(trim($data[0], '"'));
                                $nombre = trim($data[1], '"');
                                $descripcion = trim($data[2], '"');
                                $category_id = intval(trim($data[3], '"'));
                                
                                // Fix price parsing - ensure proper decimal format
                                $price_raw = trim($data[5], '"');
                                $price_clean = str_replace(['$', ','], ['', '.'], $price_raw);
                                $precio = number_format((float)$price_clean, 2, '.', '');
                                
                                $activo = (strtolower(trim($data[6], '"')) === 'activo') ? 1 : 0;
                                $orden = floatval(str_replace(',', '.', str_replace('"', '', $data[7])));
                                
                                // Default values for optional fields
                                // Note: dbl_costo column doesn't exist in tbl_precios_productos
                                // $costo = 0.00; // This field is not used
                                
                                // Check if product exists
                                $stmt = $pdo->prepare("SELECT id_producto FROM tbl_productos WHERE id_producto = ?");
                                $stmt->execute([$id_producto]);
                                $existing = $stmt->fetch(PDO::FETCH_ASSOC);
                                
                                if ($existing) {
                                    // Update existing product
                                    $stmt = $pdo->prepare("
                                        UPDATE tbl_productos 
                                        SET chr_nombre_prod = ?, chr_desc_prod = ?, id_categoria = ?, 
                                            int_activo = ?, fl_ordenar = ?
                                        WHERE id_producto = ?
                                    ");
                                    $stmt->execute([
                                        $nombre,
                                        $descripcion,
                                        $category_id,
                                        $activo,
                                        $orden,
                                        $id_producto
                                    ]);
                                    
                                    // Deactivate previous active prices for this product and price type
                                    $stmt = $pdo->prepare("
                                        UPDATE tbl_precios_productos 
                                        SET bit_activo = 0 
                                        WHERE id_producto = ? AND int_tipo_precio = 1 and bit_activo = 1
                                    ");
                                    $stmt->execute([$id_producto]);
                                    
                                    // Insert new price record
                                    $stmt = $pdo->prepare("
                                        INSERT INTO tbl_precios_productos 
                                        (id_producto, dbl_precio, int_tipo_precio, bit_activo, dat_fecha_precio_activo)
                                        VALUES (?, ?, 1, 1, NOW())
                                    ");
                                    $stmt->execute([
                                        $id_producto,
                                        $precio
                                    ]);
                                    
                                    // Debug: Verify price was inserted correctly
                                    $check_stmt = $pdo->prepare("
                                        SELECT dbl_precio FROM tbl_precios_productos 
                                        WHERE id_producto = ? AND bit_activo = 1 AND int_tipo_precio = 1
                                        ORDER BY id_precio DESC LIMIT 1
                                    ");
                                    $check_stmt->execute([$id_producto]);
                                    $inserted_price = $check_stmt->fetchColumn();
                                    
                                    if ($inserted_price != $precio) {
                                        $errors[] = "DEBUG: Price mismatch for product $id_producto - Expected: $precio, Inserted: $inserted_price";
                                    }
                                    
                                    $update_count++;
                                    
                                } else {
                                    // Insert new product
                                    $stmt = $pdo->prepare("
                                        INSERT INTO tbl_productos 
                                        (id_producto, chr_nombre_prod, chr_desc_prod, id_categoria, int_activo, fl_ordenar, chr_pic_prod_path)
                                        VALUES (?, ?, ?, ?, ?, ?, '')
                                    ");
                                    $stmt->execute([
                                        $id_producto,
                                        $nombre,
                                        $descripcion,
                                        $category_id,
                                        $activo,
                                        $orden
                                    ]);
                                    
                                // Insert price
                                    $stmt = $pdo->prepare("
                                        INSERT INTO tbl_precios_productos 
                                        (id_producto, dbl_precio, int_tipo_precio, bit_activo, dat_fecha_precio_activo)
                                        VALUES (?, ?, 1, 1, NOW())
                                    ");
                                    $stmt->execute([
                                        $id_producto,
                                        $precio
                                    ]);
                                    
                                    // Debug: Verify price was inserted correctly for new products
                                    $check_stmt = $pdo->prepare("
                                        SELECT dbl_precio FROM tbl_precios_productos 
                                        WHERE id_producto = ? AND bit_activo = 1 AND int_tipo_precio = 1
                                        ORDER BY id_precio DESC LIMIT 1
                                    ");
                                    $check_stmt->execute([$id_producto]);
                                    $inserted_price = $check_stmt->fetchColumn();
                                    
                                    if ($inserted_price != $precio) {
                                        $errors[] = "DEBUG: Price mismatch for new product $id_producto - Expected: $precio, Inserted: $inserted_price";
                                    }
                                    
                                    $success_count++;
                                }
                            }
                            
                            $pdo->commit();
                            $message = "Importación completada. Productos nuevos: $success_count, Actualizados: $update_count, Omitidos: $skip_count";
                            
                        } catch (PDOException $e) {
                            $pdo->rollBack();
                            $errors[] = "Error durante la importación: " . $e->getMessage();
                        }
                    }
                }
                
                fclose($handle);
            } else {
                $errors[] = "No se pudo abrir el archivo CSV.";
            }
        }
    } else {
        $errors[] = "Error al subir el archivo: " . $_FILES['csv_file']['error'];
    }
}

// Display form for file upload
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Importar Productos desde CSV - Tacos Roy</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .container-fluid {
            padding: 0;
        }
        .sidebar {
            min-height: 100vh;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        .main-content {
            padding: 20px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar Navigation Menu -->
            <?php include 'menu_prods.php'; ?>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Importar Productos desde CSV</h1>
                </div>

                <div class="row justify-content-center">
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header bg-primary text-white">
                                <h4 class="mb-0">
                                    <i class="fas fa-file-import"></i> Importar Productos desde CSV
                                </h4>
                            </div>
                    
                    <div class="card-body">
                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger">
                                <ul>
                                    <?php foreach ($errors as $error): ?>
                                        <li><?php echo htmlspecialchars($error); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($message)): ?>
                            <div class="alert alert-info">
                                <?php echo htmlspecialchars($message); ?>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="import_products_csv.php" enctype="multipart/form-data">
                            <div class="mb-3">
                                <label for="csv_file" class="form-label">
                                    <i class="fas fa-file-csv"></i> Seleccionar archivo CSV
                                </label>
                                <input type="file" class="form-control" id="csv_file" name="csv_file" 
                                       accept=".csv,.txt" required>
                                <div class="form-text">
                                    Use el formato de exportación generado por el sistema. El archivo debe tener el formato UTF-8.
                                </div>
                            </div>
                            
                            <div class="alert alert-warning">
                                <h6><i class="fas fa-info-circle"></i> Formato esperado:</h6>
                                <small>
                                    <strong>Columnas:</strong> ID_Producto, Nombre_Producto, Descripcion, ID_Categoria, Categoria, Precio, Estado_Activo, Orden_Visual
                                </small>
                            </div>
                            
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-upload"></i> Importar CSV
                                </button>
                                <a href="export_products_csv.php" class="btn btn-secondary">
                                    <i class="fas fa-download"></i> Descargar Plantilla
                                </a>
                            </div>
                        </form>
                        
                        <hr>
                        
                        <div class="mt-4">
                            <h5><i class="fas fa-question-circle"></i> Instrucciones:</h5>
                            <ol>
                                <li>Descargue la plantilla CSV usando el botón "Descargar Plantilla"</li>
                                <li>Llene los datos en el archivo CSV manteniendo el formato</li>
                                <li>Para actualizar productos existentes, use el mismo ID_Producto</li>
                                <li>Para agregar nuevos productos, use un ID_Producto que no exista</li>
                                <li>Suba el archivo CSV completado usando el botón "Importar CSV"</li>
                            </ol>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
exit;
?>
