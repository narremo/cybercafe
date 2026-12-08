<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This password recovery utility can only run from the local command line.\n");
}

$dbHost = getenv('DB_HOST') ?: 'localhost';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPassword = getenv('DB_PASSWORD') ?: '';
$dbName = getenv('DB_NAME') ?: 'cybercafe_db';
$dbPort = (int) (getenv('DB_PORT') ?: 3307);
$username = $argv[1] ?? 'admin';

echo "Enter the new password for admin username '{$username}': ";
$newPassword = rtrim(fgets(STDIN));
echo "\n";

$newPassword = trim($newPassword);
if (strlen($newPassword) < 8) {
    exit("Error: Password must be at least 8 characters.\n");
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli($dbHost, $dbUser, $dbPassword, $dbName, $dbPort);
    $conn->set_charset('utf8mb4');

    $stmt = $conn->prepare("SELECT admin_id FROM admins WHERE username = ?");
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();

    if (!$admin) {
        exit("Error: Admin username '{$username}' was not found.\n");
    }

    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $update = $conn->prepare("UPDATE admins SET password_hash = ? WHERE admin_id = ?");
    $adminId = (int) $admin['admin_id'];
    $update->bind_param('si', $hash, $adminId);
    $update->execute();

    echo "Password reset successfully for '{$username}'.\n";
} catch (mysqli_sql_exception $error) {
    exit("Database error: " . $error->getMessage() . "\n");
}
