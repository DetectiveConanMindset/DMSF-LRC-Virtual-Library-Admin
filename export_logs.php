<?php
require_once 'db.php';

/* Filters */
$filterDate   = $_GET['date']   ?? '';
$filterStatus = $_GET['status'] ?? '';
$filterCourse = $_GET['course'] ?? '';
$search       = trim($_GET['q'] ?? '');

$where  = "WHERE (l.user_type = 'student' OR l.user_type IS NULL OR l.user_type = '')";
$params = [];
$types  = '';

if ($filterDate) {
    $where .= " AND DATE(l.login_time) = ?";
    $params[] = $filterDate;
    $types .= 's';
}

if ($filterStatus) {

    if ($filterStatus === 'active') {

        $where .= " AND l.status IN ('active','Active','Online','online')
                    AND l.logout_time IS NULL";

    } elseif ($filterStatus === 'completed') {

        $where .= " AND l.status IN ('completed','Completed','Offline','offline')";

    }

}

if ($filterCourse) {

    $where .= " AND s.course = ?";
    $params[] = $filterCourse;
    $types .= 's';

}

if ($search) {

    $like = "%$search%";

    $where .= " AND (
        l.full_name LIKE ?
        OR l.pc_number LIKE ?
        OR l.student_id LIKE ?
    )";

    $params[] = $like;
    $params[] = $like;
    $params[] = $like;

    $types .= 'sss';

}

$sql = "SELECT l.*, s.course, s.year_level
        FROM logs l
        LEFT JOIN students s ON l.student_id = s.email
        $where
        ORDER BY l.login_time DESC";

$stmt = $conn->prepare($sql);

if ($types) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

/* FORCE DOWNLOAD */
header("Content-Type: application/vnd.ms-excel");
header("Content-Disposition: attachment; filename=Logs_Report.xls");

/* HTML TABLE STYLE */
echo "
<html>
<head>
<style>

table{
  border-collapse:collapse;
  width:100%;
  font-family:Arial;
}

th{
  background:#2694d9;
  color:white;
  padding:10px;
  text-align:center;
  font-size:13px;
}

td{
  border:1px solid #ccc;
  padding:8px;
  font-size:12px;
}

.title{
  font-size:18px;
  font-weight:bold;
  text-align:center;
  padding:15px;
}

.subtitle{
  text-align:center;
  font-size:12px;
  padding-bottom:10px;
}

.center{
  text-align:center;
}

</style>
</head>

<body>

<div class='title'>DMSF LRC - Usage Logs Report</div>

<div class='subtitle'>
Generated on: " . date('F d, Y h:i A') . "
</div>

<table>

<tr>
  <th>#</th>
  <th>Name</th>
  <th>Email</th>
  <th>Course</th>
  <th>Year</th>
  <th>PC No.</th>
  <th>Login Time</th>
  <th>Logout Time</th>
  <th>Duration</th>
</tr>
";

$count = 1;

while ($row = $result->fetch_assoc()) {

    $durationText = '—';

    if (!empty($row['login_time']) && !empty($row['logout_time'])) {

        $seconds = strtotime($row['logout_time']) - strtotime($row['login_time']);

        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);

        $durationText = $hours . ' hr ' . $minutes . ' min';
    }

    echo "

    <tr>

        <td class='center'>{$count}</td>

        <td>{$row['full_name']}</td>

        <td>{$row['student_id']}</td>

        <td class='center'>{$row['course']}</td>

        <td class='center'>{$row['year_level']}</td>

        <td class='center'>{$row['pc_number']}</td>

        <td class='center'>"

            . (!empty($row['login_time'])
                ? date('M d, Y h:i A', strtotime($row['login_time']))
                : '—')

        . "</td>

        <td class='center'>"

            . (!empty($row['logout_time'])
                ? date('M d, Y h:i A', strtotime($row['logout_time']))
                : '—')

        . "</td>

        <td class='center'>{$durationText}</td>

    </tr>

    ";

    $count++;
}

echo "

</table>

</body>
</html>

";
?>