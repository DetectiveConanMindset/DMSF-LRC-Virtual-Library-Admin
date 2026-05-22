<?php
header('Content-Type: application/json');
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method.'
    ]);
    exit;
}

$pc_name = trim($_POST['pc_name'] ?? '');

if ($pc_name === '') {
    echo json_encode([
        'success' => false,
        'message' => 'PC name is required.'
    ]);
    exit;
}

$sql = "UPDATE computers
        SET status = 'Offline', last_seen = NOW()
        WHERE pc_name = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $pc_name);
$stmt->execute();

echo json_encode([
    'success' => true,
    'message' => 'Computer set to offline.'
]);