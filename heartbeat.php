<?php
require_once 'db.php';
header('Content-Type: application/json');

$pc_name     = trim($_POST['pc_name'] ?? '');
$pc_number   = trim($_POST['pc_number'] ?? '');
$mac_address = trim($_POST['mac_address'] ?? '');
$email       = trim($_POST['email'] ?? '');

if ($pc_name === '' && $pc_number === '' && $mac_address === '') {
    echo json_encode([
        'success' => false,
        'message' => 'Missing PC identifier'
    ]);
    exit;
}

/* Check if computer exists */
$check = $conn->prepare("
    SELECT id FROM computers
    WHERE 
        (pc_name = ? AND pc_name <> '')
        OR (pc_number = ? AND pc_number <> '')
        OR (mac_address = ? AND mac_address <> '')
    LIMIT 1
");

if (!$check) {
    echo json_encode([
        'success' => false,
        'message' => 'Check prepare failed: ' . $conn->error
    ]);
    exit;
}

$check->bind_param("sss", $pc_name, $pc_number, $mac_address);
$check->execute();
$result = $check->get_result();

if ($row = $result->fetch_assoc()) {
    $computer_id = (int)$row['id'];

    $update = $conn->prepare("
        UPDATE computers
        SET 
            pc_name = IF(? <> '', ?, pc_name),
            pc_number = IF(? <> '', ?, pc_number),
            mac_address = IF(? <> '', ?, mac_address),
            status = 'Online',
            last_seen = NOW()
        WHERE id = ?
    ");

    if (!$update) {
        echo json_encode([
            'success' => false,
            'message' => 'Update prepare failed: ' . $conn->error
        ]);
        exit;
    }

    $update->bind_param(
        "ssssssi",
        $pc_name,
        $pc_name,
        $pc_number,
        $pc_number,
        $mac_address,
        $mac_address,
        $computer_id
    );

    $update->execute();

} else {
    $insert = $conn->prepare("
        INSERT INTO computers
            (pc_name, pc_number, ip_address, mac_address, status, last_seen, created_at)
        VALUES
            (?, ?, '', ?, 'Online', NOW(), NOW())
    ");

    if (!$insert) {
        echo json_encode([
            'success' => false,
            'message' => 'Insert prepare failed: ' . $conn->error
        ]);
        exit;
    }

    $insert->bind_param("sss", $pc_name, $pc_number, $mac_address);
    $insert->execute();
}

/* Update active student log heartbeat */
if ($email !== '') {
    $stmtLog = $conn->prepare("
        UPDATE logs
        SET last_seen = NOW()
        WHERE student_id = ?
        AND logout_time IS NULL
        AND LOWER(status) IN ('online', 'active')
        AND user_type = 'student'
    ");

    if ($stmtLog) {
        $stmtLog->bind_param("s", $email);
        $stmtLog->execute();
    }
}

echo json_encode([
    'success' => true,
    'message' => 'Heartbeat updated'
]);
?>