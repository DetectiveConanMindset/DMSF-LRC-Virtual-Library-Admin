<?php
require_once 'db.php';
header('Content-Type: application/json');

$pc_name = trim($_POST['pc_name'] ?? '');
$pc_number = trim($_POST['pc_number'] ?? '');
$mac_address = trim($_POST['mac_address'] ?? '');

if ($pc_name === '' && $pc_number === '' && $mac_address === '') {
    echo json_encode([
        'success' => false,
        'message' => 'Missing PC identifier'
    ]);
    exit;
}

$sql = "
    UPDATE computers
    SET 
        message_pending = 0,
        admin_message = NULL
    WHERE 
        (pc_name = ? AND pc_name <> '')
        OR (pc_number = ? AND pc_number <> '')
        OR (mac_address = ? AND mac_address <> '')
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    echo json_encode([
        'success' => false,
        'message' => 'Prepare failed: ' . $conn->error
    ]);
    exit;
}

$stmt->bind_param("sss", $pc_name, $pc_number, $mac_address);

if (!$stmt->execute()) {
    echo json_encode([
        'success' => false,
        'message' => 'Execute failed: ' . $stmt->error
    ]);
    exit;
}

echo json_encode([
    'success' => true,
    'message' => 'Admin message reset',
    'affected_rows' => $stmt->affected_rows
]);
?>