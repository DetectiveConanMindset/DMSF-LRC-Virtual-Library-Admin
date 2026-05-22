<?php
require_once 'db.php';

/*
|--------------------------------------------------------------------------
| HEARTBEAT CONNECTIVITY CLEANUP
|--------------------------------------------------------------------------
| Any student session that has no heartbeat for 15 seconds is considered stale.
| This prevents old sessions from staying Active when the VB app/PC disconnects.
*/
$conn->query("
    UPDATE logs
    SET
        status = 'Offline',
        logout_time = IFNULL(logout_time, last_seen),
        logout_reason = IFNULL(logout_reason, 'Auto cleared: no heartbeat')
    WHERE logout_time IS NULL
      AND (status IN ('active','Active','Online','online') OR status IS NULL OR status = '')
      AND last_seen IS NOT NULL
      AND last_seen < (NOW() - INTERVAL 15 SECOND)
");

$conn->query("
    UPDATE computers
    SET status = 'Offline'
    WHERE last_seen IS NULL
       OR last_seen < (NOW() - INTERVAL 15 SECOND)
");

$msg = '';
$msgType = '';

// ── Delete Log Action ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'force_clear_session') {
        $studentId = trim($_POST['student_id'] ?? '');

        if ($studentId !== '') {
            /*
             * Get the PC number before clearing the log so the related computer
             * can also be marked Offline.
             */
            $pcNumberToClear = '';

            $findPcStmt = $conn->prepare("
                SELECT pc_number
                FROM logs
                WHERE student_id = ?
                  AND logout_time IS NULL
                ORDER BY login_time DESC
                LIMIT 1
            ");

            if ($findPcStmt) {
                $findPcStmt->bind_param('s', $studentId);
                $findPcStmt->execute();
                $pcResult = $findPcStmt->get_result();

                if ($pcRow = $pcResult->fetch_assoc()) {
                    $pcNumberToClear = trim((string)($pcRow['pc_number'] ?? ''));
                }
            }

            $clearStmt = $conn->prepare("
                UPDATE logs
                SET
                    logout_time = NOW(),
                    status = 'Offline',
                    logout_reason = 'Force cleared by admin'
                WHERE student_id = ?
                AND logout_time IS NULL
            ");

            if ($clearStmt) {
                $clearStmt->bind_param('s', $studentId);

                if ($clearStmt->execute()) {
                    if ($pcNumberToClear !== '') {
                        $pcStmt = $conn->prepare("
                            UPDATE computers
                            SET status = 'Offline',
                                last_seen = NOW()
                            WHERE pc_number = ?
                        ");

                        if ($pcStmt) {
                            $pcStmt->bind_param('s', $pcNumberToClear);
                            $pcStmt->execute();
                        }
                    }

                    $msg = "Active session cleared successfully. User can now login again.";
                    $msgType = "success";
                } else {
                    $msg = "Failed to clear active session.";
                    $msgType = "error";
                }
            } else {
                $msg = "Force clear prepare failed: " . $conn->error;
                $msgType = "error";
            }
        } else {
            $msg = "Invalid student selected.";
            $msgType = "error";
        }
    }

    if ($action === 'delete_log') {
        $logId = (int)($_POST['log_id'] ?? 0);

        if ($logId > 0) {
            $deleteStmt = $conn->prepare("DELETE FROM logs WHERE id = ? LIMIT 1");

            if ($deleteStmt) {
                $deleteStmt->bind_param('i', $logId);

                if ($deleteStmt->execute()) {
                    $msg = "Log deleted successfully.";
                    $msgType = "success";
                } else {
                    $msg = "Failed to delete log.";
                    $msgType = "error";
                }
            } else {
                $msg = "Delete prepare failed: " . $conn->error;
                $msgType = "error";
            }
        } else {
            $msg = "Invalid log selected.";
            $msgType = "error";
        }
    }
}

// ── Filters ───────────────────────────────────────────────────────────────────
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
        $where .= " AND l.status IN ('active', 'Active', 'Online', 'online')
                    AND l.logout_time IS NULL
                    AND l.last_seen >= (NOW() - INTERVAL 15 SECOND)";
    } elseif ($filterStatus === 'completed') {
        $where .= " AND l.status IN ('completed', 'Completed', 'Offline', 'offline')";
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

/* Pagination */
$limit = 50;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

/* Count total filtered rows */
$countSql = "SELECT COUNT(*) AS total
             FROM logs l
             LEFT JOIN students s ON l.student_id = s.email
             $where";

$countStmt = $conn->prepare($countSql);
if (!$countStmt) {
    die("Count SQL prepare failed: " . $conn->error);
}

if ($types) {
    $countStmt->bind_param($types, ...$params);
}

$countStmt->execute();
$countResult = $countStmt->get_result();
$countRow = $countResult ? $countResult->fetch_assoc() : ['total' => 0];

$totalRows = (int)($countRow['total'] ?? 0);
$totalPages = max(1, (int)ceil($totalRows / $limit));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

/* Main query */
$sql = "SELECT l.*, s.course, s.year_level
        FROM logs l
        LEFT JOIN students s ON l.student_id = s.email
        $where
        ORDER BY l.login_time DESC
        LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("SQL prepare failed: " . $conn->error);
}

$paramsWithPagination = $params;
$paramsWithPagination[] = $limit;
$paramsWithPagination[] = $offset;

$typesWithPagination = $types . 'ii';
$stmt->bind_param($typesWithPagination, ...$paramsWithPagination);

$stmt->execute();
$logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ── Dropdown options ──────────────────────────────────────────────────────────
$coursesRes = $conn->query("
    SELECT DISTINCT course
    FROM students
    WHERE course IS NOT NULL
      AND course <> ''

    UNION

    SELECT 'Medicine'
    UNION
    SELECT 'APMed'
    UNION
    SELECT 'Guest'
    UNION
    SELECT 'Graduate School'

    ORDER BY course ASC
");
$courses = $coursesRes ? $coursesRes->fetch_all(MYSQLI_ASSOC) : [];

// ── Summary counts ────────────────────────────────────────────────────────────
$activeTodayRes = $conn->query("
    SELECT COUNT(*) c
    FROM logs
    WHERE (user_type = 'student' OR user_type IS NULL OR user_type = '')
    AND status IN ('active','Active','Online','online')
    AND logout_time IS NULL
    AND last_seen >= (NOW() - INTERVAL 15 SECOND)
    AND DATE(login_time)=CURDATE()
");
$activeToday = $activeTodayRes ? (int)$activeTodayRes->fetch_assoc()['c'] : 0;

function getDisplayStatus(string $status): array {
    $normalized = strtolower(trim($status));

    if (in_array($normalized, ['active', 'online'])) {
        return [
            'text' => 'Active',
            'class' => 'badge-active',
            'icon' => 'fa-solid fa-circle'
        ];
    }

    return [
        'text' => 'Completed',
        'class' => 'badge-done',
        'icon' => 'fa-solid fa-check'
    ];
}

function formatDuration($durationValue): string {
    if ($durationValue === null || $durationValue === '' || $durationValue === '0') {
        return '—';
    }

    $durationValue = trim((string)$durationValue);

    if (preg_match('/^(\d{1,2}):(\d{2}):(\d{2})$/', $durationValue, $matches)) {
        $hours = (int)$matches[1];
        $minutes = (int)$matches[2];
        $seconds = (int)$matches[3];

        $parts = [];

        if ($hours > 0) {
            $parts[] = $hours . ' hr';
        }

        if ($minutes > 0) {
            $parts[] = $minutes . ' min';
        }

        if ($seconds > 0 && $hours === 0) {
            $parts[] = $seconds . ' sec';
        }

        return !empty($parts) ? implode(' ', $parts) : '0 sec';
    }

    if (is_numeric($durationValue)) {
        $minutes = (float)$durationValue;
        $totalSeconds = (int)round($minutes * 60);

        if ($totalSeconds < 60) {
            return $totalSeconds . ' sec';
        }

        if ($totalSeconds < 3600) {
            $mins = floor($totalSeconds / 60);
            return $mins . ' min';
        }

        $hours = floor($totalSeconds / 3600);
        $mins  = floor(($totalSeconds % 3600) / 60);

        return $mins > 0 ? $hours . ' hr ' . $mins . ' min' : $hours . ' hr';
    }

    return htmlspecialchars($durationValue);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>DMSF LRC Admin — Usage Logs</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<style>
:root{
  --bg:#eef7fd;
  --surface:#fff;
  --glass:rgba(255,255,255,0.78);
  --border:rgba(38,148,217,0.16);
  --primary:#2694d9;
  --primary2:#4eaee8;
  --accent:#7ac9f3;
  --text:#1e2235;
  --muted:#6b7280;
  --sidebar-w:260px;
  --sidebar-collapsed:72px;
  --radius:14px;
  --shadow:0 4px 24px rgba(38,148,217,0.12);
  font-family:'Plus Jakarta Sans',sans-serif
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{background:var(--bg);color:var(--text);display:flex;min-height:100vh;overflow-x:hidden}

.sidebar{
  width:var(--sidebar-w);
  min-height:100vh;
  background:linear-gradient(160deg,#2694d9 0%,#1f7fbe 50%,#155f92 100%);
  display:flex;
  flex-direction:column;
  position:fixed;
  top:0;
  left:0;
  z-index:100;
  transition:width .3s cubic-bezier(.4,0,.2,1);
  overflow:hidden
}
.sidebar.collapsed{width:var(--sidebar-collapsed)}
.sidebar-brand{padding:28px 22px 20px;display:flex;align-items:center;gap:14px;border-bottom:1px solid rgba(255,255,255,.10);white-space:nowrap}
.brand-icon{width:38px;height:38px;background:rgba(255,255,255,.18);border-radius:10px;display:grid;place-items:center;font-size:18px;color:#fff;flex-shrink:0}
.brand-icon.brand-logo-box{
  width:42px;
  height:42px;
  background:rgba(255,255,255,0.95);
  border:1px solid rgba(255,255,255,0.65);
  border-radius:12px;
  box-shadow:0 4px 10px rgba(0,0,0,0.18);
  padding:3px;
}
.sidebar-logo{width:100%;height:100%;object-fit:contain;display:block}
.brand-text h2{font-size:13.5px;font-weight:800;color:#fff;letter-spacing:.3px;line-height:1.2}
.brand-text span{font-size:10.5px;color:rgba(255,255,255,.65);font-weight:400}
.sidebar-toggle{position:absolute;top:28px;right:-14px;width:28px;height:28px;background:#fff;border-radius:50%;display:grid;place-items:center;cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,.18);color:var(--primary);font-size:11px;transition:transform .3s;z-index:10}
.sidebar.collapsed .sidebar-toggle{transform:rotate(180deg)}
.sidebar-nav{flex:1;padding:20px 0;display:flex;flex-direction:column;gap:3px;overflow:hidden}
.nav-label{font-size:10px;font-weight:700;color:rgba(255,255,255,.40);letter-spacing:1.2px;padding:10px 22px 5px;white-space:nowrap;text-transform:uppercase}
.sidebar.collapsed .nav-label{opacity:0}
.nav-item{display:flex;align-items:center;gap:14px;padding:11px 22px;color:rgba(255,255,255,.72);text-decoration:none;font-size:14px;font-weight:500;transition:background .2s,color .2s;white-space:nowrap;position:relative}
.nav-item .icon{width:28px;height:28px;display:grid;place-items:center;font-size:15px;flex-shrink:0}
.nav-item:hover{background:rgba(255,255,255,.12);color:#fff}
.nav-item.active{background:rgba(255,255,255,.18);color:#fff}
.nav-item.active::before{content:'';position:absolute;left:0;top:4px;bottom:4px;width:3px;background:#bfe8ff;border-radius:0 3px 3px 0}
.nav-item.logout{color:rgba(255,220,220,.88);margin-top:auto}
.nav-item.logout:hover{color:#fff;background:rgba(255,255,255,.10)}
.sidebar-footer{padding:16px 22px;border-top:1px solid rgba(255,255,255,.10);white-space:nowrap}
.sidebar-footer p{font-size:11px;color:rgba(255,255,255,.45);line-height:1.6}

.main{margin-left:var(--sidebar-w);flex:1;transition:margin-left .3s cubic-bezier(.4,0,.2,1);min-height:100vh}
body.collapsed .main{margin-left:var(--sidebar-collapsed)}
.topbar{background:var(--glass);backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px);border-bottom:1px solid var(--border);padding:0 32px;height:66px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:50}
.topbar h1{font-size:18px;font-weight:700;background:linear-gradient(90deg,var(--primary),var(--primary2));-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.topbar-right{display:flex;align-items:center;gap:10px}
.chip{display:inline-flex;align-items:center;gap:6px;border-radius:30px;padding:5px 13px;font-size:12.5px;font-weight:600}
.chip-blue{background:linear-gradient(135deg,#e9f6fe,#f5fbff);border:1px solid rgba(38,148,217,.20);color:var(--primary)}
.chip-green{background:#ecf8fe;border:1px solid #9adcf9;color:#0f5f8f}
.chip-amber{background:#f5fbff;border:1px solid #b6e2f8;color:#0f6ea6}
.dot{width:7px;height:7px;border-radius:50%;background:currentColor;animation:pulse 2s infinite}
@keyframes pulse{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.5;transform:scale(1.3)}}
.page-body{padding:32px}

.alert{padding:13px 18px;border-radius:12px;font-size:13.5px;font-weight:700;margin-bottom:22px;display:flex;align-items:center;gap:10px}
.alert.success{background:#ecfdf5;color:#15803d;border:1px solid #86efac}
.alert.error{background:#fef2f2;color:#991b1b;border:1px solid #fca5a5}

.filter-bar{background:var(--surface);border-radius:var(--radius);padding:18px 22px;box-shadow:var(--shadow);border:1px solid var(--border);margin-bottom:22px}
.filter-bar form{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end}
.filter-group{display:flex;flex-direction:column;gap:5px}
.filter-group label{font-size:11px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.5px}
.filter-group input,.filter-group select{padding:8px 12px;border:1.5px solid var(--border);border-radius:9px;font-family:inherit;font-size:13px;color:var(--text);outline:none;background:#fafcff;transition:border .2s}
.filter-group input:focus,.filter-group select:focus{border-color:var(--primary);box-shadow:0 0 0 3px rgba(38,148,217,.10)}
.filter-group.grow{flex:1;min-width:180px}
.btn{display:inline-flex;align-items:center;gap:7px;padding:9px 18px;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;border:none;transition:all .2s;font-family:inherit;text-decoration:none;white-space:nowrap}
.btn-primary{background:linear-gradient(135deg,var(--primary),var(--primary2));color:#fff;box-shadow:0 4px 12px rgba(38,148,217,.28)}
.btn-primary:hover{transform:translateY(-1px)}
.btn-outline{background:#fff;color:var(--primary);border:1.5px solid rgba(38,148,217,.28)}
.btn-outline:hover{background:#eef8ff}

.card{background:var(--surface);border-radius:var(--radius);box-shadow:var(--shadow);border:1px solid var(--border);overflow:hidden}
.card-head{padding:16px 22px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;background:linear-gradient(135deg,#f5fbff,#eef8ff)}
.card-head h3{font-size:15px;font-weight:700}
.card-head small{font-size:12.5px;color:var(--muted)}

.table-wrap{width:100%;overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:1080px}
thead tr{background:linear-gradient(135deg,#e9f6fe,#f5fbff)}
thead th{padding:11px 14px;font-size:11px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.7px;text-align:left;white-space:nowrap}
tbody tr{border-bottom:1px solid #edf5fb;transition:background .15s}
tbody tr:nth-child(even){background:#fbfdff}
tbody tr:hover{background:#eef8ff}
tbody tr:last-child{border-bottom:none}
tbody td{padding:12px 14px;font-size:13px;color:var(--text);vertical-align:middle}
.empty-row td{text-align:center;padding:50px;color:var(--muted);font-size:14px}

.badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:11.5px;font-weight:600}
.badge-active{background:#ecf8fe;color:#0f5f8f;border:1px solid #9adcf9}
.badge-done{background:#f1f5f9;color:#475569;border:1px solid #cbd5e1}
.badge-blue{background:#e9f6fe;color:#2694d9}
.badge-purple{background:#eef8ff;color:#1f7fbe}
.badge-student{background:#e9f6fe;color:#0f6ea6;border:1px solid #b6e2f8}
.badge-pc{background:#f5fbff;color:#0f6ea6;border:1px solid #b6e2f8}
.time-cell{font-size:12px;color:var(--muted);line-height:1.5}
.time-cell strong{font-size:13px;color:var(--text);font-weight:600}
.dur-badge{background:linear-gradient(135deg,var(--primary),var(--accent));color:#fff;border-radius:20px;padding:2px 10px;font-size:11.5px;font-weight:700}
.delete-btn{display:inline-flex;align-items:center;gap:6px;padding:7px 11px;border:none;border-radius:9px;background:#fee2e2;color:#b91c1c;font-size:12px;font-weight:700;cursor:pointer;font-family:inherit}
.delete-btn:hover{background:#fecaca}
.delete-form{display:inline}

.pagination{
  padding:18px 20px;
  display:flex;
  justify-content:center;
  gap:8px;
  flex-wrap:wrap;
  border-top:1px solid #edf5fb;
}
.pagination a,
.pagination span{
  min-width:40px;
  height:38px;
  padding:0 13px;
  border-radius:10px;
  text-decoration:none;
  font-size:13px;
  font-weight:800;
  display:inline-flex;
  align-items:center;
  justify-content:center;
}
.pagination a{
  background:#fff;
  color:var(--primary);
  border:1.5px solid rgba(38,148,217,.28);
}
.pagination a:hover{
  background:#eef8ff;
}
.pagination .active-page{
  background:linear-gradient(135deg,var(--primary),var(--primary2));
  color:#fff;
  box-shadow:0 4px 12px rgba(38,148,217,.28);
}
.pagination .disabled-page{
  background:#f3f4f6;
  color:#9ca3af;
  border:1px solid #e5e7eb;
}
.pagination-info{
  padding:0 20px 18px;
  text-align:center;
  color:var(--muted);
  font-size:12px;
}

</style>
</head>
<body>

<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="brand-icon brand-logo-box">
      <img src="cropped-3D_transparentLogoDarlBlue.png" alt="DMSF Logo" class="sidebar-logo">
    </div>
    <div class="brand-text"><h2>DMSF LRC</h2><span>Virtual Library Admin</span></div>
  </div>
  <div class="sidebar-toggle" id="sidebarToggle"><i class="fa-solid fa-chevron-left"></i></div>
  <nav class="sidebar-nav">
    <span class="nav-label">Main Menu</span>
    <a href="dashboard.php" class="nav-item"><span class="icon"><i class="fa-solid fa-chart-pie"></i></span><span>Dashboard</span></a>
    <a href="users.php" class="nav-item"><span class="icon"><i class="fa-solid fa-users"></i></span><span>Users</span></a>
    <a href="logs.php" class="nav-item active"><span class="icon"><i class="fa-solid fa-clock-rotate-left"></i></span><span>Usage Logs</span></a>
    <a href="computers.php" class="nav-item"><span class="icon"><i class="fa-solid fa-computer"></i></span><span>Computers</span></a>
    <a href="print_report.php" class="nav-item"><span class="icon"><i class="fa-solid fa-print"></i></span><span>Print Report</span></a>
    <a href="logout.php" class="nav-item logout"><span class="icon"><i class="fa-solid fa-right-from-bracket"></i></span><span>Logout</span></a>
  </nav>
  <div class="sidebar-footer"><p>DMSF LRC & Virtual Library<br>PC Kiosk System © 2025</p></div>
</aside>

<div class="main" id="main">
  <div class="topbar">
    <h1><i class="fa-solid fa-clock-rotate-left" style="font-size:16px;margin-right:8px;opacity:.7"></i>Usage Logs</h1>
    <div class="topbar-right">
      <div style="font-size:13px;color:var(--muted)">
        <?= date('l, F j, Y') ?>
      </div>
    </div>
  </div>

  <div class="page-body">

    <?php if ($msg): ?>
      <div class="alert <?= htmlspecialchars($msgType) ?>">
        <i class="fa-solid <?= $msgType === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
        <?= htmlspecialchars($msg) ?>
      </div>
    <?php endif; ?>

    <div class="filter-bar">
      <form method="GET">
        <div class="filter-group">
          <label>Date</label>
          <input type="date" name="date" value="<?= htmlspecialchars($filterDate) ?>">
        </div>

        <div class="filter-group">
          <label>Course</label>
          <select name="course">
            <option value="">All Courses</option>
            <?php foreach ($courses as $co): ?>
            <option value="<?= htmlspecialchars($co['course']) ?>" <?= $filterCourse===$co['course']?'selected':'' ?>>
              <?= htmlspecialchars($co['course']) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="filter-group">
          <label>Status</label>
          <select name="status">
            <option value="">All Status</option>
            <option value="active" <?= $filterStatus==='active'?'selected':'' ?>>Active</option>
            <option value="completed" <?= $filterStatus==='completed'?'selected':'' ?>>Completed</option>
          </select>
        </div>

        <div class="filter-group grow">
          <label>Search</label>
          <input type="text" name="q" placeholder="Name, email, or PC number…" value="<?= htmlspecialchars($search) ?>">
        </div>

        <div style="display:flex;gap:8px;align-self:flex-end">
          <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Search</button>
          <a href="logs.php" class="btn btn-outline"><i class="fa-solid fa-rotate-left"></i> Reload</a>
        </div>
      </form>
    </div>

    <div class="card">
      <div class="card-head">

  <h3>
    All Student Usage Logs
    <span style="font-weight:400;font-size:13px;color:var(--muted)">
      (latest first)
    </span>
  </h3>

  <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">

    <small>
      <?= $totalRows ?> record<?= $totalRows!==1?'s':'' ?> found
    </small>

    <!-- DOWNLOAD EXCEL BUTTON -->
    <a href="export_logs.php?date=<?= urlencode($filterDate) ?>&status=<?= urlencode($filterStatus) ?>&course=<?= urlencode($filterCourse) ?>&q=<?= urlencode($search) ?>"
       class="btn btn-primary">

       <i class="fa-solid fa-file-excel"></i>
       Download Excel

    </a>

  </div>

</div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Name / Email</th>
              <th>Course / Year</th>
              <th>PC No.</th>
              <th>Login Time</th>
              <th>Logout Time</th>
              <th>Duration</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($logs)): ?>
            <tr class="empty-row">
              <td colspan="9">
                <i class="fa-solid fa-magnifying-glass" style="font-size:28px;display:block;margin-bottom:10px;opacity:.25"></i>
                No student logs found matching your filters.
              </td>
            </tr>
            <?php else: foreach ($logs as $i => $log):
              $displayStatus = getDisplayStatus($log['status'] ?? '');
              $loginFmt  = !empty($log['login_time']) ? date('M d, Y g:i A', strtotime($log['login_time'])) : '—';
              $logoutFmt = !empty($log['logout_time']) ? date('M d, Y g:i A', strtotime($log['logout_time'])) : '—';
            ?>
            <tr>
              <td style="color:var(--muted);font-size:12px;font-weight:600"><?= $offset + $i + 1 ?></td>

              <td>
                <div style="font-weight:700"><?= htmlspecialchars($log['full_name'] ?: 'Unknown') ?></div>
                <div style="font-size:11.5px;color:var(--muted)"><?= htmlspecialchars($log['student_id'] ?: '—') ?></div>
              </td>

              <td>
                <?php if (!empty($log['course'])): ?>
                  <span class="badge badge-blue"><?= htmlspecialchars($log['course']) ?></span><br>
                  <span class="badge badge-purple" style="margin-top:4px"><?= htmlspecialchars($log['year_level'] ?? '') ?></span>
                <?php else: ?>
                  <span style="color:var(--muted);font-size:12px">N/A</span>
                <?php endif; ?>
              </td>

              <td>
                <span class="badge badge-pc">
                  <i class="fa-solid fa-desktop" style="margin-right:4px"></i><?= htmlspecialchars($log['pc_number'] ?? '—') ?>
                </span>
              </td>

              <td class="time-cell"><strong><?= $loginFmt ?></strong></td>
              <td class="time-cell"><?= $logoutFmt ?></td>

              <td>
                <?php if (!empty($log['duration'])): ?>
                  <span class="dur-badge"><?= formatDuration($log['duration']) ?></span>
                <?php else: ?>
                  <span style="color:var(--muted);font-size:12px">—</span>
                <?php endif; ?>
              </td>

              <td>
                <span class="badge <?= $displayStatus['class'] ?>">
                  <i class="<?= $displayStatus['icon'] ?>" style="<?= $displayStatus['text']==='Active' ? 'font-size:7px;margin-right:5px' : 'margin-right:4px' ?>"></i>
                  <?= $displayStatus['text'] ?>
                </span>
              </td>

              <td>
                <?php if (strtolower($displayStatus['text']) === 'active'): ?>
                  <form method="POST" class="delete-form" style="display:block;margin-bottom:6px" onsubmit="return confirm('Force clear this active session? This will set the user as Offline and allow login again.');">
                    <input type="hidden" name="action" value="force_clear_session">
                    <input type="hidden" name="student_id" value="<?= htmlspecialchars($log['student_id'] ?? '') ?>">
                    <button type="submit" class="delete-btn" style="background:#fff7ed;color:#c2410c">
                      <i class="fa-solid fa-power-off"></i>
                      Force Clear
                    </button>
                  </form>
                <?php endif; ?>

                <form method="POST" class="delete-form" onsubmit="return confirm('Delete this log record?');">
                  <input type="hidden" name="action" value="delete_log">
                  <input type="hidden" name="log_id" value="<?= (int)($log['id'] ?? 0) ?>">
                  <button type="submit" class="delete-btn">
                    <i class="fa-solid fa-trash"></i>
                    Delete
                  </button>
                </form>
              </td>
            </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>

      <?php if ($totalRows > 0): ?>
        <div class="pagination">
          <?php if ($page > 1): ?>
            <a href="?page=<?= $page - 1 ?>&date=<?= urlencode($filterDate) ?>&status=<?= urlencode($filterStatus) ?>&course=<?= urlencode($filterCourse) ?>&q=<?= urlencode($search) ?>">
              Prev
            </a>
          <?php else: ?>
            <span class="disabled-page">Prev</span>
          <?php endif; ?>

          <?php
            $startPage = max(1, $page - 2);
            $endPage = min($totalPages, $page + 2);

            if ($startPage > 1) {
                echo '<a href="?page=1&date=' . urlencode($filterDate) . '&status=' . urlencode($filterStatus) . '&course=' . urlencode($filterCourse) . '&q=' . urlencode($search) . '">1</a>';

                if ($startPage > 2) {
                    echo '<span class="disabled-page">...</span>';
                }
            }

            for ($p = $startPage; $p <= $endPage; $p++):
          ?>
              <?php if ($p == $page): ?>
                <span class="active-page"><?= $p ?></span>
              <?php else: ?>
                <a href="?page=<?= $p ?>&date=<?= urlencode($filterDate) ?>&status=<?= urlencode($filterStatus) ?>&course=<?= urlencode($filterCourse) ?>&q=<?= urlencode($search) ?>">
                  <?= $p ?>
                </a>
              <?php endif; ?>
          <?php endfor; ?>

          <?php
            if ($endPage < $totalPages) {
                if ($endPage < $totalPages - 1) {
                    echo '<span class="disabled-page">...</span>';
                }

                echo '<a href="?page=' . $totalPages . '&date=' . urlencode($filterDate) . '&status=' . urlencode($filterStatus) . '&course=' . urlencode($filterCourse) . '&q=' . urlencode($search) . '">' . $totalPages . '</a>';
            }
          ?>

          <?php if ($page < $totalPages): ?>
            <a href="?page=<?= $page + 1 ?>&date=<?= urlencode($filterDate) ?>&status=<?= urlencode($filterStatus) ?>&course=<?= urlencode($filterCourse) ?>&q=<?= urlencode($search) ?>">
              Next
            </a>
          <?php else: ?>
            <span class="disabled-page">Next</span>
          <?php endif; ?>
        </div>

        <div class="pagination-info">
          Showing <?= $totalRows > 0 ? ($offset + 1) : 0 ?> - <?= min($offset + $limit, $totalRows) ?> of <?= $totalRows ?> records · Page <?= $page ?> of <?= $totalPages ?> · 50 logs per page
        </div>
      <?php endif; ?>
    </div>

  </div>
</div>

<script>
document.getElementById('sidebarToggle').addEventListener('click', () => {
  document.getElementById('sidebar').classList.toggle('collapsed');
  document.body.classList.toggle('collapsed');
});
</script>
</body>
</html> 