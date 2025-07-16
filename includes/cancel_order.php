<?php
// api.php

header('Content-Type: application/json');
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'db.php';
require_once 'functions.php';
require_once 'includes/control_fecha.php';
require_once 'includes/post_actions.php';
require_once 'includes/new_order.php';
require_once 'includes/modify_order.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized: No active session']);
    exit;
}

initializeControlFecha($pdo);

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

switch ($method) {
    case 'POST':
        if (!is_array($input)) {
            $input = $_POST;
        }

        $_POST = $input;

        if (isset($input['action'])) {
            handlePostAction($pdo);
        } elseif (isset($input['new_order']) && $input['new_order'] == '1') {
            handleNewOrder($pdo);
        } elseif (isset($input['modify_order'])) {
            handleModifyOrder($pdo);
        } elseif (isset($input['cancel_order'])) {
            $orderId = intval($input['order_id'] ?? 0);
            if ($orderId > 0) {
                handleCancelOrder($pdo, $orderId);
            } else {
                http_response_code(400);
                echo json_encode(['error' => 'Bad request: missing or invalid order_id']);
                exit;
            }
        } else {
            http_response_code(400);
            echo json_encode(['error' => 'Bad request: unknown POST parameters']);
            exit;
        }
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        exit;
}
