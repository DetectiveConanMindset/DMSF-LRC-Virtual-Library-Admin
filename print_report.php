<?php
require_once 'db.php';

$filterType = $_GET['type'] ?? 'day';
$validTypes = ['day', 'week', 'month', 'year'];

if (!in_array($filterType, $validTypes, true)) {
    $filterType = 'day';
}

$dateVal = date('Y-m-d');
$fromVal = '';
$toVal = '';
$rangeStart = date('Y-m-d') . ' 00:00:00';
$rangeEndExclusive = date('Y-m-d H:i:s', strtotime(date('Y-m-d') . ' +1 day'));
$labelStr = date('F d, Y');

if ($filterType === 'week') {
    $fromVal = $_GET['from'] ?? date('Y-m-d', strtotime('monday this week'));
    $toVal   = $_GET['to'] ?? date('Y-m-d', strtotime('sunday this week'));

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromVal)) {
        $fromVal = date('Y-m-d', strtotime('monday this week'));
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toVal)) {
        $toVal = date('Y-m-d', strtotime('sunday this week'));
    }

    if ($fromVal > $toVal) {
        [$fromVal, $toVal] = [$toVal, $fromVal];
    }

    $rangeStart = $fromVal . ' 00:00:00';
    $rangeEndExclusive = date('Y-m-d H:i:s', strtotime($toVal . ' +1 day'));
    $labelStr = date('F d, Y', strtotime($fromVal)) . ' to ' . date('F d, Y', strtotime($toVal));

} elseif ($filterType === 'month') {
    $fromVal = $_GET['from'] ?? date('Y-m');
    $toVal   = $_GET['to'] ?? date('Y-m');

    if (!preg_match('/^\d{4}-\d{2}$/', $fromVal)) {
        $fromVal = date('Y-m');
    }

    if (!preg_match('/^\d{4}-\d{2}$/', $toVal)) {
        $toVal = date('Y-m');
    }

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

    if ($fromVal === '' || strlen($fromVal) !== 4) $fromVal = date('Y');
    if ($toVal === '' || strlen($toVal) !== 4) $toVal = date('Y');

    if ((int)$fromVal > (int)$toVal) {
        [$fromVal, $toVal] = [$toVal, $fromVal];
    }

    $rangeStart = $fromVal . '-01-01 00:00:00';
    $rangeEndExclusive = ((int)$toVal + 1) . '-01-01 00:00:00';
    $labelStr = $fromVal . ' to ' . $toVal;

} else {
    $filterType = 'day';
    $dateVal = $_GET['date'] ?? date('Y-m-d');

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateVal)) {
        $dateVal = date('Y-m-d');
    }

    $rangeStart = $dateVal . ' 00:00:00';
    $rangeEndExclusive = date('Y-m-d H:i:s', strtotime($dateVal . ' +1 day'));
    $labelStr = date('F d, Y', strtotime($dateVal));
}

