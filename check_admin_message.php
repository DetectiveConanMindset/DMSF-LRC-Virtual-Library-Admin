<?php
require_once 'db.php';
header('Content-Type: application/json');

$pc_name = trim($_POST['pc_name'] ?? '');
$pc_number = trim($_POST['pc_number'] ?? '');
$mac_address = trim($_POST['mac_address'] ?? '');

if ($pc_name === '' && $pc_number === '' && $mac_address === '') {
    echo json_encode([
        'success' => false,
        'has_message' => false,
        'message' => 'Missing PC identifier'
    ]);
    exit;
}

$sql = "
    SELECT id, admin_message, message_pending
    FROM computers
    WHERE 
        (pc_name = ? AND pc_name <> '')
        OR (pc_number = ? AND pc_number <> '')
        OR (mac_address = ? AND mac_address <> '')
    LIMIT 1
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    echo json_encode([
        'success' => false,
        'has_message' => false,
        'message' => 'Prepare failed: ' . $conn->error
    ]);
    exit;
}

$stmt->bind_param("sss", $pc_name, $pc_number, $mac_address);

if (!$stmt->execute()) {
    echo json_encode([
        'success' => false,
        'has_message' => false,
        'message' => 'Execute failed'
    ]);
    exit;
}

$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {

    $hasMessage = ((int)$row['message_pending'] === 1)
        && trim((string)$row['admin_message']) !== '';

    echo json_encode([
        'success' => true,
        'has_message' => $hasMessage,
        'admin_message' => $hasMessage ? $row['admin_message'] : ''
    ]);

} else {

    echo json_encode([
        'success' => false,
        'has_message' => false,
        'message' => 'Computer not found'
    ]);
}
?>