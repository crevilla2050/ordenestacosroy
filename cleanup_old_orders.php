<?php
/**
 * Secure cleanup script for old orders and transactions
 * Deletes records older than 5 years with full audit trail
 */

// Prevent direct access
if (php_sapi_name() !== 'cli' && !isset($_SERVER['HTTP_AUTH_TOKEN'])) {
    die('Access denied. This script requires authentication.');
}

// Configuration
define('CUTOFF_YEARS', 5);
define('DRY_RUN', isset($_GET['dry_run']) && $_GET['dry_run'] == '1');
define('LOG_FILE', __DIR__ . '/logs/cleanup_' . date('Y-m-d') . '.log');

// Ensure log directory exists
if (!is_dir(__DIR__ . '/logs')) {
    mkdir(__DIR__ . '/logs', 0755, true);
}

// Database configuration
require_once __DIR__ . '/db.php';

class OrderCleanup {
    private $pdo;
    private $logFile;
    private $dryRun;
    private $deletedCounts = [];
    
    public function __construct($dryRun = false) {
        $this->pdo = getDatabaseConnection();
        $this->dryRun = $dryRun;
        $this->logFile = LOG_FILE;
        
        // Set PDO to throw exceptions
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        $this->log("=== Order Cleanup Started ===");
        $this->log("Mode: " . ($dryRun ? "DRY RUN" : "LIVE"));
        $this->log("Cutoff: " . CUTOFF_YEARS . " years ago");
    }
    
    private function log($message) {
        $timestamp = date('Y-m-d H:i:s');
        $logEntry = "[{$timestamp}] {$message}\n";
        file_put_contents($this->logFile, $logEntry, FILE_APPEND | LOCK_EX);
        
        if (!DRY_RUN || php_sapi_name() === 'cli') {
            echo $logEntry;
        }
    }
    
    private function getCutoffDate() {
        return date('Y-m-d H:i:s', strtotime('-' . CUTOFF_YEARS . ' years'));
    }
    
    private function countRecords($table, $whereClause, $params = []) {
        $sql = "SELECT COUNT(*) FROM {$table} WHERE {$whereClause}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }
    
    private function deleteRelatedRecords($orderId, $table, $column) {
        $count = $this->countRecords($table, "{$column} = ?", [$orderId]);
        
        if ($count > 0) {
            $this->log("  Found {$count} records in {$table}");
            
            if (!$this->dryRun) {
                $sql = "DELETE FROM {$table} WHERE {$column} = ?";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([$orderId]);
            }
            
            $this->deletedCounts[$table] = ($this->deletedCounts[$table] ?? 0) + $count;
        }
    }
    
    public function cleanupOldOrders() {
        $cutoffDate = $this->getCutoffDate();
        $this->log("Cutoff date: {$cutoffDate}");
        
        try {
            $this->pdo->beginTransaction();
            
            // Get old orders
            $sql = "SELECT id_orden_id, dt_horafecha_orden 
                    FROM tbl_ordenes 
                    WHERE dt_horafecha_orden < ?";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$cutoffDate]);
            $oldOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $this->log("Found " . count($oldOrders) . " orders to process");
            
            foreach ($oldOrders as $order) {
                $this->log("Processing order ID: {$order['id_orden_id']} ({$order['dt_horafecha_orden']})");
                
                // Get closed order ID if exists
                $sql = "SELECT id_orden_cerrada FROM tbl_ordenes_cerradas WHERE id_orden_id = ?";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute([$order['id_orden_id']]);
                $closedOrder = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($closedOrder) {
                    $closedOrderId = $closedOrder['id_orden_cerrada'];
                    
                    // Delete related records in proper order (respecting foreign keys)
                    $this->deleteRelatedRecords($closedOrderId, 'tbl_facturas', 'id_orden');
                    $this->deleteRelatedRecords($closedOrderId, 'tbl_facturas_clientes', 'id_factura');
                    $this->deleteRelatedRecords($closedOrderId, 'tbl_ordenes_descuento', 'id_orden_cerrada_id');
                    $this->deleteRelatedRecords($closedOrderId, 'tbl_propinas', 'id_orden_cerrada');
                    $this->deleteRelatedRecords($closedOrderId, 'tbl_orcon', 'id_orden');
                    
                    // Delete closed order
                    $this->deleteRelatedRecords($closedOrderId, 'tbl_ordenes_cerradas', 'id_orden_cerrada');
                }
                
                // Delete order-related records
                $this->deleteRelatedRecords($order['id_orden_id'], 'tbl_prods_x_orden', 'int_orden_id');
                $this->deleteRelatedRecords($order['id_orden_id'], 'tbl_ordenes_personal', 'id_orden_id');
                $this->deleteRelatedRecords($order['id_orden_id'], 'tbl_precio_tipo_ordenes', 'id_orden');
                $this->deleteRelatedRecords($order['id_orden_id'], 'tbl_ordenes_x_clientes', 'id_orden');
                
                // Delete combos related to this order
                $this->deleteRelatedRecords($order['id_orden_id'], 'tbl_combos_ordenes', 'id_orden_id');
                
                // Finally delete the order itself
                $this->deleteRelatedRecords($order['id_orden_id'], 'tbl_ordenes', 'id_orden_id');
            }
            
            if (!$this->dryRun) {
                $this->pdo->commit();
                $this->log("Transaction committed successfully");
            } else {
                $this->pdo->rollBack();
                $this->log("DRY RUN: Transaction rolled back");
            }
            
            $this->printSummary();
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            $this->log("ERROR: " . $e->getMessage());
            throw $e;
        }
    }
    
    private function printSummary() {
        $this->log("=== Cleanup Summary ===");
        foreach ($this->deletedCounts as $table => $count) {
            $this->log("{$table}: {$count} records");
        }
        $this->log("Total records to be " . ($this->dryRun ? "deleted (DRY RUN)" : "deleted") . ": " . array_sum($this->deletedCounts));
    }
    
    public function generateReport() {
        $cutoffDate = $this->getCutoffDate();
        
        $report = [
            'cutoff_date' => $cutoffDate,
            'orders_found' => 0,
            'details' => []
        ];
        
        // Get old orders
        $sql = "SELECT o.id_orden_id, o.dt_horafecha_orden, oc.id_orden_cerrada, oc.fl_total
                FROM tbl_ordenes o
                LEFT JOIN tbl_ordenes_cerradas oc ON o.id_orden_id = oc.id_orden_id
                WHERE o.dt_horafecha_orden < ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$cutoffDate]);
        $oldOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $report['orders_found'] = count($oldOrders);
        
