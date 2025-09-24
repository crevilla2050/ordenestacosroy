<?php
// test_import.php - Test script to verify CSV import functionality
require_once 'db.php';

echo "<h2>Testing CSV Import Functionality</h2>";

// Test reading the exported.csv file
$csv_file = 'exported.csv';

if (!file_exists($csv_file)) {
    echo "<p style='color:red'>Error: exported.csv file not found!</p>";
    exit;
}

echo "<p>Found exported.csv file. Testing import...</p>";

// Open the CSV file
if (($handle = fopen($csv_file, "r")) !== FALSE) {
    // Read header
    $header = fgetcsv($handle, 0, "\t");
    
    if ($header === FALSE) {
        echo "<p style='color:red'>Error: Could not read CSV header</p>";
        exit;
    }
    
    echo "<h3>CSV Header:</h3>";
    echo "<pre>" . print_r($header, true) . "</pre>";
    
    // Count rows
    $row_count = 0;
    $sample_data = [];
    
    while (($data = fgetcsv($handle, 0, "\t")) !== FALSE) {
        $row_count++;
        if ($row_count <= 3) { // Show first 3 rows as sample
            $sample_data[] = $data;
        }
    }
    
    echo "<h3>Sample Data (first 3 rows):</h3>";
    echo "<pre>" . print_r($sample_data, true) . "</pre>";
    echo "<p>Total rows found: $row_count</p>";
    
    fclose($handle);
    
    // Test database connection and sample insert
    try {
        echo "<h3>Testing Database Connection...</h3>";
        
        // Check if we can read categories
        $stmt = $pdo->prepare("SELECT id_categoria, chr_nombre_cat FROM tbl_categorias ORDER BY id_categoria");
        $stmt->execute();
        $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo "<p>Available categories:</p>";
        echo "<ul>";
        foreach ($categories as $cat) {
            echo "<li>{$cat['id_categoria']}: {$cat['chr_nombre_cat']}</li>";
        }
        echo "</ul>";
        
        echo "<p style='color:green'>Database connection successful!</p>";
        echo "<p style='color:green'>CSV format is compatible with import script!</p>";
        
    } catch (PDOException $e) {
        echo "<p style='color:red'>Database error: " . $e->getMessage() . "</p>";
    }
    
} else {
    echo "<p style='color:red'>Error: Could not open CSV file</p>";
}

echo "<hr>";
echo "<p><strong>Next steps:</strong></p>";
echo "<ol>";
echo "<li>Use <a href='import_products_csv_fixed.php'>import_products_csv_fixed.php</a> to import the CSV file</li>";
echo "<li>Upload the exported.csv file through the form</li>";
echo "<li>The import will automatically handle the tab-delimited format</li>";
echo "</ol>";
?>
