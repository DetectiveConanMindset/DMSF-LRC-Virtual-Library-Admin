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

$email = trim($_POST['email'] ?? '');
$year_level = trim($_POST['new_year_level'] ?? ($_POST['year_level'] ?? ''));

$allowedYearLevels = [
    '1st Year',
    '2nd Year',
    '3rd Year',
    '4th Year',
    '5th Year',
    '6th Year'
];

if ($email === '' || $year_level === '') {
    echo json_encode([
        'success' => false,
        'message' => 'Email and year level are required.'
    ]);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid email address.'
    ]);
    exit;
}

if (!in_array($year_level, $allowedYearLevels, true)) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid year level selected.'
    ]);
    exit;
}

$check = $conn->prepare("SELECT id, full_name FROM students WHERE email = ? LIMIT 1");
if (!$check) {
    echo json_encode([
        'success' => false,
        'message' => 'Prepare failed: ' . $conn->error
    ]);
    exit;
}

$check->bind_param("s", $email);
$check->execute();
$result = $check->get_result();
$student = $result->fetch_assoc();
$check->close();

if (!$student) {
    echo json_encode([
        'success' => false,
        'message' => 'Student not found.'
    ]);
    exit;
}

$stmt = $conn->prepare("UPDATE students SET year_level = ?, needs_year_update = 0 WHERE email = ?");
if (!$stmt) {
    echo json_encode([
        'success' => false,
        'message' => 'Prepare failed: ' . $conn->error
    ]);
    exit;
}

$stmt->bind_param("ss", $year_level, $email);

if ($stmt->execute()) {
    echo json_encode([
        'success' => true,
        'message' => 'Year level saved successfully.',
        'email' => $email,
        'full_name' => $student['full_name'],
        'year_level' => $year_level
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to save year level.'
    ]);
}

$stmt->close();
$conn->close();