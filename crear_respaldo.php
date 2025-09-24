<?php
session_start();
require_once 'db.php';

// Check if 'sucursal' is set in session
if (!isset($_SESSION['sucursal'])) {
    die('La variable de sesión "sucursal" no está definida.');
}

$sucursal = preg_replace('/[^a-zA-Z0-9_-]/', '', $_SESSION['sucursal']); // sanitize

// Database connection parameters from db.php (variables defined in db.php)
global $host, $dbname, $user, $pass;

// List of tables to backup - adjust as needed
$tablesToBackup = [
    'tbl_consecutivo',
    'tbl_control_fechas',
    'tbl_gastos',
    'tbl_inventario',
    'tbl_facturas',
    'tbl_ordenes',
    'tbl_ordenes_cerradas',
    'tbl_ordenes_descuento',
    'tbl_ordenes_personal',
    'tbl_precio_tipo_ordenes',
    'tbl_prods_orden_opciones',
    'tbl_prods_x_orden',
    'tbl_ticket_cons'
];

// Date for filename
$date = date('Y_m_d');
$sqlFileName = "{$date}_db-{$sucursal}.sql";
$sqlFilePath = __DIR__ . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . $sqlFileName;
$zipFileName = "{$date}_db-{$sucursal}.zip";
$zipFilePath = __DIR__ . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . $zipFileName;

// Ensure backups directory exists
if (!is_dir(__DIR__ . DIRECTORY_SEPARATOR . 'backups')) {
    mkdir(__DIR__ . DIRECTORY_SEPARATOR . 'backups', 0755, true);
}

// Build mysqldump command
$tablesString = implode(' ', array_map('escapeshellarg', $tablesToBackup));
$command = "mysqldump -h " . escapeshellarg($host) . " -u " . escapeshellarg($user) . " --password=" . escapeshellarg($pass) . " " . escapeshellarg($dbname) . " $tablesString > " . escapeshellarg($sqlFilePath) . " 2>&1";

// Execute the command
exec($command, $output, $returnVar);

if ($returnVar !== 0) {
    $errorMessage = implode("\n", $output);
    echo "<script>alert('Error al crear el respaldo: " . addslashes($errorMessage) . "');</script>";
    exit;
}

$zipFileName = "{$date}_db-{$sucursal}.zip";
$zipFilePath = __DIR__ . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . $zipFileName;

// Create a new ZipArchive instance
$zip = new ZipArchive();
if ($zip->open($zipFilePath, ZipArchive::CREATE) === TRUE) {
    // Set password for the zip archive using the database password
    $zip->setPassword($pass);
    // Add the .sql file to the archive
    $zip->addFile($sqlFilePath, basename($sqlFilePath));
    // Encrypt the added file with password
    $zip->setEncryptionName(basename($sqlFilePath), ZipArchive::EM_AES_256);
    $zip->close();
    // Delete the original .sql file after compression
    unlink($sqlFilePath);
} else {
    echo "<script>alert('Error al crear el archivo zip del respaldo.');</script>";
    exit;
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Crear Respaldo</title>
    <link rel="stylesheet" href="assets/css/custom.css" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
</head>
<body>
    <div class="container mt-5">
        <div class="alert alert-success" role="alert">
            Respaldo comprimido y protegido con contraseña creado correctamente.
        </div>
        <p>El respaldo comprimido y protegido se ha creado correctamente: <a href="backups/<?= htmlspecialchars($zipFileName) ?>" target="_blank"><?= htmlspecialchars($zipFileName) ?></a></p>
        <a href="main.php" class="btn btn-primary">Volver a la página principal</a>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
?>