$stmt = $conn->prepare("
    SELECT DISTINCT
        s.email,
        COALESCE(NULLIF(s.full_name, ''), l.full_name, s.email) AS full_name,
        COALESCE(NULLIF(s.course, ''), '—') AS course,
        COALESCE(NULLIF(s.year_level, ''), '—') AS year_level
    FROM logs l
    LEFT JOIN students s ON l.student_id = s.email
    WHERE l.login_time >= ?
      AND l.login_time < ?
      AND l.student_id IS NOT NULL
      AND l.student_id <> ''
      AND (l.user_type = 'student' OR l.user_type IS NULL OR l.user_type = '')
    ORDER BY course ASC, year_level ASC, full_name ASC
");

if (!$stmt) {
    die('SQL prepare failed: ' . htmlspecialchars($conn->error));
}

$stmt->bind_param('ss', $rangeStart, $rangeEndExclusive);
$stmt->execute();
$students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$total = count($students);

$exportUrl = 'export_report_excel.php?type=' . urlencode($filterType);

if ($filterType === 'day') {
    $exportUrl .= '&date=' . urlencode($dateVal);
} else {
    $exportUrl .= '&from=' . urlencode($fromVal) . '&to=' . urlencode($toVal);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>DMSF LRC — Print Report</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">

<style>
:root{
  --bg:#eef7fd;
  --surface:#ffffff;
  --glass:rgba(255,255,255,0.78);
  --border:rgba(38,148,217,0.16);
  --text:#1e2235;
  --muted:#6b7280;
  --primary:#2694d9;
  --primary2:#4eaee8;
  --sidebar-w:260px;
  --sidebar-collapsed:72px;
  --radius:14px;
  --shadow:0 4px 24px rgba(38,148,217,0.12);
  font-family:'Plus Jakarta Sans',Arial,sans-serif;
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html{font-size:clamp(13px,0.92vw,16px)}
body{background:var(--bg);color:var(--text);display:flex;min-height:100vh;overflow-x:hidden}

.sidebar{width:var(--sidebar-w);min-height:100vh;background:linear-gradient(160deg,#2694d9 0%,#1f7fbe 50%,#155f92 100%);display:flex;flex-direction:column;position:fixed;top:0;left:0;z-index:100;transition:width .3s cubic-bezier(.4,0,.2,1);overflow:hidden}
.sidebar.collapsed{width:var(--sidebar-collapsed)}
.sidebar-brand{padding:clamp(18px,2vw,28px) 22px 20px;display:flex;align-items:center;gap:14px;border-bottom:1px solid rgba(255,255,255,.10);white-space:nowrap}
.brand-logo-box{width:42px;height:42px;background:rgba(255,255,255,.95);border:1px solid rgba(255,255,255,.65);border-radius:12px;box-shadow:0 4px 10px rgba(0,0,0,.18);padding:3px;flex-shrink:0}
.sidebar-logo{width:100%;height:100%;object-fit:contain;display:block}
.brand-text h2{font-size:13.5px;font-weight:800;color:#fff;letter-spacing:.3px;line-height:1.2}
.brand-text span{font-size:10.5px;color:rgba(255,255,255,.65);font-weight:400}
.sidebar-toggle{position:absolute;top:28px;right:-14px;width:28px;height:28px;background:#fff;border-radius:50%;display:grid;place-items:center;cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,.18);color:var(--primary);font-size:11px;z-index:110;transition:transform .3s}
.sidebar.collapsed .sidebar-toggle{transform:rotate(180deg)}
.sidebar-nav{flex:1;padding:20px 0;display:flex;flex-direction:column;gap:3px;overflow-y:auto}
.nav-label{font-size:10px;font-weight:700;color:rgba(255,255,255,.40);letter-spacing:1.2px;padding:10px 22px 5px;text-transform:uppercase;white-space:nowrap}
.sidebar.collapsed .nav-label,.sidebar.collapsed .brand-text,.sidebar.collapsed .sidebar-footer{opacity:0;pointer-events:none}
.nav-item{display:flex;align-items:center;gap:14px;padding:11px 22px;color:rgba(255,255,255,.72);text-decoration:none;font-size:14px;font-weight:500;white-space:nowrap;position:relative;transition:background .2s,color .2s}
.nav-item .icon{width:28px;height:28px;display:grid;place-items:center;font-size:15px;flex-shrink:0}
.nav-item:hover,.nav-item.active{background:rgba(255,255,255,.18);color:#fff}
.nav-item.active::before{content:'';position:absolute;left:0;top:4px;bottom:4px;width:3px;background:#bfe8ff;border-radius:0 3px 3px 0}
.nav-item.logout{color:rgba(255,220,220,.88);margin-top:auto}
.sidebar-footer{padding:16px 22px;border-top:1px solid rgba(255,255,255,.10);white-space:nowrap}
.sidebar-footer p{font-size:11px;color:rgba(255,255,255,.45);line-height:1.6}

.main{margin-left:var(--sidebar-w);flex:1;min-width:0;min-height:100vh;transition:margin-left .3s cubic-bezier(.4,0,.2,1)}
body.collapsed .main{margin-left:var(--sidebar-collapsed)}
.topbar{background:var(--glass);backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px);border-bottom:1px solid var(--border);padding:0 clamp(16px,2.3vw,32px);min-height:66px;display:flex;align-items:center;justify-content:space-between;gap:12px;position:sticky;top:0;z-index:50}
.topbar h1{font-size:clamp(16px,1.5vw,18px);font-weight:700;color:var(--primary)}
.page-body{padding:clamp(16px,2.4vw,32px);width:100%;max-width:100%}

.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:9px 18px;border-radius:10px;font-size:13px;font-weight:700;cursor:pointer;border:none;text-decoration:none;white-space:nowrap;font-family:inherit}
.btn-primary{background:linear-gradient(135deg,var(--primary),var(--primary2));color:#fff;box-shadow:0 4px 12px rgba(38,148,217,.28)}
.btn-outline{background:#fff;color:var(--primary);border:1.5px solid rgba(38,148,217,.28)}
.filter-card{background:#fff;border-radius:var(--radius);padding:20px 24px;box-shadow:var(--shadow);border:1px solid var(--border);margin-bottom:22px}
.filter-card form{display:flex;flex-wrap:wrap;gap:14px;align-items:flex-end}
.filter-group{display:flex;flex-direction:column;gap:5px;min-width:150px}
.filter-group label{font-size:11px;font-weight:800;color:var(--muted);text-transform:uppercase;letter-spacing:.5px}
.filter-group select,.filter-group input{height:42px;padding:8px 13px;border:1.5px solid var(--border);border-radius:9px;font-family:inherit;font-size:13px;color:var(--text);outline:none;background:#fafcff}
.filter-group select:focus,.filter-group input:focus{border-color:var(--primary);box-shadow:0 0 0 3px rgba(38,148,217,.10)}
.print-actions{display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap;margin-bottom:14px}

.report-wrap{background:#fff;border:1px solid var(--border);box-shadow:var(--shadow);max-width:1050px;margin:0 auto;border-radius:16px;overflow:hidden}
.report-doc{padding:32px 34px 48px;position:relative;min-height:720px;font-family:Arial,sans-serif;color:#111}
.report-header{text-align:center;position:relative;margin-bottom:26px}
.report-logo{position:absolute;left:120px;top:0;width:72px;height:72px;object-fit:contain}
.school-name{font-size:16px;font-weight:800;margin-top:4px}
.school-address{font-size:9px;margin-top:8px;line-height:1.5}
.lrc-title{font-size:12px;font-weight:800;margin-top:36px}
.report-title{font-size:12px;font-weight:800;margin-top:24px}
.report-period{font-size:9px;margin-top:8px}
.report-table{width:100%;border-collapse:collapse;table-layout:fixed}
.report-table th,.report-table td{border:1px solid #000;padding:5px 6px;font-size:9px;text-align:center;vertical-align:middle;line-height:1.15;word-break:break-word}
.report-table th{background:#dfe8f7;font-weight:800}
.report-table tbody tr:nth-child(even) td{background:#eaf1fb}
.footer{position:absolute;bottom:18px;left:34px;right:34px;display:flex;justify-content:space-between;font-size:8px;font-style:italic}

@media (max-width:1280px){
  body:not(.collapsed) .sidebar{width:var(--sidebar-collapsed)}
  body:not(.collapsed) .main{margin-left:var(--sidebar-collapsed)}
  body:not(.collapsed) .sidebar .nav-label,
  body:not(.collapsed) .sidebar .brand-text,
  body:not(.collapsed) .sidebar .sidebar-footer{opacity:0;pointer-events:none}
}
@media (max-width:900px){
  .sidebar{width:var(--sidebar-collapsed)}
  .main,body.collapsed .main{margin-left:var(--sidebar-collapsed)}
  .sidebar .nav-label,.sidebar .brand-text,.sidebar .sidebar-footer{opacity:0;pointer-events:none}
  .sidebar-toggle{display:none}
  .topbar{align-items:flex-start;flex-direction:column;justify-content:center;padding-top:10px;padding-bottom:10px}
  .print-actions{justify-content:flex-start}
}
@media (max-width:640px){
  .sidebar{width:58px}
  .main,body.collapsed .main{margin-left:58px}
  .sidebar-brand{padding-left:8px;padding-right:8px;justify-content:center}
  .brand-logo-box{width:38px;height:38px}
  .nav-item{padding:10px 15px;justify-content:center}
  .nav-item span:not(.icon){display:none}
  .page-body{padding:14px}
  .filter-card form,.print-actions{display:grid;grid-template-columns:1fr;width:100%}
  .btn,.filter-group,.filter-group input,.filter-group select{width:100%}
  .report-wrap{overflow-x:auto}
  .report-doc{min-width:900px}
}
@media print{
  body{background:#fff;display:block}
  .sidebar,.topbar,.filter-card,.print-actions{display:none!important}
  .main{margin-left:0!important}
  .page-body{padding:0!important}
  .report-wrap{max-width:none;margin:0;border:none;box-shadow:none;border-radius:0;overflow:visible}
  .report-doc{min-height:8.5in;padding:28px 34px 48px}
  @page{size:landscape;margin:0}
}
</style>
</head>
<body>

<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="brand-logo-box">
      <img src="cropped-3D_transparentLogoDarlBlue.png" alt="DMSF Logo" class="sidebar-logo">
    </div>
    <div class="brand-text"><h2>DMSF LRC</h2><span>Virtual Library Admin</span></div>
  </div>

  <div class="sidebar-toggle" id="sidebarToggle"><i class="fa-solid fa-chevron-left"></i></div>

  <nav class="sidebar-nav">
    <span class="nav-label">Main Menu</span>
    <a href="dashboard.php" class="nav-item"><span class="icon"><i class="fa-solid fa-chart-pie"></i></span><span>Dashboard</span></a>
    <a href="users.php" class="nav-item"><span class="icon"><i class="fa-solid fa-users"></i></span><span>Users</span></a>
    <a href="logs.php" class="nav-item"><span class="icon"><i class="fa-solid fa-clock-rotate-left"></i></span><span>Usage Logs</span></a>
    <a href="computers.php" class="nav-item"><span class="icon"><i class="fa-solid fa-computer"></i></span><span>Computers</span></a>
    <a href="print_report.php" class="nav-item active"><span class="icon"><i class="fa-solid fa-print"></i></span><span>Print Report</span></a>
    <a href="logout.php" class="nav-item logout"><span class="icon"><i class="fa-solid fa-right-from-bracket"></i></span><span>Logout</span></a>
  </nav>

  <div class="sidebar-footer"><p>DMSF LRC & Virtual Library<br>PC Kiosk System © 2025</p></div>
</aside>

<div class="main" id="main">
  <div class="topbar">
    <h1><i class="fa-solid fa-print" style="font-size:16px;margin-right:8px;opacity:.7"></i>Print Report</h1>
    <div style="font-size:13px;color:var(--muted)"><?= date('l, F j, Y') ?></div>
  </div>

  <div class="page-body">
    <div class="filter-card">
      <form method="GET">
        <div class="filter-group">
          <label>Report Period</label>
          <select name="type" onchange="this.form.submit()">
            <option value="day" <?= $filterType === 'day' ? 'selected' : '' ?>>Per Day</option>
            <option value="week" <?= $filterType === 'week' ? 'selected' : '' ?>>Per Week</option>
            <option value="month" <?= $filterType === 'month' ? 'selected' : '' ?>>Per Month</option>
            <option value="year" <?= $filterType === 'year' ? 'selected' : '' ?>>Per Year</option>
          </select>
        </div>

        <?php if ($filterType === 'day'): ?>
          <div class="filter-group">
            <label>Date</label>
            <input type="date" name="date" value="<?= htmlspecialchars($dateVal) ?>">
          </div>
        <?php else: ?>
          <div class="filter-group">
            <label>From</label>
            <?php if ($filterType === 'year'): ?>
              <input type="number" name="from" min="2020" max="2099" value="<?= htmlspecialchars($fromVal) ?>">
            <?php elseif ($filterType === 'month'): ?>
              <input type="month" name="from" value="<?= htmlspecialchars($fromVal) ?>">
            <?php else: ?>
              <input type="date" name="from" value="<?= htmlspecialchars($fromVal) ?>">
            <?php endif; ?>
          </div>

          <div class="filter-group">
            <label>To</label>
            <?php if ($filterType === 'year'): ?>
              <input type="number" name="to" min="2020" max="2099" value="<?= htmlspecialchars($toVal) ?>">
            <?php elseif ($filterType === 'month'): ?>
              <input type="month" name="to" value="<?= htmlspecialchars($toVal) ?>">
            <?php else: ?>
              <input type="date" name="to" value="<?= htmlspecialchars($toVal) ?>">
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Generate</button>
      </form>
    </div>

    <div class="print-actions">
      <a href="print_report.php" class="btn btn-outline"><i class="fa-solid fa-rotate-right"></i> Reload</a>
      <a href="<?= htmlspecialchars($exportUrl) ?>" class="btn btn-outline"><i class="fa-solid fa-file-excel"></i> Save as Sheet</a>
      <button type="button" class="btn btn-primary" onclick="window.print()"><i class="fa-solid fa-print"></i> Print Report</button>
    </div>

    <div class="report-wrap" id="reportArea">
      <div class="report-doc">
        <div class="report-header">
          <img src="cropped-3D_transparentLogoDarlBlue.png" alt="DMSF Logo" class="report-logo">
          <div class="school-name">DAVAO MEDICAL SCHOOL FOUNDATION, INC.</div>
          <div class="school-address">
            Dr. A. Gahol Ave., Barangay 19-B, Bajada,<br>
            Davao City, Philippines
          </div>
          <div class="lrc-title">LEARNING RESOURCE CENTER</div>
          <div class="report-title">User Report</div>
          <div class="report-period">Coverage Period: <?= htmlspecialchars($labelStr) ?></div>
        </div>

        <table class="report-table">
          <thead>
            <tr>
              <th style="width:8%">No.</th>
              <th style="width:46%">Full Name</th>
              <th style="width:26%">Course</th>
              <th style="width:20%">Year Level</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($students)): ?>
              <tr><td colspan="4">No user records found.</td></tr>
            <?php else: ?>
              <?php foreach ($students as $i => $s): ?>
              <tr>
                <td><?= $i + 1 ?></td>
                <td><?= htmlspecialchars($s['full_name'] ?? '—') ?></td>
                <td><?= htmlspecialchars($s['course'] ?? '—') ?></td>
                <td><?= htmlspecialchars($s['year_level'] ?? '—') ?></td>
              </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>

        <div class="footer">
          <div>Total Records: <?= $total ?></div>
          <div>Printed on: <?= date('M d, Y') ?></div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
const sidebar = document.getElementById('sidebar');
const body = document.body;
const sidebarToggle = document.getElementById('sidebarToggle');

function autoAdjustLayout() {
  if (window.innerWidth <= 1280) {
    sidebar.classList.add('collapsed');
    body.classList.add('collapsed');
  } else {
    sidebar.classList.remove('collapsed');
    body.classList.remove('collapsed');
  }
}

window.addEventListener('load', autoAdjustLayout);
window.addEventListener('resize', autoAdjustLayout);

sidebarToggle.addEventListener('click', () => {
  sidebar.classList.toggle('collapsed');
  body.classList.toggle('collapsed');
});
</script>

</body>
</html>
