<?php
// admin/users.php
session_start();

// Check if user is logged in and has admin privileges
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

require_once 'db.php';
require_once 'functions.php';

// Check admin role
if (!checkUserRole($_SESSION['user_id'])) {
    header('Location: main.php');
    exit();
}

// Handle CRUD operations
$action = $_GET['action'] ?? 'list';
$message = '';

// Process form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'create':
            $login = $_POST['login'] ?? '';
            $password = $_POST['password'] ?? '';
            $status = $_POST['status'] ?? 1;
            $active = $_POST['active'] ?? 1;
            $personal_id = $_POST['personal_id'] ?? null;
            
            if ($login && $password) {
                $hashedPassword = hashPassword($password);
                $salt = generateSalt();
                
                try {
                    $pdo->beginTransaction();
                    
                    // Insert user
                    $stmt = $pdo->prepare("INSERT INTO tbl_usuarios (chr_login, chr_password, chr_salt, int_status, bit_activo) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$login, $hashedPassword, $salt, $status, $active]);
                    $userId = $pdo->lastInsertId();
                    
                    // Link to personal if provided
                    if ($personal_id) {
                        $stmt = $pdo->prepare("INSERT INTO tbl_usuarios_sistema (id_usuario, id_personal) VALUES (?, ?)");
                        $stmt->execute([$userId, $personal_id]);
                    }
                    
                    $pdo->commit();
                    $message = 'Usuario creado exitosamente';
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $message = 'Error al crear usuario: ' . $e->getMessage();
                }
            }
            break;
            
        case 'update':
            $id = $_POST['id'] ?? 0;
            $login = $_POST['login'] ?? '';
            $password = $_POST['password'] ?? '';
            $status = $_POST['status'] ?? 1;
            $active = $_POST['active'] ?? 1;
            $personal_id = $_POST['personal_id'] ?? null;
            
            if ($id && $login) {
                try {
                    $pdo->beginTransaction();
                    
                    // Update user
                    if ($password) {
                        // Check if salt exists for this user
                        $stmt = $pdo->prepare("SELECT chr_salt FROM tbl_usuarios WHERE id_usuario = ?");
                        $stmt->execute([$id]);
                        $user = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        $salt = $user['chr_salt'] ?? generateSalt();
                        
                        // If no salt exists, update with new salt
                        if (empty($user['chr_salt'])) {
                            $hashedPassword = hashPassword($password . $salt);
                            $stmt = $pdo->prepare("UPDATE tbl_usuarios SET chr_login = ?, chr_password = ?, chr_salt = ?, int_status = ?, bit_activo = ? WHERE id_usuario = ?");
                            $stmt->execute([$login, $hashedPassword, $salt, $status, $active, $id]);
                        } else {
                            // Use existing salt
                            $hashedPassword = hashPassword($password . $user['chr_salt']);
                            $stmt = $pdo->prepare("UPDATE tbl_usuarios SET chr_login = ?, chr_password = ?, int_status = ?, bit_activo = ? WHERE id_usuario = ?");
                            $stmt->execute([$login, $hashedPassword, $status, $active, $id]);
                        }
                    } else {
                        $stmt = $pdo->prepare("UPDATE tbl_usuarios SET chr_login = ?, int_status = ?, bit_activo = ? WHERE id_usuario = ?");
                        $stmt->execute([$login, $status, $active, $id]);
                    }
                    
                    // Update personal link
                    $stmt = $pdo->prepare("DELETE FROM tbl_usuarios_sistema WHERE id_usuario = ?");
                    $stmt->execute([$id]);
                    
                    if ($personal_id) {
                        $stmt = $pdo->prepare("INSERT INTO tbl_usuarios_sistema (id_usuario, id_personal) VALUES (?, ?)");
                        $stmt->execute([$id, $personal_id]);
                    }
                    
                    $pdo->commit();
                    $message = 'Usuario actualizado exitosamente';
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $message = 'Error al actualizar usuario: ' . $e->getMessage();
                }
            }
            break;
            
        case 'delete':
            $id = $_POST['id'] ?? 0;
            if ($id) {
                try {
                    $pdo->beginTransaction();
                    
                    // Delete user links
                    $stmt = $pdo->prepare("DELETE FROM tbl_usuarios_sistema WHERE id_usuario = ?");
                    $stmt->execute([$id]);
                    
                    // Delete user
                    $stmt = $pdo->prepare("DELETE FROM tbl_usuarios WHERE id_usuario = ?");
                    $stmt->execute([$id]);
                    
                    $pdo->commit();
                    $message = 'Usuario eliminado exitosamente';
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $message = 'Error al eliminar usuario: ' . $e->getMessage();
                }
            }
            break;
    }
}

