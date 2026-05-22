<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'rfid_api.php';

$result = null;
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rfid = trim($_POST['rfid_tag'] ?? '');

    $result = fetchStudentByRfid($rfid);

    if (!empty($result['success'])) {
        $msg = "✅ Student Found!";
    } else {
        $msg = "❌ " . ($result['message'] ?? 'Error occurred');
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>RFID Test</title>
</head>
<body style="font-family: Arial; padding: 30px;">

<h2>RFID Test Page</h2>

<form method="POST">
    <input
        type="text"
        name="rfid_tag"
        placeholder="Scan RFID here"
        required
        value="<?= htmlspecialchars($_POST['rfid_tag'] ?? '') ?>"
        style="padding:10px;width:260px;"
    >
    <button type="submit" style="padding:10px;">Scan</button>
</form>

<br>

<?php if ($msg): ?>
    <p><strong><?= htmlspecialchars($msg) ?></strong></p>
<?php endif; ?>

<?php if ($result && !empty($result['success'])): ?>
    <hr>
    <h3>Student Info:</h3>
    <p><strong>Name:</strong> <?= htmlspecialchars($result['data']['student_fullname'] ?? '') ?></p>
    <p><strong>Course:</strong> <?= htmlspecialchars($result['data']['student_course'] ?? '') ?></p>
    <p><strong>Year:</strong> <?= htmlspecialchars($result['data']['student_year_level'] ?? '') ?></p>
    <p><strong>Section:</strong> <?= htmlspecialchars($result['data']['student_section'] ?? '') ?></p>
<?php endif; ?>

<?php if ($result && empty($result['success'])): ?>
    <hr>
    <h3>Debug Output:</h3>
    <pre style="background:#f5f5f5;padding:12px;border:1px solid #ccc;white-space:pre-wrap;word-wrap:break-word;"><?= htmlspecialchars(print_r($result, true)) ?></pre>
<?php endif; ?>

</body>
</html>