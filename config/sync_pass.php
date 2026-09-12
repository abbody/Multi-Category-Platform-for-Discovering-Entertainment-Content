<?php
require_once __DIR__ . '/db_connect.php';

$pdo = DB::getConnection();
$adminPass = password_hash('Admin@123', PASSWORD_BCRYPT);
$userPass = password_hash('User@123', PASSWORD_BCRYPT);

$stmt = $pdo->prepare("UPDATE User SET password_hash = ? WHERE email = 'admin@mcd.local'");
$stmt->execute([$adminPass]);

$stmt = $pdo->prepare("UPDATE User SET password_hash = ? WHERE email = 'user@mcd.local'");
$stmt->execute([$userPass]);

echo "Updated passwords for admin and user successfully.\n";
