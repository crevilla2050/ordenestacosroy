<?php
session_start();
require_once 'db.php';
require_once 'functions.php';

function hashPassword($password) {
    return hash('sha256', $password);
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    if (!$username || !$password) {
        $error = 'Please enter both username and password.';
    } else {
        // Verify admin credentials by username
        $stmt = $pdo->prepare("SELECT id_usuario, chr_password FROM tbl_usuarios WHERE chr_login = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && hashPassword($password) === $user['chr_password']) {
            $userId = $user['id_usuario'];
            if (checkUserRole($userId)) {
                // Open new shift
                try {
                    $salt = bin2hex(random_bytes(16));
                    $insertStmt = $pdo->prepare("INSERT INTO tbl_control_fechas (dt_fecha_calendario, dt_comienzo_labores, chr_control) VALUES (CURDATE(), NOW(), ?)");
                    $insertStmt->execute([$salt]);
                    $newId = $pdo->lastInsertId();
                    $_SESSION['id_control_fecha'] = $newId;
                    header('Location: main.php');
                    exit;
                } catch (Exception $e) {
                    $error = 'Error opening new shift: ' . $e->getMessage();
                }
            } else {
                $error = 'You do not have permission to perform this action.';
            }
        } else {
            $error = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Open New Shift</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/custom.css" rel="stylesheet">
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 mt-5">
                <div class="card">
                    <div class="card-header">
                        <h3>Open New Shift</h3>
                    </div>
                    <div class="card-body">
                        <?php if ($error): ?>
                            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                        <?php endif; ?>
                        <p>A new shift needs to be opened. Please enter your username and password to confirm.</p>
                        <form method="post" action="open_shift.php">
                            <div class="mb-3">
                                <label for="username" class="form-label">Username</label>
                                <input type="text" name="username" id="username" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label for="password" class="form-label">Password</label>
                                <input type="password" name="password" id="password" class="form-control" required>
                            </div>
                            <button type="submit" class="btn btn-primary">Open Shift</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>