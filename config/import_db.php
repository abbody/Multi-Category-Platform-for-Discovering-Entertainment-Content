<?php
$ports = [3306, 3307, 3308];
$connectedPdo = null;
$connectedPort = null;

foreach ($ports as $port) {
    try {
        $pdo = new PDO("mysql:host=127.0.0.1;port=$port", "root", "", [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
        ]);
        echo "SUCCESS: Connected to MySQL/MariaDB server on port $port\n";
        $connectedPdo = $pdo;
        $connectedPort = $port;
        break;
    } catch (Exception $e) {
        echo "Port $port failed: " . $e->getMessage() . "\n";
    }
}

if (!$connectedPdo) {
    echo "Could not connect to MySQL on default WAMP ports. Please make sure WAMP MySQL/MariaDB service is running.\n";
    exit(1);
}

echo "Reading schema.sql...\n";
$sql = file_get_contents(__DIR__ . '/../database/schema.sql');

echo "Executing schema.sql...\n";
$connectedPdo->exec($sql);

echo "SUCCESS: Database `mcd_db` created and populated successfully on port $connectedPort!\n";

// Verify tables
$connectedPdo->exec("USE `mcd_db`");
$stmt = $connectedPdo->query("SHOW TABLES");
$tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
echo "Created Tables: " . implode(', ', $tables) . "\n";

foreach ($tables as $table) {
    $count = $connectedPdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    echo " - $table: $count rows\n";
}
