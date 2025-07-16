<?php
require_once 'db.php';

try {
    $productId = 6;
    $tipoPrecio = 1;

    // Set collation explicitly in query to avoid collation conflict
    $stmt = $pdo->prepare("SELECT * FROM vw_variantes_x_platillo WHERE `ID Producto` = ? COLLATE utf8mb4_general_ci AND `Tipo Precio` = ? COLLATE utf8mb4_general_ci");
    $stmt->execute([$productId, $tipoPrecio]);
    $variants = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($variants) {
        echo "Variants found:\n";
        print_r($variants);
    } else {
        echo "No variants found for product ID $productId with Tipo Precio $tipoPrecio.\n";
    }
} catch (PDOException $e) {
    echo "PDOException: " . $e->getMessage() . "\n";
}
?>
