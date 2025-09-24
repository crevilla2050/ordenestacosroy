<?php
// export_products_csv_corrected.php - Export products to CSV format with proper handling of special characters
require_once 'db.php';

// Set headers for CSV download with Excel compatibility
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="productos_tacosroy_' . date('Y-m-d_H-i-s') . '.csv"');
header('Pragma: no-cache');
header('Expires: 0');

// Create output file pointer
$output = fopen('php://output', 'w');

// Write UTF-8 BOM for Excel compatibility
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// Define CSV headers
$headers = [
    'ID_Producto',
    'Nombre_Producto',
    'Descripcion',
    'ID_Categoria',
    'Categoria',
    'Precio',
    'Estado_Activo',
    'Orden_Visual'
];

// Write headers to CSV with manual formatting
$header_line = implode(';', array_map(function($field) {
    return '"' . $field . '"';
}, $headers));
fwrite($output, $header_line . "\r\n");

// Query to get products with category names
try {
    $stmt = $pdo->prepare("
        SELECT 
            p.id_producto,
            p.chr_nombre_prod,
            p.chr_desc_prod,
            c.id_categoria as id_categoria,
            c.chr_nombre_cat as categoria,
            COALESCE(pp.dbl_precio, 0) as precio,
            CASE WHEN p.int_activo = 1 THEN 'Activo' ELSE 'Inactivo' END as estado_activo,
            COALESCE(p.fl_ordenar, 0) as orden_listado_desplegable
        FROM tbl_productos p
        LEFT JOIN tbl_categorias c ON p.id_categoria = c.id_categoria
        LEFT JOIN (
            SELECT id_producto, dbl_precio
            FROM tbl_precios_productos 
            WHERE int_tipo_precio = 1 AND bit_activo = 1
        ) pp ON p.id_producto = pp.id_producto
        WHERE p.int_activo = 1
        ORDER BY c.id_categoria ASC
    ");
    
    $stmt->execute();
    
    // Write each product as CSV row
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        // Prepare each field with proper escaping
        $id_producto = $row['id_producto'];
        $nombre = str_replace('"', '""', trim(str_replace(["\r", "\n", "\t"], ' ', $row['chr_nombre_prod'])));
        $descripcion = str_replace('"', '""', trim(str_replace(["\r", "\n", "\t"], ' ', $row['chr_desc_prod'])));
        $id_categoria = $row['id_categoria'];
        $categoria = str_replace('"', '""', trim(str_replace(["\r", "\n", "\t"], ' ', $row['categoria'])));
        $precio = number_format((float)$row['precio'], 2, ',', '');
        $estado = $row['estado_activo'];
        $orden = number_format((float)$row['orden_visual'], 2, ',', '');
        
        // Build the CSV line with proper formatting - only strings get quotes
        $csv_line = sprintf('%s;"%s";"%s";%s;"%s";%s;"%s";%s',
            $id_producto,
            $nombre,
            $descripcion,
            $id_categoria,
            $categoria,
            $precio,
            $estado,
            $orden
        );
        
        fwrite($output, $csv_line . "\r\n");
    }
    
} catch (PDOException $e) {
    // Write error message to CSV if query fails
    fputcsv($output, ['ERROR: ' . $e->getMessage()], ';');
}

// Close output file pointer
fclose($output);
exit;
?>
