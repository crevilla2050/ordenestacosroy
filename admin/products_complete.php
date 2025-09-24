<?php
// products_complete.php - CRUD interface for products management
// Based on Gambas3 FProductos.class and FProductos.form structure
// Start session
session_start();

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);


// Include database connection from db.php
require_once __DIR__ . '/../db.php';

// Initialize variables
$action = $_GET['action'] ?? 'list';
$message = '';
$error = '';

// Handle different actions
switch ($action) {
    case 'list':
        handleList($pdo);
        break;
    case 'add':
        handleAdd($pdo);
        break;
    case 'edit':
        handleEdit($pdo);
        break;
    case 'delete':
        handleDelete($pdo);
        break;
    case 'save':
        handleSave($pdo);
        break;
    default:
        handleList($pdo);
}

// Function to handle listing products
function handleList($pdo) {
    $category = $_GET['category'] ?? '';
    $price_type = $_GET['price_type'] ?? '';
    $search = $_GET['search'] ?? '';
    
    $query = "SELECT p.*, c.chr_nombre_cat as category_name, pp.dbl_precio as price, tp.chr_nombre_precio as price_type_name
              FROM tbl_productos p
              LEFT JOIN tbl_categorias c ON p.id_categoria = c.id_categoria
              LEFT JOIN tbl_precios_productos pp ON p.id_producto = pp.id_producto AND pp.bit_activo = 1
              LEFT JOIN tbl_tipos_precios tp ON pp.int_tipo_precio = tp.id_tipo_precio
              WHERE p.int_activo = 1";
    
    $params = [];
    
    if ($category) {
        $query .= " AND p.id_categoria = ?";
        $params[] = $category;
    }
    
    if ($price_type) {
        $query .= " AND pp.int_tipo_precio = ?";
        $params[] = $price_type;
    }
    
    if ($search) {
        $query .= " AND (p.chr_nombre_prod LIKE ? OR p.chr_desc_prod LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    
    $query .= " ORDER BY p.fl_ordenar ASC, p.chr_nombre_prod ASC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
}    
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Gestión de Productos - Tacos Roy</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    </head>
    <body>
        <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
            <div class="container-fluid">
                <a class="navbar-brand" href="#">Tacos Roy Admin</a>
                <div class="navbar-nav">
                    <a class="nav-link active" href="products_complete.php">Productos</a>
                    <a class="nav-link" href="categories.php">Categorías</a>
                    <a class="nav-link" href="logout.php">Salir</a>
                </div>
            </div>
        </nav>

        <div class="container-fluid mt-3">
            <div class="row">
                <div class="col-12">
                    <h1>Gestión de Productos</h1>
                    
                    <!-- Filter Section -->
                    <div class="card mb-3">
                        <div class="card-header">
                            <h5><i class="fas fa-filter"></i> Filtros</h5>
                        </div>
                        <div class="card-body">
                            <form method="get" action="products_complete.php">
                                <div class="row">
                                    <div class="col-md-3">
                                        <label>Categoría:</label>
                                        <select name="category" class="form-control">
                                            <option value="">Todas</option>
                                            <?php
                                            $stmt = $pdo->query("SELECT * FROM tbl_categorias WHERE bit_activo = 1 ORDER BY fl_orden ASC");
                                            $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                            foreach ($categories as $category) {
                                                $selected = ($category['id_categoria'] == $_GET['category']) ? 'selected' : '';
                                                echo "<option value='{$category['id_categoria']}' $selected>{$category['chr_nombre_cat']}</option>";
                                            }
                                            ?>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label>Tipo de Precio:</label>
                                        <select name="price_type" class="form-control">
                                            <option value="">Todos</option>
                                            <?php
                                            $stmt = $pdo->query("SELECT * FROM tbl_tipos_precios WHERE bit_activo = 1");
                                            $price_types = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                            foreach ($price_types as $type) {
                                                $selected = ($type['id_tipo_precio'] == $_GET['price_type']) ? 'selected' : '';
                                                echo "<option value='{$type['id_tipo_precio']}' $selected>{$type['chr_nombre_precio']}</option>";
                                            }
                                            ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label>Búsqueda:</label>
                                        <input type="text" name="search" class="form-control" 
                                               value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>" 
                                               placeholder="Buscar productos...">
                                    </div>
                                    <div class="col-md-2">
                                        <label>&nbsp;</label>
                                        <button type="submit" class="btn btn-primary form-control">
                                            <i class="fas fa-search"></i> Filtrar
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="mb-3">
                        <a href="products_complete.php?action=add" class="btn btn-success">
                            <i class="fas fa-plus"></i> Nuevo Producto
                        </a>
                        <a href="products_complete.php?action=export" class="btn btn-info">
                            <i class="fas fa-download"></i> Exportar
                        </a>
                    </div>

                    <!-- Products Table -->
                    <div class="card">
                        <div class="card-header">
                            <h5><i class="fas fa-list"></i> Lista de Productos</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Imagen</th>
                                            <th>Producto</th>
                                            <th>Descripción</th>
                                            <th>Categoría</th>
                                            <th>Precio</th>
                                            <th>Tipo Precio</th>
                                            <th>Orden</th>
                                            <th>Estado</th>
                                            <th>Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($products as $product): ?>
                                        <tr>
                                            <td><?php echo $product['id_producto']; ?></td>
                                            <td>
                                                <?php if ($product['chr_pic_prod_path'] && $product['chr_pic_prod_path'] !== 'NA.jpg'): ?>
                                                    <img src="uploads/products/<?php echo $product['chr_pic_prod_path']; ?>" 
                                                         alt="<?php echo htmlspecialchars($product['chr_nombre_prod']); ?>" 
                                                         class="img-thumbnail" style="max-width: 50px; max-height: 50px;">
                                                <?php else: ?>
                                                    <i class="fas fa-image text-muted"></i>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($product['chr_nombre_prod']); ?></td>
                                            <td><?php echo htmlspecialchars($product['chr_desc_prod']); ?></td>
                                            <td><?php echo htmlspecialchars($product['category_name']); ?></td>
                                            <td>$<?php echo number_format($product['price'], 2); ?></td>
                                            <td><?php echo htmlspecialchars($product['price_type_name']); ?></td>
                                            <td><?php echo $product['fl_ordenar']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $product['int_activo'] ? 'success' : 'danger'; ?>">
                                                    <?php echo $product['int_activo'] ? 'Activo' : 'Inactivo'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <a href="products_complete.php?action=edit&id=<?php echo $product['id_producto']; ?>" 
                                                       class="btn btn-sm btn-warning" title="Editar">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <a href="products_complete.php?action=clone&id=<?php echo $product['id_producto']; ?>" 
                                                       class="btn btn-sm btn-info" title="Clonar">
                                                        <i class="fas fa-copy"></i>
                                                    </a>
                                                    <a href="products_complete.php?action=delete&id=<?php echo $product['id_producto']; ?>" 
                                                       class="btn btn-sm btn-danger" title="Eliminar"
                                                       onclick="return confirm('¿Está seguro de eliminar este producto?')">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </body>
    </html>
    <?php
}

