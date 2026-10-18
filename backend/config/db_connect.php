<?php
/**
 * Database connection bridge for backend/config/
 */
require_once __DIR__ . '/../../config/db_connect.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $pdo = DB::getConnection();
}
