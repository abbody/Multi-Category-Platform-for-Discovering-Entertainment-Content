<?php
require_once __DIR__ . '/../config/db_connect.php';

$pdo = DB::getConnection();

// Check if columns exist in MySQL or SQLite
$colsToAdd = [
    'developer_author' => 'VARCHAR(150) NULL',
    'publisher_studio' => 'VARCHAR(150) NULL',
    'rating' => 'DECIMAL(3, 1) DEFAULT 9.0'
];

foreach ($colsToAdd as $col => $type) {
    try {
        $pdo->exec("ALTER TABLE Suggestion ADD COLUMN `$col` $type");
        echo "Added column `$col` to Suggestion table.\n";
    } catch (Exception $e) {
        // May already exist
        echo "Column `$col` check: " . $e->getMessage() . "\n";
    }
}
