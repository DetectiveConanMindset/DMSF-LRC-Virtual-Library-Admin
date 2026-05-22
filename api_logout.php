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

$student_id = trim($_POST['student_id'] ?? '');
$duration   = trim($_POST['duration'] ?? '');
$pc_name    = trim($_POST['pc_name'] ?? '');

if ($student_id === '') {
    echo json_encode([
        'success' => false,
        'message' => 'Student ID is required.'
    ]);
    exit;
}

$logSql = "UPDATE logs
           SET logout_time = NOW(), duration = ?, status = 'Offline'
           WHERE student_id = ? 
           AND status = 'Online'
           AND user_type = 'student'
           ORDER BY id DESC 
           LIMIT 1";

$logStmt = $conn->prepare($logSql);

if (!$logStmt) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to prepare logout query: ' . $conn->error
    ]);
    exit;
}

$logStmt->bind_param("ss", $duration, $student_id);

if (!$logStmt->execute()) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to update logout record.'
    ]);
    exit;
}

if ($pc_name !== '') {
    $compSql = "UPDATE computers
                SET status = 'Offline', last_seen = NOW()
                WHERE pc_name = ?";
    $compStmt = $conn->prepare($compSql);

    if ($compStmt) {
        $compStmt->bind_param("s", $pc_name);
        $compStmt->execute();
    }
}

echo json_encode([
    'success' => true,
    'message' => 'Logout successful.'
]);
exit;