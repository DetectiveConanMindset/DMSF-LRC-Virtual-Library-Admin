<?php
// dashboard.php
session_start();
require_once 'db.php';

// ===== ACTIVE USER DETECTION FUNCTIONS =====

function safeIdentifier($name) {
    return '`' . str_replace('`', '``', $name) . '`';
}

function tableExists($conn, $tableName) {
    $safe = $conn->real_escape_string($tableName);
    $res = $conn->query("SHOW TABLES LIKE '{$safe}'");
    return $res && $res->num_rows > 0;
}

function columnExists($conn, $tableName, $columnName) {
    $safeTable = safeIdentifier($tableName);
    $safeColumnLike = $conn->real_escape_string($columnName);
    $res = $conn->query("SHOW COLUMNS FROM {$safeTable} LIKE '{$safeColumnLike}'");
    return $res && $res->num_rows > 0;
}

function firstExistingColumn($conn, $tableName, $columns) {
    foreach ($columns as $col) {
        if (columnExists($conn, $tableName, $col)) {
            return $col;
        }
    }
    return null;
}

function detectActiveUserTable($conn) {
    $candidates = ['active_sessions','sessions','user_sessions','usage_logs','logs','login_logs'];

    foreach ($candidates as $table) {
        if (!tableExists($conn, $table)) continue;

        $pcCols = [];
        foreach (['pc_name','pc_number','mac_address'] as $col) {
            if (columnExists($conn, $table, $col)) {
                $pcCols[] = $col;
            }
        }

        $emailCol = firstExistingColumn($conn, $table, ['email','student_email']);
        $nameCol  = firstExistingColumn($conn, $table, ['fullname','full_name']);
        $loginCol = firstExistingColumn($conn, $table, ['login_time','time_in']);
        $logoutCol= firstExistingColumn($conn, $table, ['logout_time','time_out']);
        $statusCol= firstExistingColumn($conn, $table, ['status']);

        if (!empty($pcCols) && ($emailCol || $nameCol)) {
            return compact('table','pcCols','emailCol','nameCol','loginCol','logoutCol','statusCol');
        }
    }
    return null;
}

function buildActiveUserSubquery($sessionInfo) {
    if (!$sessionInfo) return "NULL";

    $table = safeIdentifier($sessionInfo['table']);

    $display = [];
    if ($sessionInfo['nameCol']) $display[] = "s.`{$sessionInfo['nameCol']}`";
    if ($sessionInfo['emailCol']) $display[] = "s.`{$sessionInfo['emailCol']}`";

    $displaySql = "CONCAT_WS(' ', " . implode(',', $display) . ")";

    $match = [];
    foreach ($sessionInfo['pcCols'] as $col) {
        $match[] = "s.`$col` = computers.$col";
    }

    $activeCond = "1=1";
    if ($sessionInfo['logoutCol']) {
        $activeCond = "s.`{$sessionInfo['logoutCol']}` IS NULL";
    } elseif ($sessionInfo['statusCol']) {
        $activeCond = "LOWER(s.`{$sessionInfo['statusCol']}`) IN ('active','online')";
    }

    return "(SELECT {$displaySql} FROM {$table} s 
            WHERE {$activeCond} 
            AND (" . implode(" OR ", $match) . ") 
            LIMIT 1)";
}
$conn->query("
    CREATE TABLE IF NOT EXISTS admin_accounts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(100) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
    )
");

$checkAdmin = $conn->query("SELECT id FROM admin_accounts LIMIT 1");
if ($checkAdmin && $checkAdmin->num_rows === 0) {
    $defaultUsername = 'admin';
    $defaultPassword = password_hash('admin123', PASSWORD_DEFAULT);

    $stmtDefault = $conn->prepare("INSERT INTO admin_accounts (username, password) VALUES (?, ?)");
    if ($stmtDefault) {
        $stmtDefault->bind_param('ss', $defaultUsername, $defaultPassword);
        $stmtDefault->execute();
    }
}

if (!isset($_SESSION['admin_id'])) {
    $adminRes = $conn->query("SELECT id, username FROM admin_accounts ORDER BY id ASC LIMIT 1");
    if ($adminRes && $adminRow = $adminRes->fetch_assoc()) {
        $_SESSION['admin_id'] = (int)$adminRow['id'];
        $_SESSION['admin_user'] = $adminRow['username'];
    }
}

