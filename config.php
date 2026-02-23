<?php
define('DB_HOST', 'sql106.infinityfree.com');
define('DB_USER', 'if0_40911838');
define('DB_PASS', 'VJrVB7zUtONXnk');
define('DB_NAME', 'if0_40911838_data');

date_default_timezone_set('Asia/Ho_Chi_Minh');

function getDBConnection() {
    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($conn->connect_error) throw new Exception("Connection failed");
        $conn->set_charset("utf8mb4");
        return $conn;
    } catch (Exception $e) {
        error_log($e->getMessage());
        return null;
    }
}

function closeDBConnection($conn) {
    if ($conn) $conn->close();
}

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}
?>
