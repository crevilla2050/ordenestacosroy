<?php
// products.php - CRUD interface for products management
// Based on Gambas3 FProductos.class and FProductos.form structure

require_once 'db.php';

// Start session
session_start();

// Check if user is logged in (basic authentication check)
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Set page title
$page_title = "Gestión de Productos";

// Handle CRUD operations
$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? 0;

    // Initialize variables
    $product = [
        'id_producto' => '',
        'chr_nombre_prod' => '',
        'chr_desc_prod' => '',
        'fl_precio' => '',
        'fl_ordenar' => 0,
        'id_categoria' => '',
        'int_activo' => 1
    ];

$error = '';
$success = '';

// Process form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // Sanitize input data
    $product = [
        'chr_nombre_prod' => trim($_POST['chr_nombre_prod'] ?? ''),
        'chr_desc_prod' => trim($_POST['chr_desc_prod'] ?? ''),
        'fl_precio' => floatval($_POST['fl_precio'] ?? 0),
        'id_categoria' => intval($_POST['id_categoria'] ?? 0),
        'int_activo' => isset($_POST['int_activo']) ? 1 : 0
    ];
    
    // Validate required fields
    if (empty($product['chr_nombre_prod'])) {
        $error = "El nombre del producto es requerido.";
    } elseif ($product['fl_precio'] <= 0) {
        $error = "El precio debe ser mayor a 0.";
    } else {
            try {
                if ($action === 'create') {
                    // Start transaction
                    $pdo->beginTransaction();
                    
                    // Create new product
                    $stmt = $pdo->prepare("INSERT INTO tbl_productos (chr_nombre_prod, chr_desc_prod, fl_ordenar, id_categoria, int_activo) 
                                          VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([
                        $product['chr_nombre_prod'],
                        $product['chr_desc_prod'],
                        $product['fl_ordenar'],
                        $product['id_categoria'],
                        $product['int_activo']
                    ]);
                    
                    $product_id = $pdo->lastInsertId();
                    
                    // Insert price into tbl_precios_productos
                    $stmt = $pdo->prepare("INSERT INTO tbl_precios_productos (id_producto, dbl_precio, int_tipo_precio, bit_activo, dat_fecha_precio_activo) 
                                          VALUES (?, ?, 1, 1, NOW())");
                    $stmt->execute([
                        $product_id,
                        $product['fl_precio']
                    ]);
                    
                    $pdo->commit();
                    $success = "Producto creado exitosamente.";
                    
                } elseif ($action === 'update' && $id > 0) {
                    // Start transaction
                    $pdo->beginTransaction();
                    
                    // Update existing product
                    $stmt = $pdo->prepare("UPDATE tbl_productos SET chr_nombre_prod = ?, chr_desc_prod = ?, fl_ordenar = ?, 
                                          id_categoria = ?, int_activo = ? 
                                          WHERE id_producto = ?");
                    $stmt->execute([
                        $product['chr_nombre_prod'],
                        $product['chr_desc_prod'],
                        $product['fl_ordenar'],
                        $product['id_categoria'],
                        $product['int_activo'],
                        $id
                    ]);
                    
                    // Check current active prices for this product and price type
                    $stmt = $pdo->prepare("SELECT * FROM tbl_precios_productos 
                                         WHERE int_tipo_precio = 1 AND id_producto = ? AND bit_activo = 1");
                    $stmt->execute([$id]);
                    $currentPrices = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    // Deactivate all previous active prices for this product and price type
                    if (!empty($currentPrices)) {
                        $stmt = $pdo->prepare("UPDATE tbl_precios_productos SET bit_activo = 0 
                                             WHERE id_producto = ? AND int_tipo_precio = 1");
                        $stmt->execute([$id]);
                    }
                    
                    // Insert new price record
                    $stmt = $pdo->prepare("INSERT INTO tbl_precios_productos (id_producto, dbl_precio, int_tipo_precio, bit_activo, dat_fecha_precio_activo) 
                                          VALUES (?, ?, 1, 1, NOW())");
                    $stmt->execute([
                        $id,
                        $product['fl_precio']
                    ]);
                    
                    $pdo->commit();
                    $success = "Producto actualizado exitosamente.";
                
            } elseif ($action === 'delete' && $id > 0) {
                // Delete product (soft delete)
                $stmt = $pdo->prepare("UPDATE tbl_productos SET int_activo = 0 WHERE id_producto = ?");
                $stmt->execute([$id]);
                $success = "Producto eliminado exitosamente.";
            }
            
            if (empty($error)) {
                header("Location: products.php?action=list&success=" . urlencode($success));
                exit();
            }
        } catch (PDOException $e) {
            $error = "Error al procesar la operación: " . $e->getMessage();
        }
    }
}

// Handle different actions
switch ($action) {
    case 'create':
        $page_title = "Nuevo Producto";
        break;
        
    case 'edit':
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("SELECT p.id_producto as id, p.chr_nombre_prod as nombre, 
                                      p.chr_desc_prod as descripcion, pp.dbl_precio as fl_precio, p.fl_ordenar, p.int_activo as activo,
                                      p.id_categoria, c.chr_nombre_cat as categoria
                                      FROM tbl_productos p
                                      LEFT JOIN tbl_categorias c ON p.id_categoria = c.id_categoria
                                      LEFT JOIN tbl_precios_productos pp ON p.id_producto = pp.id_producto 
                                          AND pp.int_tipo_precio = 1 AND pp.bit_activo = 1
                                      WHERE p.id_producto = ?");
                $stmt->execute([$id]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$product) {
                    header("Location: products.php?action=list&error=" . urlencode("Producto no encontrado."));
                    exit();
                }
                
                $page_title = "Editar Producto: " . htmlspecialchars($product['nombre']);
            } catch (PDOException $e) {
                $error = "Error al cargar el producto: " . $e->getMessage();
            }
        }
        break;
        
    case 'list':
    default:
        $page_title = "Listado de Productos";
        
        // Get filter parameters
        $search = $_GET['search'] ?? '';
        $category = $_GET['category'] ?? '';
        $status = $_GET['status'] ?? 'all';
        
        // Build query - use the new view that includes all products
        $where = ["1=1"]; // Start with always true condition
        $params = [];
        
        if (!empty($search)) {
            $where[] = "(nombre LIKE ? OR descripcion LIKE ?)";
            $search_param = "%$search%";
            $params = array_merge($params, [$search_param, $search_param]);
        }
        
        if (!empty($category)) {
            $where[] = "id_categoria = ?";
            $params[] = $category;
        }
        
        if ($status !== 'all') {
            $where[] = "activo = ?";
            $params[] = ($status === 'active') ? 1 : 0;
        }
        
        $where_clause = implode(" AND ", $where);
        
        // Get products with proper price handling
        try {
                $stmt = $pdo->prepare("SELECT * FROM vw_productos_todos WHERE $where_clause ORDER BY fl_ordenar ASC, id_categoria, id ASC");
            $stmt->execute($params);
            $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get categories for filter
            $stmt = $pdo->query("SELECT id_categoria, chr_nombre_cat FROM tbl_categorias WHERE bit_activo = 1 ORDER BY chr_nombre_cat");
            $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $error = "Error al cargar los productos: " . $e->getMessage();
        }
        break;
}

// Get success/error messages from URL
if (isset($_GET['success'])) {
    $success = $_GET['success'];
}
if (isset($_GET['error'])) {
    $error = $_GET['error'];
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .table-responsive {
            margin-top: 20px;
        }
        .btn-group-sm .btn {
            margin-right: 2px;
        }
        .low-stock {
            background-color: #fff3cd !important;
        }
        .out-of-stock {
            background-color: #f8d7da !important;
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
                    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
                    <?php if ($action === 'list'): ?>
                        <div class="btn-toolbar mb-2 mb-md-0">
                            <div class="btn-group me-2">
                                <a href="products.php?action=create" class="btn btn-primary">
                                    <i class="fas fa-plus"></i> Nuevo Producto
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Messages -->
                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($error); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (!empty($success)): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if ($action === 'list'): ?>
                    <!-- List View -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Filtros</h5>
                        </div>
                        <div class="card-body">
                            <form method="GET" action="products.php" class="row g-3">
                                <input type="hidden" name="action" value="list">
                                <div class="col-md-4">
                                    <label for="search" class="form-label">Buscar</label>
                                    <input type="text" class="form-control" id="search" name="search" 
                                           value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>" 
                                           placeholder="Nombre, descripción o código">
                                </div>
                                <div class="col-md-3">
                                    <label for="category" class="form-label">Categoría</label>
                                <select class="form-select" id="category" name="category">
                                        <option value="">Todas</option>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?php echo htmlspecialchars($cat['id_categoria']); ?>" 
                                                    <?php echo (($_GET['category'] ?? '') == $cat['id_categoria']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($cat['chr_nombre_cat']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label for="status" class="form-label">Estado</label>
                                    <select class="form-select" id="status" name="status">
                                        <option value="all" <?php echo (($_GET['status'] ?? 'all') === 'all') ? 'selected' : ''; ?>>Todos</option>
                                        <option value="active" <?php echo (($_GET['status'] ?? '') === 'active') ? 'selected' : ''; ?>>Activos</option>
                                        <option value="inactive" <?php echo (($_GET['status'] ?? '') === 'inactive') ? 'selected' : ''; ?>>Inactivos</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">&nbsp;</label>
                                    <button type="submit" class="btn btn-primary form-control">
                                        <i class="fas fa-search"></i> Filtrar
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead class="table-dark">
                                <tr>
                                    <th>ID</th>
                                    <th>Nombre</th>
                                    <th>Descripción</th>
                                    <th>Categoría</th>
                                    <th>Precio</th>
                                    <th>Estado</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($products)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center">No se encontraron productos</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($products as $prod): ?>
                                        <tr>
                                            <td><?php echo $prod['id']; ?></td>
                                            <td><?php echo htmlspecialchars($prod['nombre']); ?></td>
                                            <td><?php echo htmlspecialchars(substr($prod['descripcion'], 0, 50)) . (strlen($prod['descripcion']) > 50 ? '...' : ''); ?></td>
                                            <td><?php echo htmlspecialchars($prod['categoria']); ?></td>
                                            <td>$<?php echo number_format($prod['precio'], 2); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $prod['activo'] ? 'success' : 'danger'; ?>">
                                                    <?php echo $prod['activo'] ? 'Activo' : 'Inactivo'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <a href="products.php?action=edit&id=<?php echo $prod['id']; ?>" 
                                                       class="btn btn-sm btn-warning" title="Editar">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <button type="button" class="btn btn-sm btn-danger" 
                                                            onclick="confirmDelete(<?php echo $prod['id']; ?>, '<?php echo htmlspecialchars($prod['nombre']); ?>')"
                                                            title="Eliminar">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                <?php elseif ($action === 'create' || $action === 'edit'): ?>
                    <!-- Form View -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><?php echo $action === 'create' ? 'Nuevo Producto' : 'Editar Producto'; ?></h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="products.php">
                                <input type="hidden" name="action" value="<?php echo $action; ?>">
                                <?php if ($action === 'edit'): ?>
                                    <input type="hidden" name="id" value="<?php echo $id; ?>">
                                <?php endif; ?>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="chr_nombre_prod" class="form-label">Nombre *</label>
                                            <input type="text" class="form-control" id="chr_nombre_prod" name="chr_nombre_prod" 
                                                   value="<?php echo htmlspecialchars($product['nombre'] ?? ''); ?>" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label for="id_categoria" class="form-label">Categoría</label>
                                            <select class="form-select" id="id_categoria" name="id_categoria">
                                                <option value="">Seleccione una categoría</option>
                                                <?php
                                                $stmt = $pdo->query("SELECT id_categoria, chr_nombre_cat FROM tbl_categorias WHERE bit_activo = 1 ORDER BY id_categoria");
                                                $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                                foreach ($categories as $cat): ?>
                                                    <option value="<?php echo $cat['id_categoria']; ?>" 
                                                            <?php echo ($product['id_categoria'] ?? '') == $cat['id_categoria'] ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($cat['chr_nombre_cat']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="chr_desc_prod" class="form-label">Descripción</label>
                                    <textarea class="form-control" id="chr_desc_prod" name="chr_desc_prod" 
                                              rows="3"><?php echo htmlspecialchars($product['descripcion'] ?? ''); ?></textarea>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="mb-3">
                                            <label for="fl_precio" class="form-label">Precio *</label>
                                            <input type="number" class="form-control" id="fl_precio" name="fl_precio" 
                                                   value="<?php echo htmlspecialchars($product['fl_precio'] ?? '0'); ?>" 
                                                   min="0" step="0.01" required>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="mb-3">
                                            <label for="fl_ordenar" class="form-label">Orden de visualización</label>
                                            <input type="number" class="form-control" id="fl_ordenar" name="fl_ordenar" 
                                                   value="<?php echo htmlspecialchars($product['fl_ordenar'] ?? '0'); ?>" 
                                                   min="0" step="1">
                                            <small class="form-text text-muted">Los productos se mostrarán en orden ascendente según este valor</small>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="mb-3">
                                            <div class="form-check mt-4">
                                                <input class="form-check-input" type="checkbox" id="int_activo" name="int_activo" 
                                                       value="1" <?php echo isset($product['activo']) && $product['activo'] ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="int_activo">
                                                    Activo
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="d-flex justify-content-between">
                                    <a href="products.php?action=list" class="btn btn-secondary">
                                        <i class="fas fa-arrow-left"></i> Cancelar
                                    </a>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i> Guardar
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        function confirmDelete(id, name) {
            if (confirm('¿Está seguro de eliminar el producto "' + name + '"?')) {
                window.location.href = 'products.php?action=delete&id=' + id;
            }
        }
        
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                if (alert.classList.contains('alert-dismissible')) {
                    alert.style.display = 'none';
                }
            });
        }, 5000);
    </script>
</body>
</html>