function handleEdit($pdo) {
    $id = $_GET['id'] ?? 0;
    
    $stmt = $pdo->prepare("SELECT p.*, pp.dbl_precio, pp.int_tipo_precio 
                         FROM tbl_productos p 
                         LEFT JOIN tbl_precios_productos pp ON p.id_producto = pp.id_producto AND pp.bit_activo = 1 
                         WHERE p.id_producto = ? AND p.int_activo = 1");
    $stmt->execute([$id]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$product) {
        $_SESSION['error'] = 'Producto no encontrado.';
        header("Location: products_complete.php");
        exit();
    }
    
    $categories = $pdo->query("SELECT * FROM tbl_categorias WHERE bit_activo = 1 ORDER BY fl_orden ASC")->fetchAll(PDO::FETCH_ASSOC);
    $price_types = $pdo->query("SELECT * FROM tbl_tipos_precios WHERE bit_activo = 1")->fetchAll(PDO::FETCH_ASSOC);
    $variants = $pdo->query("SELECT * FROM tbl_variantes_platillos WHERE bit_activo = 1 ORDER BY fl_ordenar ASC")->fetchAll(PDO::FETCH_ASSOC);
    $product_variants = $pdo->prepare("SELECT id_variante FROM tbl_prods_variantes WHERE id_producto = ? AND int_activo = 1");
    $product_variants->execute([$id]);
    $selected_variants = array_column($product_variants->fetchAll(PDO::FETCH_ASSOC), 'id_variante');
    
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Editar Producto - Tacos Roy</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    </head>
    <body>
        <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
            <div class="container-fluid">
                <a class="navbar-brand" href="#">Tacos Roy Admin</a>
                <div class="navbar-nav">
                    <a class="nav-link" href="products_complete.php">Productos</a>
                    <a class="nav-link" href="categories.php">Categorías</a>
                    <a class="nav-link" href="logout.php">Salir</a>
                </div>
            </div>
        </nav>

        <div class="container-fluid mt-3">
            <div class="row">
                <div class="col-12">
                    <h1>Editar Producto</h1>
                    
                    <form method="post" action="products_complete.php?action=save" enctype="multipart/form-data">
                        <input type="hidden" name="id" value="<?php echo $product['id_producto']; ?>">
                        
                        <div class="row">
                            <!-- Left Column - Product Details -->
                            <div class="col-md-8">
                                <div class="card">
                                    <div class="card-header">
                                        <h5>Información del Producto</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group mb-3">
                                                    <label>Nombre del Producto *</label>
                                                    <input type="text" name="product_name" class="form-control" 
                                                           value="<?php echo htmlspecialchars($product['chr_nombre_prod']); ?>" required>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group mb-3">
                                                    <label>Categoría *</label>
                                                    <select name="category_id" class="form-control" required>
                                                        <option value="">Seleccione...</option>
                                                        <?php foreach ($categories as $category): ?>
                                                        <option value="<?php echo $category['id_categoria']; ?>" 
                                                                <?php echo $category['id_categoria'] == $product['id_categoria'] ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($category['chr_nombre_cat']); ?>
                                                        </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label>Descripción</label>
                                            <textarea name="description" class="form-control" rows="3"><?php echo htmlspecialchars($product['chr_desc_prod']); ?></textarea>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="form-group mb-3">
                                                    <label>Precio *</label>
                                                    <input type="number" name="price" class="form-control" step="0.01" 
                                                           value="<?php echo $product['dbl_precio']; ?>" required>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group mb-3">
                                                    <label>Tipo de Precio *</label>
                                                    <select name="price_type" class="form-control" required>
                                                        <option value="">Seleccione...</option>
                                                        <?php foreach ($price_types as $type): ?>
                                                        <option value="<?php echo $type['id_tipo_precio']; ?>" 
                                                                <?php echo $type['id_tipo_precio'] == $product['int_tipo_precio'] ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($type['chr_nombre_precio']); ?>
                                                        </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group mb-3">
                                                    <label>Orden</label>
                                                    <input type="number" name="order" class="form-control" 
                                                           value="<?php echo $product['fl_ordenar']; ?>">
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label>Imagen del Producto</label>
                                            <input type="file" name="product_image" class="form-control" accept="image/*">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Right Column - Variants -->
                            <div class="col-md-4">
                                <div class="card">
                                    <div class="card-header">
                                        <h5>Variantes del Producto</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="form-group mb-3">
                                            <label>Seleccione las variantes disponibles:</label>
                                            <div class="row">
                                                <?php foreach ($variants as $variant): ?>
                                                <div class="col-md-6">
                                                    <div class="form-check">
                                                        <input type="checkbox" name="variants[]" 
                                                               value="<?php echo $variant['id_variante_pl']; ?>" 
                                                               class="form-check-input"
                                                               <?php echo in_array($variant['id_variante_pl'], $selected_variants) ? 'checked' : ''; ?>>
                                                        <label class="form-check-label">
                                                            <?php echo htmlspecialchars($variant['chr_variante_nombre']); ?>
                                                        </label>
                                                    </div>
                                                </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <div class="form-check">
                                                <input type="checkbox" name="is_combo" class="form-check-input" <?php echo ($product['is_combo'] ?? false) ? 'checked' : ''; ?>>
                                                <label class="form-check-label">Es parte de un combo</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="text-center mt-3">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Actualizar Producto
                            </button>
                            <a href="products_complete.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancelar
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </body>
    </html>

}
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Agregar Nuevo Producto - Tacos Roy</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    </head>
    <body>
        <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
            <div class="container-fluid">
                <a class="navbar-brand" href="#">Tacos Roy Admin</a>
                <div class="navbar-nav">
                    <a class="nav-link" href="products_complete.php">Productos</a>
                    <a class="nav-link" href="categories.php">Categorías</a>
                    <a class="nav-link" href="logout.php">Salir</a>
                </div>
            </div>
        </nav>

        <div class="container-fluid mt-3">
            <div class="row">
                <div class="col-12">
                    <h1>Agregar Nuevo Producto</h1>
                    
                    <form method="post" action="products_complete.php?action=save" enctype="multipart/form-data">
                        <div class="row">
                            <!-- Left Column - Product Details -->
                            <div class="col-md-8">
                                <div class="card">
                                    <div class="card-header">
                                        <h5>Información del Producto</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group mb-3">
                                                    <label>Nombre del Producto *</label>
                                                    <input type="text" name="product_name" class="form-control" required>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group mb-3">
                                                    <label>Categoría *</label>
                                                    <select name="category_id" class="form-control" required>
                                                        <option value="">Seleccione...</option>
                                                        <?php foreach ($categories as $category): ?>
                                                        <option value="<?php echo $category['id_categoria']; ?>">
                                                            <?php echo htmlspecialchars($category['chr_nombre_cat']); ?>
                                                        </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label>Descripción</label>
                                            <textarea name="description" class="form-control" rows="3"></textarea>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="form-group mb-3">
                                                    <label>Precio *</label>
                                                    <input type="number" name="price" class="form-control" step="0.01" required>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group mb-3">
                                                    <label>Tipo de Precio *</label>
                                                    <select name="price_type" class="form-control" required>
                                                        <option value="">Seleccione...</option>
                                                        <?php foreach ($price_types as $type): ?>
                                                        <option value="<?php echo $type['id_tipo_precio']; ?>">
                                                            <?php echo htmlspecialchars($type['chr_nombre_precio']); ?>
                                                        </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group mb-3">
                                                    <label>Orden</label>
                                                    <input type="number" name="order" class="form-control" value="0">
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label>Imagen del Producto</label>
                                            <input type="file" name="product_image" class="form-control" accept="image/*">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Right Column - Variants -->
                            <div class="col-md-4">
                                <div class="card">
                                    <div class="card-header">
                                        <h5>Variantes del Producto</h5>
                                    </div>
                                    <div class="card-body">
                                        <div class="form-group mb-3">
                                            <label>Seleccione las variantes disponibles:</label>
                                            <div class="row">
                                                <?php foreach ($variants as $variant): ?>
                                                <div class="col-md-6">
                                                    <div class="form-check">
                                                        <input type="checkbox" name="variants[]" 
                                                               value="<?php echo $variant['id_variante_pl']; ?>" 
                                                               class="form-check-input">
                                                        <label class="form-check-label">
                                                            <?php echo htmlspecialchars($variant['chr_variante_nombre']); ?>
                                                        </label>
                                                    </div>
                                                </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <div class="form-check">
                                                <input type="checkbox" name="is_combo" class="form-check-input">
                                                <label class="form-check-label">Es parte de un combo</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="text-center mt-3">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Guardar Producto
                            </button>
                            <a href="products_complete.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancelar
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </body>
    </html>
    <?php
}

