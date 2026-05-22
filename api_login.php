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

$email         = trim($_POST['email'] ?? '');
$pc_name       = trim($_POST['pc_name'] ?? '');
$pc_number     = trim($_POST['pc_number'] ?? '');
$ip_address    = trim($_POST['ip_address'] ?? '');
$mac_address   = trim($_POST['mac_address'] ?? '');
$location      = trim($_POST['location'] ?? '');
$newYearLevel  = trim($_POST['new_year_level'] ?? '');

function upsertComputer($conn, $pc_name, $pc_number, $ip_address, $mac_address) {
    if ($pc_name === '') {
        return;
    }

    $checkSql = "SELECT id FROM computers WHERE pc_name = ? LIMIT 1";
    $checkStmt = $conn->prepare($checkSql);

    if ($checkStmt) {
        $checkStmt->bind_param("s", $pc_name);
        $checkStmt->execute();
        $checkRes = $checkStmt->get_result();

        if ($checkRes->fetch_assoc()) {
            $updateSql = "UPDATE computers
                          SET pc_number = ?, ip_address = ?, mac_address = ?, status = 'Online', last_seen = NOW()
                          WHERE pc_name = ?";
            $updateStmt = $conn->prepare($updateSql);

            if ($updateStmt) {
                $updateStmt->bind_param("ssss", $pc_number, $ip_address, $mac_address, $pc_name);
                $updateStmt->execute();
            }
        } else {
            $insertCompSql = "INSERT INTO computers (pc_name, pc_number, ip_address, mac_address, status, last_seen)
                              VALUES (?, ?, ?, ?, 'Online', NOW())";
            $insertCompStmt = $conn->prepare($insertCompSql);

            if ($insertCompStmt) {
                $insertCompStmt->bind_param("ssss", $pc_name, $pc_number, $ip_address, $mac_address);
                $insertCompStmt->execute();
            }
        }
    }
}

/* =========================
   STUDENT LOGIN ONLY
========================= */
if ($email === '') {
    echo json_encode([
        'success' => false,
        'message' => 'Email is required.'
    ]);
    exit;
}

$allowedYearLevels = [
    '1st Year',
    '2nd Year',
    '3rd Year',
    '4th Year',
    '5th Year',
    '6th Year'
];

$sql = "SELECT full_name, course, year_level, needs_year_update
        FROM students
        WHERE email = ?
        LIMIT 1";
$stmt = $conn->prepare($sql);

if (!$stmt) {
    echo json_encode([
        'success' => false,
        'message' => 'Prepare failed: ' . $conn->error
    ]);
    exit;
}

$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if (!$row = $result->fetch_assoc()) {
    echo json_encode([
        'success' => false,
        'message' => 'Email not found.'
    ]);
    exit;
}

$fullName         = $row['full_name'];
$course           = $row['course'] ?? '';
$currentYearLevel = $row['year_level'] ?? '';
$needsYearUpdate  = (int)($row['needs_year_update'] ?? 0);

/* =========================
   BLOCK MULTIPLE LOGIN
   Same account cannot login if already active
========================= */
$activeSql = "SELECT pc_number, location, login_time
              FROM logs
              WHERE student_id = ?
              AND user_type = 'student'
              AND status = 'Online'
              AND logout_time IS NULL
              ORDER BY login_time DESC
              LIMIT 1";
$activeStmt = $conn->prepare($activeSql);

if ($activeStmt) {
    $activeStmt->bind_param("s", $email);
    $activeStmt->execute();
    $activeResult = $activeStmt->get_result();

    if ($activeRow = $activeResult->fetch_assoc()) {
        $activePc = $activeRow['pc_number'] ?: 'another PC';
        $activeLocation = $activeRow['location'] ?: 'Unknown location';

        echo json_encode([
            'success' => false,
            'message' => "This account is already logged in on PC {$activePc} ({$activeLocation}). Please logout first before logging in to another PC."
        ]);
        exit;
    }
}

if ($needsYearUpdate === 1) {
    if ($newYearLevel === '') {
        echo json_encode([
            'success' => false,
            'require_year_update' => true,
            'message' => 'Please update your year level before continuing.',
            'course' => $course,
            'current_year_level' => $currentYearLevel,
            'allowed_year_levels' => $allowedYearLevels
        ]);
        exit;
    }

    if (!in_array($newYearLevel, $allowedYearLevels, true)) {
        echo json_encode([
            'success' => false,
            'require_year_update' => true,
            'message' => 'Invalid year level selected.',
            'course' => $course,
            'current_year_level' => $currentYearLevel,
            'allowed_year_levels' => $allowedYearLevels
        ]);
        exit;
    }

    $updateYearSql = "UPDATE students
                      SET year_level = ?, needs_year_update = 0
                      WHERE email = ?";
    $updateYearStmt = $conn->prepare($updateYearSql);

    if (!$updateYearStmt) {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to prepare year update query: ' . $conn->error
        ]);
        exit;
    }

    $updateYearStmt->bind_param("ss", $newYearLevel, $email);

    if (!$updateYearStmt->execute()) {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to update year level.'
        ]);
        exit;
    }

    $currentYearLevel = $newYearLevel;
    $needsYearUpdate = 0;
}

upsertComputer($conn, $pc_name, $pc_number, $ip_address, $mac_address);

$logSql = "INSERT INTO logs 
           (student_id, full_name, pc_number, location, login_time, status, user_type)
           VALUES (?, ?, ?, ?, NOW(), 'Online', 'student')";
$logStmt = $conn->prepare($logSql);

if ($logStmt) {
    $logStmt->bind_param("ssss", $email, $fullName, $pc_number, $location);
    $logStmt->execute();
}

echo json_encode([
    'success'    => true,
    'message'    => 'Login successful.',
    'full_name'  => $fullName,
    'course'     => $course,
    'year_level' => $currentYearLevel,
    'user_type'  => 'student'
]);
exit;