$settingsMsg = '';
$settingsMsgType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_admin_settings') {
    $adminId = (int)($_SESSION['admin_id'] ?? 1);
    $newUsername = trim($_POST['new_username'] ?? '');
    $currentPassword = trim($_POST['current_password'] ?? '');
    $newPassword = trim($_POST['new_password'] ?? '');
    $confirmPassword = trim($_POST['confirm_password'] ?? '');

    if ($newUsername === '' || $currentPassword === '') {
        $settingsMsg = 'Username and current password are required.';
        $settingsMsgType = 'error';
    } else {
        $stmtAdmin = $conn->prepare("SELECT id, username, password FROM admin_accounts WHERE id = ? LIMIT 1");
        if ($stmtAdmin) {
            $stmtAdmin->bind_param('i', $adminId);
            $stmtAdmin->execute();
            $adminResult = $stmtAdmin->get_result();

            if ($admin = $adminResult->fetch_assoc()) {
                if (!password_verify($currentPassword, $admin['password'])) {
                    $settingsMsg = 'Current password is incorrect.';
                    $settingsMsgType = 'error';
                } elseif ($newPassword !== '' && strlen($newPassword) < 6) {
                    $settingsMsg = 'New password must be at least 6 characters.';
                    $settingsMsgType = 'error';
                } elseif ($newPassword !== '' && $newPassword !== $confirmPassword) {
                    $settingsMsg = 'New password and confirm password do not match.';
                    $settingsMsgType = 'error';
                } else {
                    if ($newPassword !== '') {
                        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                        $updateStmt = $conn->prepare("UPDATE admin_accounts SET username = ?, password = ? WHERE id = ?");
                        if ($updateStmt) {
                            $updateStmt->bind_param('ssi', $newUsername, $hashedPassword, $adminId);
                        }
                    } else {
                        $updateStmt = $conn->prepare("UPDATE admin_accounts SET username = ? WHERE id = ?");
                        if ($updateStmt) {
                            $updateStmt->bind_param('si', $newUsername, $adminId);
                        }
                    }

                    if (isset($updateStmt) && $updateStmt && $updateStmt->execute()) {
                        $_SESSION['admin_user'] = $newUsername;
                        $settingsMsg = 'Admin username/password updated successfully.';
                        $settingsMsgType = 'success';
                    } else {
                        $settingsMsg = 'Failed to update admin settings. Username may already exist.';
                        $settingsMsgType = 'error';
                    }
                }
            } else {
                $settingsMsg = 'Admin account not found.';
                $settingsMsgType = 'error';
            }
        } else {
            $settingsMsg = 'Admin settings prepare failed: ' . $conn->error;
            $settingsMsgType = 'error';
        }
    }
}

$currentAdminUsername = $_SESSION['admin_user'] ?? 'admin';

// ── Stat helpers ──────────────────────────────────────────────────────────────
function countLogs($conn, string $where): int {
    $r = $conn->query("SELECT COUNT(*) c FROM logs $where");
    return $r ? (int)$r->fetch_assoc()['c'] : 0;
}

/* TODAY'S USAGE */
$today = countLogs($conn, "WHERE DATE(login_time) = CURDATE()");

