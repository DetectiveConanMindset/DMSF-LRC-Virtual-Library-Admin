<?php
require_once 'db.php';

$filterType = $_GET['type'] ?? 'day';

if ($filterType === 'week') {
    $fromVal = $_GET['from'] ?? date('Y-m-d', strtotime('monday this week'));
    $toVal   = $_GET['to'] ?? date('Y-m-d', strtotime('sunday this week'));

    if ($fromVal > $toVal) {
        [$fromVal, $toVal] = [$toVal, $fromVal];
    }

    $rangeStart = $fromVal . ' 00:00:00';
    $rangeEndExclusive = date('Y-m-d H:i:s', strtotime($toVal . ' +1 day'));
    $labelStr = date('F d, Y', strtotime($fromVal)) . ' to ' . date('F d, Y', strtotime($toVal));

} elseif ($filterType === 'month') {
    $fromVal = $_GET['from'] ?? date('Y-m');
    $toVal   = $_GET['to'] ?? date('Y-m');

    if ($fromVal > $toVal) {
        [$fromVal, $toVal] = [$toVal, $fromVal];
    }

    $rangeStart = $fromVal . '-01 00:00:00';
    $rangeEndExclusive = date('Y-m-d H:i:s', strtotime($toVal . '-01 +1 month'));
    $labelStr = date('F Y', strtotime($fromVal . '-01')) . ' to ' . date('F Y', strtotime($toVal . '-01'));

} elseif ($filterType === 'year') {
    $fromVal = $_GET['from'] ?? date('Y');
    $toVal   = $_GET['to'] ?? date('Y');

    $fromVal = preg_replace('/[^0-9]/', '', $fromVal);
    $toVal   = preg_replace('/[^0-9]/', '', $toVal);

    if ($fromVal === '') $fromVal = date('Y');
    if ($toVal === '') $toVal = date('Y');

    if ((int)$fromVal > (int)$toVal) {
        [$fromVal, $toVal] = [$toVal, $fromVal];
    }

    $rangeStart = $fromVal . '-01-01 00:00:00';
    $rangeEndExclusive = ((int)$toVal + 1) . '-01-01 00:00:00';
    $labelStr = $fromVal . ' to ' . $toVal;

} else {
    $filterType = 'day';
    $dateVal = $_GET['date'] ?? date('Y-m-d');

    $rangeStart = $dateVal . ' 00:00:00';
    $rangeEndExclusive = date('Y-m-d H:i:s', strtotime($dateVal . ' +1 day'));
    $labelStr = date('F d, Y', strtotime($dateVal));
}

$stmt = $conn->prepare("
    SELECT DISTINCT
        s.full_name,
        s.course,
        s.year_level
    FROM logs l
    LEFT JOIN students s ON l.student_id = s.email
    WHERE l.login_time >= ?
      AND l.login_time < ?
      AND l.student_id IS NOT NULL
      AND l.student_id <> ''
      AND s.email IS NOT NULL
      AND s.email <> ''
    ORDER BY s.course ASC, s.year_level ASC, s.full_name ASC
");

$stmt->bind_param('ss', $rangeStart, $rangeEndExclusive);
$stmt->execute();
$result = $stmt->get_result();

$filename = "DMSF_LRC_User_Report_" . date("Y-m-d") . ".xls";

header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

echo "\xEF\xBB\xBF";
?>

<table border="1">
    <thead>
        <tr>
            <th colspan="4">DAVAO MEDICAL SCHOOL FOUNDATION, INC.</th>
        </tr>
        <tr>
            <th colspan="4">LEARNING RESOURCE CENTER</th>
        </tr>
        <tr>
            <th colspan="4">USER REPORT</th>
        </tr>
        <tr>
            <th colspan="4">Coverage Period: <?= htmlspecialchars($labelStr) ?></th>
        </tr>
        <tr>
            <th colspan="4">Generated: <?= date("F d, Y h:i A") ?></th>
        </tr>
        <tr>
            <th>No.</th>
            <th>Full Name</th>
            <th>Course</th>
            <th>Year Level</th>
        </tr>
    </thead>

    <tbody>
        <?php if ($result && $result->num_rows > 0): ?>
            <?php $i = 1; ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <tr>
                    <td><?= $i++ ?></td>
                    <td><?= htmlspecialchars($row['full_name'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($row['course'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($row['year_level'] ?? '-') ?></td>
                </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr>
                <td colspan="4">No records found.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>