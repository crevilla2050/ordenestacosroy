<?php
// categories.php - CRUD interface for categories management
// Based on the tbl_categorias table structure

require_once 'db.php';

// Start session
session_start();

// Check if user is logged in (basic authentication check)
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

// Set page title
$page_title = "Gestión de Categorías";

// Handle CRUD operations
$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? 0;

// Initialize variables
$category = [
    'id_categoria' => '',
    'chr_nombre_cat' => '',
    'chr_desc_cat' => '',
    'fl_orden' => 0,
    'bit_visible' => 1,
    'bit_activo' => 1
];

$error = '';
$success = '';

// Process form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // Sanitize input data
    $category = [
        'chr_nombre_cat' => trim($_POST['chr_nombre_cat'] ?? ''),
        'chr_desc_cat' => trim($_POST['chr_desc_cat'] ?? ''),
        'fl_orden' => floatval($_POST['fl_orden'] ?? 0),
        'bit_visible' => isset($_POST['bit_visible']) ? 1 : 0,
        'bit_activo' => isset($_POST['bit_activo']) ? 1 : 0
    ];
    
    // Validate required fields
    if (empty($category['chr_nombre_cat'])) {
        $error = "El nombre de la categoría es requerido.";
    } elseif (strlen($category['chr_nombre_cat']) > 64) {
        $error = "El nombre de la categoría no puede exceder 64 caracteres.";
    } elseif (strlen($category['chr_desc_cat']) > 256) {
        $error = "La descripción no puede exceder 256 caracteres.";
    } else {
        try {
            if ($action === 'create') {
                // Create new category
                $stmt = $pdo->prepare("INSERT INTO tbl_categorias (chr_nombre_cat, chr_desc_cat, fl_orden, bit_visible, bit_activo) 
                                      VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([
                    $category['chr_nombre_cat'],
                    $category['chr_desc_cat'],
                    $category['fl_orden'],
                    $category['bit_visible'],
                    $category['bit_activo']
                ]);
                $success = "Categoría creada exitosamente.";
                
            } elseif ($action === 'update' && $id > 0) {
                // Update existing category
                $stmt = $pdo->prepare("UPDATE tbl_categorias SET 
                                      chr_nombre_cat = ?, 
                                      chr_desc_cat = ?, 
                                      fl_orden = ?, 
                                      bit_visible = ?, 
                                      bit_activo = ? 
                                      WHERE id_categoria = ?");
                $stmt->execute([
                    $category['chr_nombre_cat'],
                    $category['chr_desc_cat'],
                    $category['fl_orden'],
                    $category['bit_visible'],
                    $category['bit_activo'],
                    $id
                ]);
                $success = "Categoría actualizada exitosamente.";
                
            } elseif ($action === 'delete' && $id > 0) {
                // Check if category has products
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM tbl_productos WHERE id_categoria = ? AND int_activo = 1");
                $stmt->execute([$id]);
                $product_count = $stmt->fetchColumn();
                
                if ($product_count > 0) {
                    $error = "No se puede eliminar la categoría porque tiene productos asociados.";
                } else {
                    // Delete category (soft delete)
                    $stmt = $pdo->prepare("UPDATE tbl_categorias SET bit_activo = 0 WHERE id_categoria = ?");
                    $stmt->execute([$id]);
                    $success = "Categoría eliminada exitosamente.";
                }
            }
            
            if (empty($error)) {
                header("Location: categories.php?action=list&success=" . urlencode($success));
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
        $page_title = "Nueva Categoría";
        break;
        
    case 'edit':
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("SELECT * FROM tbl_categorias WHERE id_categoria = ?");
                $stmt->execute([$id]);
                $category = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$category) {
                    header("Location: categories.php?action=list&error=" . urlencode("Categoría no encontrada."));
                    exit();
                }
                $page_title = "Editar Categoría: " . htmlspecialchars($category['chr_nombre_cat']);
            } catch (PDOException $e) {
                $error = "Error al cargar la categoría: " . $e->getMessage();
            }
        }
        break;
        
    case 'list':
    default:
        $page_title = "Listado de Categorías";
        
        // Get filter parameters
        $search = $_GET['search'] ?? '';
        $status = $_GET['status'] ?? 'all';
        
        // Build query
        $where = ["bit_activo = 1"];
        $params = [];
        
        if (!empty($search)) {
            $where[] = "(chr_nombre_cat LIKE ? OR chr_desc_cat LIKE ?)";
            $search_param = "%$search%";
            $params = array_merge($params, [$search_param, $search_param]);
        }
        
        if ($status !== 'all') {
            $where[] = "bit_activo = ?";
            $params[] = ($status === 'active') ? 1 : 0;
        }
        
        $where_clause = implode(" AND ", $where);
        
        // Get categories
        try {
            $stmt = $pdo->prepare("SELECT * FROM tbl_categorias WHERE $where_clause ORDER BY fl_orden ASC, chr_nombre_cat ASC");
            $stmt->execute($params);
            $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Get product count for each category
            $stmt = $pdo->prepare("SELECT id_categoria, COUNT(*) as product_count 
                                 FROM tbl_productos 
                                 WHERE int_activo = 1 
                                 GROUP BY id_categoria");
            $stmt->execute();
            $product_counts = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $product_counts[$row['id_categoria']] = $row['product_count'];
            }
        } catch (PDOException $e) {
            $error = "Error al cargar las categorías: " . $e->getMessage();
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
        .category-card {
            transition: transform 0.2s;
        }
        .category-card:hover {
            transform: translateY(-2px);
        }
        .product-count {
            font-size: 0.9em;
            color: #6c757d;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block bg-light sidebar">
                <div class="position-sticky pt-3">
                    <h6 class="sidebar-heading d-flex justify-content-between align-items-center px-3 mt-4 mb-1 text-muted">
                        <span>Menú</span>
                    </h6>
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="index.php">
                                <i class="fas fa-home"></i> Inicio
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="products.php">
                                <i class="fas fa-box"></i> Productos
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="categories.php">
                                <i class="fas fa-tags"></i> Categorías
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="inventory.php">
                                <i class="fas fa-warehouse"></i> Inventario
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="export_products_csv.php">
                                <i class="fas fa-file-export"></i> Exportar Productos
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="import_products_csv.php">
                                <i class="fas fa-file-import"></i> Importar Productos
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2"><?php echo htmlspecialchars($page_title); ?></h1>
                    <?php if ($action === 'list'): ?>
                        <div class="btn-toolbar mb-2 mb-md-0">
                            <div class="btn-group me-2">
                                <a href="categories.php?action=create" class="btn btn-primary">
                                    <i class="fas fa-plus"></i> Nueva Categoría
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
                            <form method="GET" action="categories.php" class="row g-3">
                                <input type="hidden" name="action" value="list">
                                <div class="col-md-6">
                                    <label for="search" class="form-label">Buscar</label>
                                    <input type="text" class="form-control" id="search" name="search" 
                                           value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>" 
                                           placeholder="Nombre o descripción">
                                </div>
                                <div class="col-md-4">
                                    <label for="status" class="form-label">Estado</label>
                                    <select class="form-select" id="status" name="status">
                                        <option value="all" <?php echo (($_GET['status'] ?? 'all') === 'all') ? 'selected' : ''; ?>>Todas</option>
                                        <option value="active" <?php echo (($_GET['status'] ?? '') === 'active') ? 'selected' : ''; ?>>Activas</option>
                                        <option value="inactive" <?php echo (($_GET['status'] ?? '') === 'inactive') ? 'selected' : ''; ?>>Inactivas</option>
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

                    <div class="row">
                        <?php if (empty($categories)): ?>
                            <div class="col-12">
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle"></i> No se encontraron categorías
                                </div>
                            </div>
                        <?php else: ?>
                            <?php foreach ($categories as $cat): ?>
                                <div class="col-md-4 mb-4">
                                    <div class="card category-card">
                                        <div class="card-body">
                                            <h5 class="card-title">
                                                <?php echo htmlspecialchars($cat['chr_nombre_cat']); ?>
                                                <?php if (!$cat['bit_visible']): ?>
                                                    <span class="badge bg-secondary">Oculta</span>
                                                <?php endif; ?>
                                            </h5>
                                            <p class="card-text">
                                                <?php echo htmlspecialchars($cat['chr_desc_cat']); ?>
                                            </p>
                                            <div class="product-count">
                                                <i class="fas fa-box"></i> 
                                                <?php echo $product_counts[$cat['id_categoria']] ?? 0; ?> productos
                                            </div>
                                            <div class="mt-3">
                                                <div class="btn-group btn-group-sm">
                                                    <a href="categories.php?action=edit&id=<?php echo $cat['id_categoria']; ?>" 
                                                       class="btn btn-sm btn-warning" title="Editar">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <button type="button" class="btn btn-sm btn-danger" 
                                                            onclick="confirmDelete(<?php echo $cat['id_categoria']; ?>, '<?php echo htmlspecialchars($cat['chr_nombre_cat']); ?>')"
                                                            title="Eliminar" <?php echo ($product_counts[$cat['id_categoria']] ?? 0) > 0 ? 'disabled' : ''; ?>>
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Table view as alternative -->
                    <div class="table-responsive mt-4">
                        <table class="table table-striped table-hover">
                            <thead class="table-dark">
                                <tr>
                                    <th>ID</th>
                                    <th>Nombre</th>
                                    <th>Descripción</th>
                                    <th>Orden</th>
                                    <th>Visible</th>
                                    <th>Estado</th>
                                    <th>Productos</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($categories)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center">No se encontraron categorías</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($categories as $cat): ?>
                                        <tr>
                                            <td><?php echo $cat['id_categoria']; ?></td>
                                            <td><?php echo htmlspecialchars($cat['chr_nombre_cat']); ?></td>
                                            <td><?php echo htmlspecialchars(substr($cat['chr_desc_cat'], 0, 50)) . (strlen($cat['chr_desc_cat']) > 50 ? '...' : ''); ?></td>
                                            <td><?php echo $cat['fl_orden']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $cat['bit_visible'] ? 'success' : 'secondary'; ?>">
                                                    <?php echo $cat['bit_visible'] ? 'Sí' : 'No'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo $cat['bit_activo'] ? 'success' : 'danger'; ?>">
                                                    <?php echo $cat['bit_activo'] ? 'Activa' : 'Inactiva'; ?>
                                                </span>
                                            </td>
                                            <td><?php echo $product_counts[$cat['id_categoria']] ?? 0; ?></td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <a href="categories.php?action=edit&id=<?php echo $cat['id_categoria']; ?>" 
                                                       class="btn btn-sm btn-warning" title="Editar">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <button type="button" class="btn btn-sm btn-danger" 
                                                            onclick="confirmDelete(<?php echo $cat['id_categoria']; ?>, '<?php echo htmlspecialchars($cat['chr_nombre_cat']); ?>')"
                                                            title="Eliminar" <?php echo ($product_counts[$cat['id_categoria']] ?? 0) > 0 ? 'disabled' : ''; ?>>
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
                            <h5 class="mb-0"><?php echo $action === 'create' ? 'Nueva Categoría' : 'Editar Categoría'; ?></h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="categories.php">
                                <input type="hidden" name="action" value="<?php echo $action; ?>">
                                <?php if ($action === 'edit'): ?>
                                    <input type="hidden" name="id" value="<?php echo $id; ?>">
                                <?php endif; ?>
                                
                                <div class="row">
                                    <div class="col-md-8">
                                        <div class="mb-3">
                                            <label for="chr_nombre_cat" class="form-label">Nombre *</label>
                                            <input type="text" class="form-control" id="chr_nombre_cat" name="chr_nombre_cat" 
                                                   value="<?php echo htmlspecialchars($category['chr_nombre_cat']); ?>" 
                                                   maxlength="64" required>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="mb-3">
                                            <label for="fl_orden" class="form-label">Orden</label>
                                            <input type="number" class="form-control" id="fl_orden" name="fl_orden" 
                                                   value="<?php echo $category['fl_orden']; ?>" 
                                                   step="0.1" min="0">
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="chr_desc_cat" class="form-label">Descripción</label>
                                    <textarea class="form-control" id="chr_desc_cat" name="chr_desc_cat" 
                                              rows="3" maxlength="256"><?php echo htmlspecialchars($category['chr_desc_cat']); ?></textarea>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" id="bit_visible" name="bit_visible" 
                                                       value="1" <?php echo $category['bit_visible'] ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="bit_visible">
                                                    Visible en el menú
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" id="bit_activo" name="bit_activo" 
                                                       value="1" <?php echo $category['bit_activo'] ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="bit_activo">
                                                    Activa
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="d-flex justify-content-between">
                                    <a href="categories.php?action=list" class="btn btn-secondary">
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
            if (confirm('¿Está seguro de eliminar la categoría "' + name + '"?')) {
                window.location.href = 'categories.php?action=delete&id=' + id;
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