// Function to handle saving product
function handleSave($pdo) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header("Location: products_complete.php");
        exit();
    }
    
    $product_name = $_POST['product_name'] ?? '';
    $description = $_POST['description'] ?? '';
    $category_id = $_POST['category_id'] ?? '';
    $price = $_POST['price'] ?? '';
    $price_type = $_POST['price_type'] ?? '';
    $order = $_POST['order'] ?? 0;
    $variants = $_POST['variants'] ?? [];
    $is_combo = isset($_POST['is_combo']) ? 1 : 0;
    
    // Validate required fields
    if (empty($product_name) || empty($category_id) || empty($price) || empty($price_type)) {
        $_SESSION['error'] = 'Por favor complete todos los campos requeridos.';
        header("Location: products_complete.php?action=add");
        exit();
    }
    
    try {
        $pdo->beginTransaction();
        
        if (isset($_POST['id']) && $_POST['id']) {
            // Update existing product
            $product_id = $_POST['id'];
            
            // Update product
            $stmt = $pdo->prepare("UPDATE tbl_productos 
                                 SET chr_nombre_prod = ?, chr_desc_prod = ?, id_categoria = ?, fl_ordenar = ? 
                                 WHERE id_producto = ?");
            $stmt->execute([$product_name, $description, $category_id, $order, $product_id]);
            
            // Deactivate old prices
            $stmt = $pdo->prepare("UPDATE tbl_precios_productos SET bit_activo = 0 WHERE id_producto = ?");
            $stmt->execute([$product_id]);
            
            // Insert new price
            $stmt = $pdo->prepare("INSERT INTO tbl_precios_productos 
                                 (id_producto, dbl_precio, int_tipo_precio, dat_fecha_precio_activo, bit_activo) 
                                 VALUES (?, ?, ?, NOW(), 1)");
            $stmt->execute([$product_id, $price, $price_type]);
            
            // Update variants
            $stmt = $pdo->prepare("UPDATE tbl_prods_variantes SET int_activo = 0 WHERE id_producto = ?");
            $stmt->execute([$product_id]);
            
            foreach ($variants as $variant_id) {
                $stmt = $pdo->prepare("INSERT INTO tbl_prods_variantes (id_producto, id_variante, int_activo) VALUES (?, ?, 1) 
                                     ON DUPLICATE KEY UPDATE int_activo = 1");
                $stmt->execute([$product_id, $variant_id]);
            }
            
            $_SESSION['message'] = 'Producto actualizado exitosamente.';
        } else {
            // Insert new product
            $stmt = $pdo->prepare("INSERT INTO tbl_productos 
                                 (chr_nombre_prod, chr_desc_prod, id_categoria, chr_pic_prod_path, int_activo, fl_ordenar) 
                                 VALUES (?, ?, ?, ?, 1, ?)");
            $stmt->execute([$product_name, $description, $category_id, 'NA.jpg', $order]);
            $product_id = $pdo->lastInsertId();
            
            // Insert price
            $stmt = $pdo->prepare("INSERT INTO tbl_precios_productos 
                                 (id_producto, dbl_precio, int_tipo_precio, dat_fecha_precio_activo, bit_activo) 
                                 VALUES (?, ?, ?, NOW(), 1)");
            $stmt->execute([$product_id, $price, $price_type]);
            
            // Handle variants
            foreach ($variants as $variant_id) {
                $stmt = $pdo->prepare("INSERT INTO tbl_prods_variantes (id_producto, id_variante, int_activo) VALUES (?, ?, 1)");
                $stmt->execute([$product_id, $variant_id]);
            }
            
            $_SESSION['message'] = 'Producto agregado exitosamente.';
        }
        
        $pdo->commit();
        
        header("Location: products_complete.php");
        exit();
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = 'Error al guardar el producto: ' . $e->getMessage();
        header("Location: products_complete.php?action=add");
        exit();
    }
}

// Function to handle deleting product
function handleDelete($pdo) {
    $id = $_GET['id'] ?? 0;
    
    try {
        $pdo->beginTransaction();
        
        // Soft delete product
        $stmt = $pdo->prepare("UPDATE tbl_productos SET int_activo = 0 WHERE id_producto = ?");
        $stmt->execute([$id]);
        
        // Deactivate prices
        $stmt = $pdo->prepare("UPDATE tbl_precios_productos SET bit_activo = 0 WHERE id_producto = ?");
        $stmt->execute([$id]);
        
        $pdo->commit();
        
        $_SESSION['message'] = 'Producto eliminado exitosamente.';
        header("Location: products_complete.php");
        exit();
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = 'Error al eliminar el producto: ' . $e->getMessage();
        header("Location: products_complete.php");
        exit();
    }
}

// Display messages
if (isset($_SESSION['message'])) {
    echo '<div class="alert alert-success">' . $_SESSION['message'] . '</div>';
    unset($_SESSION['message']);
}

if (isset($_SESSION['error'])) {
    echo '<div class="alert alert-danger">' . $_SESSION['error'] . '</div>';
    unset($_SESSION['error']);
}
?>