// Get all users with personal info
$users = [];
try {
    $stmt = $pdo->prepare("
        SELECT u.*, p.id_personal, p.chr_nombre_persona, p.chr_apellidos, us.id_personal as linked_personal
        FROM tbl_usuarios u
        LEFT JOIN tbl_usuarios_sistema us ON u.id_usuario = us.id_usuario
        LEFT JOIN tbl_personal p ON us.id_personal = p.id_personal
        ORDER BY u.id_usuario DESC
    ");
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $message = 'Error al obtener usuarios: ' . $e->getMessage();
}

// Get all personal for dropdown
$personal = [];
try {
    $stmt = $pdo->prepare("SELECT id_personal, chr_nombre_persona, chr_apellidos FROM tbl_personal WHERE bit_activo = 1 ORDER BY chr_nombre_persona");
    $stmt->execute();
    $personal = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $message = 'Error al obtener personal: ' . $e->getMessage();
}

// Get user for edit
$editUser = null;
if ($action === 'edit' && isset($_GET['id'])) {
    $id = $_GET['id'];
    try {
        $stmt = $pdo->prepare("
            SELECT u.*, us.id_personal 
            FROM tbl_usuarios u
            LEFT JOIN tbl_usuarios_sistema us ON u.id_usuario = us.id_usuario
            WHERE u.id_usuario = ?
        ");
        $stmt->execute([$id]);
        $editUser = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $message = 'Error al obtener usuario: ' . $e->getMessage();
    }
}

// Helper functions
function hashPassword($password) {
    return hash('sha256', $password);
}

function generateSalt() {
    return bin2hex(random_bytes(16));
}

function getStatusText($status) {
    $statuses = [
        1 => 'Usuario',
        2 => 'Mesero',
        3 => 'Cajero',
        4 => 'Administrador',
        5 => 'Super Administrador'
    ];
    return $statuses[$status] ?? 'Desconocido';
}

function checkUserRole($id_usuario): int {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("SELECT int_status FROM tbl_usuarios WHERE id_usuario = ? AND bit_activo = 1");
        $stmt->execute([$id_usuario]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user && $user['int_status'] >= 3) {
            return 4; // Has admin privileges
        }
    } catch (Exception $e) {
        // Log error or handle exception as needed
        error_log("Error checking user role: " . $e->getMessage());
    }
    
    return 0; // No admin privileges
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Usuarios - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="main.php">
                <i class="fas fa-utensils"></i> Tacos Roy - Admin
            </a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="main.php">
                    <i class="fas fa-home"></i> Inicio
                </a>
                <a class="nav-link active" href="users.php">
                    <i class="fas fa-users"></i> Usuarios
                </a>
                <a class="nav-link" href="logout.php">
                    <i class="fas fa-sign-out-alt"></i> Salir
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <?php if ($message): ?>
            <div class="alert alert-info alert-dismissible fade show" role="alert">
                <?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-users"></i> Gestión de Usuarios del Sistema
                        </h5>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#userModal">
                            <i class="fas fa-plus"></i> Nuevo Usuario
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Usuario</th>
                                        <th>Nombre</th>
                                        <th>Estado</th>
                                        <th>Activo</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users as $user): ?>
                                        <tr>
                                            <td><?= $user['id_usuario'] ?></td>
                                            <td><?= htmlspecialchars($user['chr_login']) ?></td>
                                            <td>
                                                <?php if ($user['chr_nombre_persona']): ?>
                                                    <?= htmlspecialchars($user['chr_nombre_persona'] . ' ' . $user['chr_apellidos']) ?>
                                                <?php else: ?>
                                                    <em>No asignado</em>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?= $user['int_status'] >= 3 ? 'success' : 'warning' ?>">
                                                    <?= getStatusText($user['int_status']) ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?= $user['bit_activo'] ? 'success' : 'danger' ?>">
                                                    <?= $user['bit_activo'] ? 'Sí' : 'No' ?>
                                                </span>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-warning" 
                                                        onclick="editUser(<?= $user['id_usuario'] ?>)">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="btn btn-sm btn-danger" 
                                                        onclick="deleteUser(<?= $user['id_usuario'] ?>)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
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

    <!-- User Modal -->
    <div class="modal fade" id="userModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="userModalLabel">
                        <?= $action === 'edit' ? 'Editar Usuario' : 'Nuevo Usuario' ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="post">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="<?= $action === 'edit' ? 'update' : 'create' ?>">
                        <?php if ($action === 'edit'): ?>
                            <input type="hidden" name="id" value="<?= $editUser['id_usuario'] ?? '' ?>">
                        <?php endif; ?>
                        
                        <div class="mb-3">
                            <label for="login" class="form-label">Usuario</label>
                            <input type="text" class="form-control" id="login" name="login" 
                                   value="<?= $editUser['chr_login'] ?? '' ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="password" class="form-label">
                                Contraseña <?= $action !== 'edit' ? '(requerida)' : '(dejar vacío para no cambiar)' ?>
                            </label>
                            <input type="password" class="form-control" id="password" name="password" 
                                   <?= $action !== 'edit' ? 'required' : '' ?>>
                        </div>
                        
                        <div class="mb-3">
                            <label for="status" class="form-label">Rol/Nivel</label>
                            <select class="form-select" id="status" name="status" required>
                                <option value="1" <?= isset($editUser['int_status']) && $editUser['int_status'] == 1 ? 'selected' : '' ?>>Usuario</option>
                                <option value="2" <?= isset($editUser['int_status']) && $editUser['int_status'] == 2 ? 'selected' : '' ?>>Mesero</option>
                                <option value="3" <?= isset($editUser['int_status']) && $editUser['int_status'] == 3 ? 'selected' : '' ?>>Cajero</option>
                                <option value="4" <?= isset($editUser['int_status']) && $editUser['int_status'] == 4 ? 'selected' : '' ?>>Administrador</option>
                                <option value="5" <?= isset($editUser['int_status']) && $editUser['int_status'] == 5 ? 'selected' : '' ?>>Super Administrador</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="active" class="form-label">Activo</label>
                            <select class="form-select" id="active" name="active">
                                <option value="1" <?= isset($editUser['bit_activo']) && $editUser['bit_activo'] == 1 ? 'selected' : '' ?>>Sí</option>
                                <option value="0" <?= isset($editUser['bit_activo']) && $editUser['bit_activo'] == 0 ? 'selected' : '' ?>>No</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="personal_id" class="form-label">Personal Asociado</label>
                            <select class="form-select" id="personal_id" name="personal_id">
                                <option value="">-- Sin asignar --</option>
                                <?php foreach ($personal as $p): ?>
                                    <option value="<?= $p['id_personal'] ?>" 
                                            <?= isset($editUser['id_personal']) && $editUser['id_personal'] == $p['id_personal'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($p['chr_nombre_persona'] . ' ' . $p['chr_apellidos']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">
                            <?= $action === 'edit' ? 'Actualizar' : 'Crear' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Confirmar Eliminación</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>¿Está seguro de que desea eliminar este usuario?</p>
                    <p class="text-danger"><strong>Esta acción no se puede deshacer.</strong></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <form method="post" style="display: inline;">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" id="deleteUserId">
                        <button type="submit" class="btn btn-danger">Eliminar</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editUser(id) {
            window.location.href = 'users.php?action=edit&id=' + id;
        }

        function deleteUser(id) {
            document.getElementById('deleteUserId').value = id;
            new bootstrap.Modal(document.getElementById('deleteModal')).show();
        }

        // Auto-show edit modal if edit action
        <?php if ($action === 'edit' && $editUser): ?>
            new bootstrap.Modal(document.getElementById('userModal')).show();
        <?php endif; ?>
    </script>
</body>
</html>
