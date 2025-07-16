<?php
// actions.php (main router)

error_log('actions.php loaded');
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once 'db.php';
require_once 'functions.php';
require_once 'includes/control_fecha.php';
require_once 'includes/post_actions.php';
require_once 'includes/new_order.php';
require_once 'includes/modify_order.php';
require_once 'includes/cancel_order.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$idControlFecha = initializeControlFecha($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log('POST data received: ' . json_encode($_POST));

    if (isset($_POST['action'])) {
        handlePostAction($pdo);
    }

    if (isset($_POST['new_order']) && $_POST['new_order'] == '1') {
        handleNewOrder($pdo);
    }

    if (isset($_POST['modify_order'])) {
        handleModifyOrder($pdo);
    }

if (isset($_POST['cancel_order']) && isset($_POST['order_id'])) {
    handleCancelOrder($pdo, intval($_POST['order_id']));
}
} else {
    header('Location: main.php');
    exit;
}