        foreach ($oldOrders as $order) {
            $orderDetails = [
                'order_id' => $order['id_orden_id'],
                'order_date' => $order['dt_horafecha_orden'],
                'closed_order_id' => $order['id_orden_cerrada'],
                'total' => $order['fl_total'] ?? 0,
                'related_records' => []
            ];
            
            // Count related records
            $tables = [
                'tbl_prods_x_orden' => 'int_orden_id',
                'tbl_ordenes_personal' => 'id_orden_id',
                'tbl_precio_tipo_ordenes' => 'id_orden',
                'tbl_ordenes_x_clientes' => 'id_orden',
                'tbl_combos_ordenes' => 'id_orden_id'
            ];
            
            foreach ($tables as $table => $column) {
                $count = $this->countRecords($table, "{$column} = ?", [$order['id_orden_id']]);
                if ($count > 0) {
                    $orderDetails['related_records'][$table] = $count;
                }
            }
            
            if ($order['id_orden_cerrada']) {
                $closedTables = [
                    'tbl_facturas' => 'id_orden',
                    'tbl_facturas_clientes' => 'id_factura',
                    'tbl_ordenes_descuento' => 'id_orden_cerrada_id',
                    'tbl_propinas' => 'id_orden_cerrada',
                    'tbl_orcon' => 'id_orden',
                    'tbl_ordenes_cerradas' => 'id_orden_cerrada'
                ];
                
                foreach ($closedTables as $table => $column) {
                    if ($table === 'tbl_facturas_clientes') {
                        // Special handling for facturas_clientes
                        $sql = "SELECT COUNT(*) FROM tbl_facturas_clientes fc 
                                JOIN tbl_facturas f ON fc.id_factura = f.id_factura 
                                WHERE f.id_orden = ?";
                        $stmt = $this->pdo->prepare($sql);
                        $stmt->execute([$order['id_orden_cerrada']]);
                        $count = $stmt->fetchColumn();
                    } else {
                        $count = $this->countRecords($table, "{$column} = ?", [$order['id_orden_cerrada']]);
                    }
                    
                    if ($count > 0) {
                        $orderDetails['related_records'][$table] = $count;
                    }
                }
            }
            
            $report['details'][] = $orderDetails;
        }
        
        return $report;
    }
}

// CLI execution
if (php_sapi_name() === 'cli') {
    $dryRun = in_array('--dry-run', $argv);
    $cleanup = new OrderCleanup($dryRun);
    
    if (in_array('--report', $argv)) {
        $report = $cleanup->generateReport();
        echo json_encode($report, JSON_PRETTY_PRINT);
    } else {
        $cleanup->cleanupOldOrders();
    }
}

// Web execution with authentication
if (isset($_GET['cleanup'])) {
    // Simple token authentication (replace with proper auth in production)
    $validToken = 'your-secure-token-here'; // Change this in production
    
    if (!isset($_SERVER['HTTP_AUTH_TOKEN']) || $_SERVER['HTTP_AUTH_TOKEN'] !== $validToken) {
        http_response_code(401);
        die('Unauthorized');
    }
    
    $dryRun = isset($_GET['dry_run']) && $_GET['dry_run'] == '1';
    $cleanup = new OrderCleanup($dryRun);
    
    if (isset($_GET['report'])) {
        header('Content-Type: application/json');
        echo json_encode($cleanup->generateReport());
        exit;
    }
    
    $cleanup->cleanupOldOrders();
    echo "Cleanup completed. Check logs for details.";
}
?>