// AUTO CLEAN OFFLINE COMPUTERS: if no heartbeat for 15 seconds, mark Offline
$conn->query("
    UPDATE computers
    SET status='Offline'
    WHERE last_seen IS NULL
       OR last_seen < (NOW() - INTERVAL 15 SECOND)
");

/* TOTAL COMPUTERS */
$totalComputers = 0;
$totalComputersRes = $conn->query("SELECT COUNT(*) AS total FROM computers");
if ($totalComputersRes) {
    $totalComputersRow = $totalComputersRes->fetch_assoc();
    $totalComputers = (int)($totalComputersRow['total'] ?? 0);
}

/* TOTAL USERS */
$totalUsers = 0;

$totalUsersRes = $conn->query("
    SELECT COUNT(*) AS total
    FROM students
");

if ($totalUsersRes) {

    $totalUsersRow = $totalUsersRes->fetch_assoc();

    $totalUsers = (int)($totalUsersRow['total'] ?? 0);

}


/* ACTIVE USERS */
/* ACTIVE USERS BASED SA SESSION (REAL USER, DILI LANG PC) */

$activeUsers = 0;

$activeUserSessionInfo = detectActiveUserTable($conn);
$activeUserSql = buildActiveUserSubquery($activeUserSessionInfo);

$activeUsersRes = $conn->query("
    SELECT COUNT(*) AS total
    FROM computers
    WHERE ({$activeUserSql}) IS NOT NULL
");

if ($activeUsersRes) {
    $row = $activeUsersRes->fetch_assoc();
    $activeUsers = (int)($row['total'] ?? 0);
}

if ($activeUsersRes) {

    $activeUsersRow = $activeUsersRes->fetch_assoc();

    $activeUsers = (int)($activeUsersRow['total'] ?? 0);

}

// ── Chart data (AJAX endpoint) ────────────────────────────────────────────────
if (isset($_GET['chart_data'])) {
    $filter = $_GET['filter'] ?? 'day';
    header('Content-Type: application/json');

    if ($filter === 'day') {
        $sql = "SELECT DATE_FORMAT(login_time,'%Y-%m-%d') lbl, COUNT(*) cnt
                FROM logs
                WHERE login_time >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                GROUP BY lbl
                ORDER BY lbl";
    } elseif ($filter === 'month') {
        $sql = "SELECT DATE_FORMAT(login_time,'%Y-%m') lbl, COUNT(*) cnt
                FROM logs
                WHERE login_time >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                GROUP BY lbl
                ORDER BY lbl";
    } else {
        $sql = "SELECT YEAR(login_time) lbl, COUNT(*) cnt
                FROM logs
                GROUP BY lbl
                ORDER BY lbl";
    }

    $res = $conn->query($sql);
    $labels = $values = [];

    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $labels[] = $r['lbl'];
            $values[] = (int)$r['cnt'];
        }
    }

    echo json_encode([
        'labels' => $labels,
        'values' => $values
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>DMSF LRC Admin — Dashboard</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
:root {
  --bg: #eef7fd;
  --surface: #ffffff;
  --glass: rgba(255,255,255,0.78);
  --border: rgba(38,148,217,0.16);
  --primary: #2694d9;
  --primary2: #4eaee8;
  --accent: #7ac9f3;
  --text: #1e2235;
  --muted: #6b7280;
  --sidebar-w: 260px;
  --sidebar-collapsed: 72px;
  --radius: 14px;
  --shadow: 0 4px 24px rgba(38,148,217,0.12);
  --shadow-lg: 0 8px 40px rgba(38,148,217,0.18);
  font-family: 'Plus Jakarta Sans', sans-serif;
}

*, *::before, *::after {
  box-sizing: border-box;
  margin: 0;
  padding: 0;
}

body {
  background: var(--bg);
  color: var(--text);
  display: flex;
  min-height: 100vh;
  overflow-x: hidden;
}

/* ── Sidebar ── */
.sidebar {
  width: var(--sidebar-w);
  min-height: 100vh;
  background: linear-gradient(160deg, #2694d9 0%, #1f7fbe 50%, #155f92 100%);
  display: flex;
  flex-direction: column;
  position: fixed;
  top: 0;
  left: 0;
  z-index: 100;
  transition: width .3s cubic-bezier(.4,0,.2,1);
  overflow: hidden;
}
.sidebar.collapsed {
  width: var(--sidebar-collapsed);
}

.sidebar-brand {
  padding: 28px 22px 20px;
  display: flex;
  align-items: center;
  gap: 14px;
  border-bottom: 1px solid rgba(255,255,255,0.10);
  white-space: nowrap;
}
.brand-icon {
  width: 38px;
  height: 38px;
  background: rgba(255,255,255,0.18);
  border-radius: 10px;
  display: grid;
  place-items: center;
  font-size: 18px;
  color: #fff;
  flex-shrink: 0;
}

.brand-icon.brand-logo-box{
  width: 42px;
  height: 42px;
  background: rgba(255,255,255,0.95);
  border: 1px solid rgba(255,255,255,0.65);
  border-radius: 12px;
  box-shadow: 0 4px 10px rgba(0,0,0,0.18);
  padding: 3px;
}

.sidebar-logo{
  width: 100%;
  height: 100%;
  object-fit: contain;
  display: block;
}

.brand-text h2 {
  font-size: 13.5px;
  font-weight: 800;
  color: #fff;
  letter-spacing: .3px;
  line-height: 1.2;
}
.brand-text span {
  font-size: 10.5px;
  color: rgba(255,255,255,0.65);
  font-weight: 400;
}

.sidebar-toggle {
  position: absolute;
  top: 28px;
  right: -14px;
  width: 28px;
  height: 28px;
  background: #fff;
  border-radius: 50%;
  display: grid;
  place-items: center;
  cursor: pointer;
  box-shadow: 0 2px 8px rgba(0,0,0,0.18);
  color: var(--primary);
  font-size: 11px;
  transition: transform .3s;
  z-index: 10;
}
.sidebar.collapsed .sidebar-toggle {
  transform: rotate(180deg);
}

.sidebar-nav {
  flex: 1;
  padding: 20px 0;
  display: flex;
  flex-direction: column;
  gap: 3px;
  overflow: hidden;
}
.nav-label {
  font-size: 10px;
  font-weight: 700;
  color: rgba(255,255,255,0.40);
  letter-spacing: 1.2px;
  padding: 10px 22px 5px;
  white-space: nowrap;
  text-transform: uppercase;
}
.sidebar.collapsed .nav-label {
  opacity: 0;
}

.nav-item {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 11px 22px;
  color: rgba(255,255,255,0.72);
  text-decoration: none;
  font-size: 14px;
  font-weight: 500;
  transition: background .2s, color .2s;
  white-space: nowrap;
  position: relative;
}
.nav-item .icon {
  width: 28px;
  height: 28px;
  display: grid;
  place-items: center;
  font-size: 15px;
  flex-shrink: 0;
}
.nav-item:hover {
  background: rgba(255,255,255,0.12);
  color: #fff;
}
.nav-item.active {
  background: rgba(255,255,255,0.18);
  color: #fff;
}
.nav-item.active::before {
  content: '';
  position: absolute;
  left: 0;
  top: 4px;
  bottom: 4px;
  width: 3px;
  background: #bfe8ff;
  border-radius: 0 3px 3px 0;
}
.nav-item.logout {
  color: rgba(255,220,220,0.88);
  margin-top: auto;
}
.nav-item.logout:hover {
  color: #fff;
  background: rgba(255,255,255,0.10);
}

.sidebar-footer {
  padding: 16px 22px;
  border-top: 1px solid rgba(255,255,255,0.10);
  white-space: nowrap;
}
.sidebar-footer p {
  font-size: 11px;
  color: rgba(255,255,255,0.45);
  line-height: 1.6;
}

/* ── Main ── */
.main {
  margin-left: var(--sidebar-w);
  flex: 1;
  transition: margin-left .3s cubic-bezier(.4,0,.2,1);
  min-height: 100vh;
}
body.collapsed .main {
  margin-left: var(--sidebar-collapsed);
}

/* ── Topbar ── */
.topbar {
  background: var(--glass);
  backdrop-filter: blur(16px);
  -webkit-backdrop-filter: blur(16px);
  border-bottom: 1px solid var(--border);
  padding: 0 32px;
  height: 66px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  position: sticky;
  top: 0;
  z-index: 50;
}
.topbar h1 {
  font-size: 18px;
  font-weight: 700;
  background: linear-gradient(90deg, var(--primary), var(--primary2));
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
}
.topbar-right {
  display: flex;
  align-items: center;
  gap: 16px;
}
.topbar-badge {
  display: flex;
  align-items: center;
  gap: 8px;
  background: linear-gradient(135deg,#e9f6fe,#f5fbff);
  border: 1px solid rgba(38,148,217,0.20);
  border-radius: 30px;
  padding: 6px 14px;
  font-size: 12.5px;
  font-weight: 600;
  color: var(--primary);
}
.topbar-badge .dot {
  width: 7px;
  height: 7px;
  background: #22c55e;
  border-radius: 50%;
  animation: pulse 2s infinite;
}
@keyframes pulse {
  0%,100% { opacity: 1; transform: scale(1); }
  50% { opacity: .5; transform: scale(1.3); }
}

/* ── Page body ── */
.page-body {
  padding: 32px;
}

.stats-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 18px;
  margin-bottom: 28px;
}
.stat-card {
  background: var(--surface);
  border-radius: var(--radius);
  padding: 22px 20px;
  box-shadow: var(--shadow);
  border: 1px solid var(--border);
  display: flex;
  flex-direction: column;
  gap: 10px;
  position: relative;
  overflow: hidden;
  transition: transform .2s, box-shadow .2s;
}
.stat-card:hover {
  transform: translateY(-3px);
  box-shadow: var(--shadow-lg);
}
.stat-card::before {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  height: 3px;
  border-radius: var(--radius) var(--radius) 0 0;
}
.stat-card.c1::before { background: linear-gradient(90deg,#2694d9,#7ac9f3); }
.stat-card.c2::before { background: linear-gradient(90deg,#1f7fbe,#4eaee8); }
.stat-card.c3::before { background: linear-gradient(90deg,#2694d9,#5fb8ee); }
.stat-card.c4::before { background: linear-gradient(90deg,#1d8fd2,#8bd3f7); }
.stat-card.c5::before { background: linear-gradient(90deg,#186fa8,#2694d9); }

.stat-icon {
  width: 40px;
  height: 40px;
  border-radius: 10px;
  display: grid;
  place-items: center;
  font-size: 16px;
  margin-bottom: 4px;
}
.stat-card.c1 .stat-icon { background:#e9f6fe; color:#2694d9; }
.stat-card.c2 .stat-icon { background:#eef8ff; color:#1f7fbe; }
.stat-card.c3 .stat-icon { background:#edf7fd; color:#2694d9; }
.stat-card.c4 .stat-icon { background:#ecf8fe; color:#1d8fd2; }
.stat-card.c5 .stat-icon { background:#e6f3fb; color:#186fa8; }

.stat-value {
  font-size: 30px;
  font-weight: 800;
  line-height: 1;
  color: var(--text);
}
.stat-label {
  font-size: 12px;
  font-weight: 500;
  color: var(--muted);
  text-transform: uppercase;
  letter-spacing: .6px;
}

/* ── Chart only ── */
.section-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 20px;
  margin-bottom: 20px;
}
.card {
  background: var(--surface);
  border-radius: var(--radius);
  padding: 24px;
  box-shadow: var(--shadow);
  border: 1px solid var(--border);
}
.card-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 20px;
  gap: 12px;
  flex-wrap: wrap;
}
.card-title {
  font-size: 15px;
  font-weight: 700;
  color: var(--text);
}
.card-subtitle {
  font-size: 12px;
  color: var(--muted);
  margin-top: 2px;
}
.chart-controls{
  display:flex;
  align-items:center;
  gap:10px;
  flex-wrap:wrap;
}
.filter-tabs {
  display: flex;
  gap: 6px;
}
.filter-tab {
  padding: 5px 14px;
  border-radius: 30px;
  font-size: 12px;
  font-weight: 600;
  border: 1px solid var(--border);
  background: transparent;
  color: var(--muted);
  cursor: pointer;
  transition: all .2s;
}
.filter-tab.active,
.filter-tab:hover {
  background: linear-gradient(135deg,var(--primary),var(--primary2));
  color: #fff;
  border-color: transparent;
}
.graph-type-select{
  padding:8px 12px;
  border-radius:10px;
  border:1px solid var(--border);
  background:#fff;
  color:var(--text);
  font-size:12.5px;
  font-family:inherit;
  outline:none;
  cursor:pointer;
}
.graph-type-select:focus{
  border-color:var(--primary);
  box-shadow:0 0 0 3px rgba(38,148,217,.12);
}
.chart-wrap {
  height: 460px;
  position: relative;
}


/* ── Admin Settings ── */
.admin-settings-btn {
  border: none;
  border-radius: 12px;
  padding: 10px 14px;
  background: linear-gradient(135deg,var(--primary),var(--primary2));
  color: #fff;
  font-family: inherit;
  font-size: 13px;
  font-weight: 800;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  box-shadow: 0 4px 12px rgba(38,148,217,.28);
  transition: transform .2s, box-shadow .2s;
}
.admin-settings-btn:hover {
  transform: translateY(-1px);
  box-shadow: 0 8px 20px rgba(38,148,217,.34);
}
.settings-modal {
  position: fixed;
  inset: 0;
  background: rgba(15,23,42,.48);
  display: none;
  align-items: center;
  justify-content: center;
  z-index: 9999;
  padding: 18px;
}
.settings-modal.active {
  display: flex;
}
.settings-modal-content {
  width: 100%;
  max-width: 680px;
  background: var(--surface);
  border-radius: 18px;
  box-shadow: 0 24px 70px rgba(15,23,42,.30);
  border: 1px solid rgba(255,255,255,.85);
  padding: 24px;
  animation: modalIn .18s ease;
}
@keyframes modalIn {
  from { opacity: 0; transform: translateY(10px) scale(.98); }
  to { opacity: 1; transform: translateY(0) scale(1); }
}
.settings-modal-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 14px;
  margin-bottom: 18px;
  padding-bottom: 14px;
  border-bottom: 1px solid var(--border);
}
.settings-modal-head h3 {
  font-size: 16px;
  font-weight: 800;
  color: var(--text);
}
.settings-modal-head p {
  font-size: 12px;
  color: var(--muted);
  margin-top: 3px;
}
.close-modal-btn {
  width: 36px;
  height: 36px;
  border: none;
  border-radius: 10px;
  background: #f1f5f9;
  color: #64748b;
  cursor: pointer;
  font-size: 15px;
}
.close-modal-btn:hover {
  background: #e2e8f0;
  color: #1e293b;
}
.settings-form {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
}
.settings-form .form-group {
  display: flex;
  flex-direction: column;
  gap: 7px;
}
.settings-form label {
  font-size: 11.5px;
  font-weight: 800;
  color: var(--muted);
  text-transform: uppercase;
  letter-spacing: .6px;
}
.settings-form input {
  height: 44px;
  padding: 0 14px;
  border: 1.5px solid var(--border);
  border-radius: 12px;
  font-family: inherit;
  font-size: 14px;
  color: var(--text);
  background: #fafcff;
  outline: none;
}
.settings-form input:focus {
  border-color: var(--primary);
  box-shadow: 0 0 0 4px rgba(38,148,217,0.12);
  background: #fff;
}
.settings-actions {
  grid-column: 1 / -1;
  display: flex;
  justify-content: flex-end;
}
.btn-save-settings {
  border: none;
  border-radius: 12px;
  padding: 12px 18px;
  background: linear-gradient(135deg,var(--primary),var(--primary2));
  color: #fff;
  font-family: inherit;
  font-size: 13px;
  font-weight: 800;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  box-shadow: 0 4px 12px rgba(38,148,217,.28);
}
.btn-save-settings:hover {
  transform: translateY(-1px);
}
.settings-note {
  margin-top: 10px;
  font-size: 12px;
  color: var(--muted);
}
.alert {
  padding: 13px 18px;
  border-radius: 12px;
  font-size: 13.5px;
  font-weight: 700;
  margin-bottom: 22px;
  display: flex;
  align-items: center;
  gap: 10px;
}
.alert.success {
  background: #ecfdf5;
  color: #15803d;
  border: 1px solid #86efac;
}
.alert.error {
  background: #fef2f2;
  color: #991b1b;
  border: 1px solid #fca5a5;
}
.admin-chip {
  display: flex;
  align-items: center;
  gap: 8px;
  background: #fff;
  border: 1px solid rgba(38,148,217,0.20);
  border-radius: 30px;
  padding: 6px 14px;
  font-size: 12.5px;
  font-weight: 700;
  color: var(--primary);
}
@media (max-width: 800px){
  .topbar-right {
    gap: 8px;
    flex-wrap: wrap;
    justify-content: flex-end;
  }
  .admin-settings-btn {
    padding: 9px 12px;
    font-size: 12px;
  }
  .settings-modal-content {
    padding: 18px;
  }
  .settings-form {
    grid-template-columns: 1fr;
  }
  .settings-actions {
    justify-content: stretch;
  }
  .btn-save-settings {
    width: 100%;
    justify-content: center;
  }
}

@media (max-width: 1100px){
  .stats-grid {
    grid-template-columns: repeat(2,1fr);
  }
  .chart-wrap {
    height: 340px;
  }
}
</style>
</head>
<body>

<!-- ═══ SIDEBAR ═══ -->
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="brand-icon brand-logo-box">
      <img src="cropped-3D_transparentLogoDarlBlue.png" alt="DMSF Logo" class="sidebar-logo">
    </div>
    <div class="brand-text">
      <h2>DMSF LRC</h2>
      <span>Virtual Library Admin</span>
    </div>
  </div>
  <div class="sidebar-toggle" id="sidebarToggle">
    <i class="fa-solid fa-chevron-left"></i>
  </div>

  <nav class="sidebar-nav">
    <span class="nav-label">Main Menu</span>
    <a href="dashboard.php" class="nav-item active">
      <span class="icon"><i class="fa-solid fa-chart-pie"></i></span>
      <span>Dashboard</span>
    </a>
    <a href="users.php" class="nav-item">
      <span class="icon"><i class="fa-solid fa-users"></i></span>
      <span>Users</span>
    </a>
    <a href="logs.php" class="nav-item">
      <span class="icon"><i class="fa-solid fa-clock-rotate-left"></i></span>
      <span>Usage Logs</span>
    </a>
    <a href="computers.php" class="nav-item">
      <span class="icon"><i class="fa-solid fa-computer"></i></span>
      <span>Computers</span>
    </a>
    <a href="print_report.php" class="nav-item">
      <span class="icon"><i class="fa-solid fa-print"></i></span>
      <span>Print Report</span>
    </a>

    <a href="logout.php" class="nav-item logout">
      <span class="icon"><i class="fa-solid fa-right-from-bracket"></i></span>
      <span>Logout</span>
    </a>
  </nav>

  <div class="sidebar-footer">
    <p>DMSF LRC & Virtual Library<br>PC Kiosk System © 2025</p>
  </div>
</aside>

<!-- ═══ MAIN ═══ -->
<div class="main" id="main">

  <div class="topbar">
    <h1><i class="fa-solid fa-chart-pie" style="font-size:16px;margin-right:8px;opacity:.7"></i>Dashboard</h1>
    <div class="topbar-right">
      <button type="button" class="admin-settings-btn" onclick="openAdminSettings()">
        <i class="fa-solid fa-user-gear"></i>
        Admin Settings
      </button>

      <div class="admin-chip">
        <i class="fa-solid fa-user-shield"></i>
        <?= htmlspecialchars($currentAdminUsername) ?>
      </div>
      <div style="font-size:13px;color:var(--muted)">
        <?= date('l, F j, Y') ?>
      </div>
    </div>
  </div>

  <div class="page-body">

    <?php if ($settingsMsg): ?>
      <div class="alert <?= htmlspecialchars($settingsMsgType) ?>">
        <i class="fa-solid <?= $settingsMsgType === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
        <?= htmlspecialchars($settingsMsg) ?>
      </div>
    <?php endif; ?>

    <div class="stats-grid">

  <div class="stat-card c1">
    <div class="stat-icon"><i class="fa-solid fa-sun"></i></div>
    <div class="stat-value"><?= $today ?></div>
    <div class="stat-label">Today's Usage</div>
  </div>

  <div class="stat-card c2">
    <div class="stat-icon"><i class="fa-solid fa-computer"></i></div>
    <div class="stat-value"><?= $totalComputers ?></div>
    <div class="stat-label">Total Computers</div>
  </div>

  <div class="stat-card c3">
    <div class="stat-icon"><i class="fa-solid fa-users"></i></div>
    <div class="stat-value"><?= $totalUsers ?></div>
    <div class="stat-label">Total Users</div>
  </div>

  <div class="stat-card c4">
    <div class="stat-icon">
      <i class="fa-solid fa-user-check"></i>
    </div>
    <div class="stat-value"><?= $activeUsers ?></div>
    <div class="stat-label">Active Users</div>
  </div>

</div>
    <div class="section-grid">
      <div class="card">
        <div class="card-header">
          <div>
            <div class="card-title">Usage Trend</div>
            <div class="card-subtitle">Lab sessions over time</div>
          </div>

          <div class="chart-controls">
            <div class="filter-tabs">
              <button class="filter-tab active" data-filter="day">Day</button>
              <button class="filter-tab" data-filter="month">Month</button>
              <button class="filter-tab" data-filter="year">Year</button>
            </div>

            <select id="graphType" class="graph-type-select">
              <option value="bar">Column Graph</option>
              <option value="line">Line Graph</option>
              <option value="pie">Pie Graph</option>
              <option value="doughnut">Doughnut Graph</option>
            </select>
          </div>
        </div>

        <div class="chart-wrap">
          <canvas id="usageChart"></canvas>
        </div>
      </div>
    </div>

  </div>
</div>


<div class="settings-modal <?= $settingsMsg ? 'active' : '' ?>" id="settingsModal">
  <div class="settings-modal-content">
    <div class="settings-modal-head">
      <div>
        <h3><i class="fa-solid fa-user-gear" style="color:var(--primary);margin-right:8px"></i>Admin Settings</h3>
        <p>Change admin username and password securely.</p>
      </div>
      <button type="button" class="close-modal-btn" onclick="closeAdminSettings()">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>

    <form method="POST" class="settings-form" autocomplete="off">
      <input type="hidden" name="action" value="update_admin_settings">

      <div class="form-group">
        <label>New Username</label>
        <input type="text" name="new_username" value="<?= htmlspecialchars($currentAdminUsername) ?>" required>
      </div>

      <div class="form-group">
        <label>Current Password</label>
        <input type="password" name="current_password" placeholder="Enter current password" required>
      </div>

      <div class="form-group">
        <label>New Password</label>
        <input type="password" name="new_password" placeholder="Leave blank to keep current password">
      </div>

      <div class="form-group">
        <label>Confirm New Password</label>
        <input type="password" name="confirm_password" placeholder="Confirm new password">
      </div>

      <div class="settings-actions">
        <button type="submit" class="btn-save-settings" onclick="return confirm('Save admin username/password changes?');">
          <i class="fa-solid fa-floppy-disk"></i>
          Save Admin Settings
        </button>
      </div>
    </form>

    <div class="settings-note">
      Note: Password is securely saved using PHP password hashing. Leave new password blank if you only want to change the username.
    </div>
  </div>
</div>


<script>
const sidebar = document.getElementById('sidebar');
const body = document.body;
const settingsModal = document.getElementById('settingsModal');

function openAdminSettings() {
  if (settingsModal) settingsModal.classList.add('active');
}

function closeAdminSettings() {
  if (settingsModal) settingsModal.classList.remove('active');
}

window.addEventListener('click', function(e) {
  if (settingsModal && e.target === settingsModal) {
    closeAdminSettings();
  }
});

document.getElementById('sidebarToggle').addEventListener('click', () => {
  sidebar.classList.toggle('collapsed');
  body.classList.toggle('collapsed');
});

const valueLabelPlugin = {
  id: 'valueLabelPlugin',
  afterDatasetsDraw(chart) {
    const { ctx, chartArea } = chart;
    const chartType = chart.config.type;
    const meta = chart.getDatasetMeta(0);
    const dataset = chart.data.datasets[0];

    ctx.save();
    ctx.font = '700 12px "Plus Jakarta Sans", sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';

    meta.data.forEach((element, index) => {
      const value = dataset.data[index];
      if (value === null || value === undefined) return;

      if (chartType === 'pie' || chartType === 'doughnut' || chartType === 'polarArea') {
        const pos = element.tooltipPosition();
        ctx.fillStyle = '#1e2235';
        ctx.fillText(value, pos.x, pos.y);
        return;
      }

      if (chartType === 'bar') {
        const x = element.x;
        const y = element.y;
        const base = element.base;

        if (y <= chartArea.top + 18 || (base - y) > 60) {
          ctx.fillStyle = '#ffffff';
          ctx.fillText(value, x, y + 14);
        } else {
          ctx.fillStyle = '#1e2235';
          ctx.fillText(value, x, y - 12);
        }
        return;
      }

      if (chartType === 'line') {
        const pos = element.tooltipPosition();

        if (pos.y <= chartArea.top + 18) {
          ctx.fillStyle = '#1e2235';
          ctx.fillText(value, pos.x, pos.y + 14);
        } else {
          ctx.fillStyle = '#1e2235';
          ctx.fillText(value, pos.x, pos.y - 14);
        }
      }
    });

    ctx.restore();
  }
};
Chart.register(valueLabelPlugin);

let chart;
let currentFilter = 'day';
let currentGraphType = 'bar';

const ctx = document.getElementById('usageChart').getContext('2d');
const graphTypeSelect = document.getElementById('graphType');

function getChartColors() {
  return [
    '#8fd0d7',
    '#00b0be',
    '#f8ca1d',
    '#f45f74',
    '#bdd373',
    '#98c127',
    '#ffcd8e',
    '#ffb255'
  ];
}

function getBorderColors() {
  return [
    '#7fc3cb',
    '#0098a4',
    '#efbc00',
    '#e64b63',
    '#aac45d',
    '#86b11c',
    '#f4bc78',
    '#f4a33d'
  ];
}

function buildDataset(type, dataValues) {
  const palette = getChartColors();
  const borderPalette = getBorderColors();

  if (type === 'pie' || type === 'doughnut' || type === 'polarArea') {
    return [{
      label: 'Sessions',
      data: dataValues,
      backgroundColor: dataValues.map((_, i) => palette[i % palette.length]),
      borderColor: dataValues.map((_, i) => borderPalette[i % borderPalette.length]),
      borderWidth: 1.5,
      hoverOffset: 8
    }];
  }

  if (type === 'line') {
    const grad = ctx.createLinearGradient(0, 0, 0, 460);
    grad.addColorStop(0, 'rgba(143,208,215,0.35)');
    grad.addColorStop(1, 'rgba(143,208,215,0.03)');

    return [{
      label: 'Sessions',
      data: dataValues,
      borderColor: '#00b0be',
      backgroundColor: grad,
      borderWidth: 3,
      pointRadius: 5,
      pointHoverRadius: 6,
      pointBackgroundColor: dataValues.map((_, i) => palette[i % palette.length]),
      pointBorderColor: '#ffffff',
      pointBorderWidth: 2,
      tension: 0.35,
      fill: true
    }];
  }

  return [{
    label: 'Sessions',
    data: dataValues,
    backgroundColor: dataValues.map((_, i) => palette[i % palette.length]),
    borderColor: dataValues.map((_, i) => borderPalette[i % borderPalette.length]),
    borderWidth: 1,
    borderRadius: 8,
    barThickness: 26
  }];
}

function buildChartOptions(type) {
  const commonPlugins = {
    legend: {
      display: type === 'pie' || type === 'doughnut' || type === 'polarArea',
      position: 'bottom',
      labels: {
        boxWidth: 12,
        color: '#6b7280',
        font: { family: 'Plus Jakarta Sans', size: 12 },
        padding: 16
      }
    },
    tooltip: {
      backgroundColor: 'rgba(30,34,53,0.92)',
      titleFont: { family: 'Plus Jakarta Sans', size: 12 },
      bodyFont: { family: 'Plus Jakarta Sans', size: 13 },
      padding: 12,
      cornerRadius: 10
    }
  };

  if (type === 'pie' || type === 'doughnut' || type === 'polarArea') {
    return {
      responsive: true,
      maintainAspectRatio: false,
      cutout: type === 'doughnut' ? '28%' : undefined,
      plugins: commonPlugins
    };
  }

  return {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      ...commonPlugins,
      legend: { display: false }
    },
    scales: {
      x: {
        grid: { display: false },
        ticks: {
          font: { family: 'Plus Jakarta Sans', size: 11 },
          color: '#9ca3af',
          maxRotation: 0,
          minRotation: 0
        }
      },
      y: {
        grid: { color: 'rgba(38,148,217,0.08)' },
        ticks: {
          font: { family: 'Plus Jakarta Sans', size: 11 },
          color: '#9ca3af',
          stepSize: 1
        },
        beginAtZero: true
      }
    }
  };
}

async function loadChart(filter = currentFilter, graphType = currentGraphType) {
  currentFilter = filter;
  currentGraphType = graphType;

  const res = await fetch(`dashboard.php?chart_data=1&filter=${filter}`);
  const data = await res.json();

  if (chart) chart.destroy();

  chart = new Chart(ctx, {
    type: graphType,
    data: {
      labels: data.labels,
      datasets: buildDataset(graphType, data.values)
    },
    options: buildChartOptions(graphType)
  });
}

loadChart('day', 'bar');

document.querySelectorAll('.filter-tab').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.filter-tab').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    loadChart(btn.dataset.filter, currentGraphType);
  });
});

graphTypeSelect.addEventListener('change', function() {
  loadChart(currentFilter, this.value);
});
</script>
</body>
</html>