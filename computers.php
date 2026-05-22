<?php
session_start();
require_once 'db.php';

$msg = '';
$msgType = '';

/* Detect existing active logged-in user from common session/log tables */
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
    $candidates = [
        'active_sessions',
        'sessions',
        'user_sessions',
        'usage_logs',
        'logs',
        'login_logs'
    ];

    foreach ($candidates as $table) {
        if (!tableExists($conn, $table)) {
            continue;
        }

        $pcCols = [];
        foreach (['pc_name', 'pc_number', 'mac_address', 'computer_name', 'computer_number'] as $pcCol) {
            if (columnExists($conn, $table, $pcCol)) {
                $pcCols[] = $pcCol;
            }
        }

        $emailCol = firstExistingColumn($conn, $table, ['email', 'student_email', 'user_email']);
        $nameCol = firstExistingColumn($conn, $table, ['fullname', 'full_name', 'name', 'student_name']);
        $courseCol = firstExistingColumn($conn, $table, ['course', 'program']);
        $yearCol = firstExistingColumn($conn, $table, ['year_level', 'year']);
        $loginCol = firstExistingColumn($conn, $table, ['login_time', 'time_in', 'created_at', 'date_login', 'timestamp']);
        $logoutCol = firstExistingColumn($conn, $table, ['logout_time', 'time_out', 'logout_at', 'date_logout']);
        $statusCol = firstExistingColumn($conn, $table, ['status', 'session_status']);

        if (!empty($pcCols) && ($emailCol || $nameCol)) {
            return [
                'table' => $table,
                'pc_cols' => $pcCols,
                'email_col' => $emailCol,
                'name_col' => $nameCol,
                'course_col' => $courseCol,
                'year_col' => $yearCol,
                'login_col' => $loginCol,
                'logout_col' => $logoutCol,
                'status_col' => $statusCol
            ];
        }
    }

    return null;
}

function buildActiveUserSubquery($sessionInfo) {
    if (!$sessionInfo) {
        return "NULL AS active_user";
    }

    $table = safeIdentifier($sessionInfo['table']);

    $displayParts = [];
    foreach (['name_col', 'email_col', 'course_col', 'year_col'] as $key) {
        if (!empty($sessionInfo[$key])) {
            $displayParts[] = "NULLIF(s." . safeIdentifier($sessionInfo[$key]) . ", '')";
        }
    }

    if (empty($displayParts)) {
        return "NULL AS active_user";
    }

    $displaySql = "CONCAT_WS(' | ', " . implode(", ", $displayParts) . ")";

    $matchConds = [];
    foreach ($sessionInfo['pc_cols'] as $pcCol) {
        if ($pcCol === 'pc_name' || $pcCol === 'computer_name') {
            $matchConds[] = "(s." . safeIdentifier($pcCol) . " = computers.pc_name AND computers.pc_name <> '')";
        }
        if ($pcCol === 'pc_number' || $pcCol === 'computer_number') {
            $matchConds[] = "(s." . safeIdentifier($pcCol) . " = computers.pc_number AND computers.pc_number <> '')";
        }
        if ($pcCol === 'mac_address') {
            $matchConds[] = "(s." . safeIdentifier($pcCol) . " = computers.mac_address AND computers.mac_address <> '')";
        }
    }

    if (empty($matchConds)) {
        return "NULL AS active_user";
    }

    $activeCond = "1=1";

    if (!empty($sessionInfo['logout_col'])) {
        $logout = "s." . safeIdentifier($sessionInfo['logout_col']);
        $activeCond = "({$logout} IS NULL OR {$logout} = '' OR {$logout} = '0000-00-00 00:00:00')";
    } elseif (!empty($sessionInfo['status_col'])) {
        $status = "LOWER(s." . safeIdentifier($sessionInfo['status_col']) . ")";
        $activeCond = "({$status} IN ('active', 'online', 'logged in', 'login'))";
    }

    $orderSql = "";
    if (!empty($sessionInfo['login_col'])) {
        $orderSql = " ORDER BY s." . safeIdentifier($sessionInfo['login_col']) . " DESC";
    }

    return "(
        SELECT {$displaySql}
        FROM {$table} s
        WHERE {$activeCond}
          AND (" . implode(" OR ", $matchConds) . ")
        {$orderSql}
        LIMIT 1
    ) AS active_user";
}

$activeUserSessionInfo = detectActiveUserTable($conn);
$activeUserSql = buildActiveUserSubquery($activeUserSessionInfo);


/* Auto add needed columns if missing */
$checkAdminMessage = $conn->query("SHOW COLUMNS FROM computers LIKE 'admin_message'");
if ($checkAdminMessage && $checkAdminMessage->num_rows === 0) {
    $conn->query("ALTER TABLE computers ADD COLUMN admin_message TEXT NULL");
}

$checkMessagePending = $conn->query("SHOW COLUMNS FROM computers LIKE 'message_pending'");
if ($checkMessagePending && $checkMessagePending->num_rows === 0) {
    $conn->query("ALTER TABLE computers ADD COLUMN message_pending TINYINT(1) NOT NULL DEFAULT 0");
}

/* Handle Actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'send_message_pc') {
        $computerId = (int)($_POST['computer_id'] ?? 0);
        $adminMessage = trim($_POST['admin_message'] ?? '');

        if ($computerId <= 0) {
            $msg = "Invalid PC selected.";
            $msgType = "error";
        } elseif ($adminMessage === '') {
            $msg = "Message cannot be empty.";
            $msgType = "error";
        } else {
            $stmt = $conn->prepare("UPDATE computers SET admin_message = ?, message_pending = 1 WHERE id = ?");
            $stmt->bind_param('si', $adminMessage, $computerId);

            if ($stmt->execute()) {
                $msg = "Message sent to selected PC.";
                $msgType = "success";
            } else {
                $msg = "Failed to send message.";
                $msgType = "error";
            }
        }
    }

    if ($action === 'send_message_all') {
        $adminMessage = trim($_POST['admin_message_all'] ?? '');

        if ($adminMessage === '') {
            $msg = "Message cannot be empty.";
            $msgType = "error";
        } else {
            $stmt = $conn->prepare("UPDATE computers SET admin_message = ?, message_pending = 1 WHERE status = 'Online'");
            $stmt->bind_param('s', $adminMessage);

            if ($stmt->execute()) {
                $msg = "Message sent to all online PCs.";
                $msgType = "success";
            } else {
                $msg = "Failed to send message to all PCs.";
                $msgType = "error";
            }
        }
    }
}


/* AUTO OFFLINE IF NO HEARTBEAT IN 15 SECONDS */
$conn->query("
    UPDATE computers
    SET status = 'Offline'
    WHERE last_seen IS NULL
       OR last_seen < (NOW() - INTERVAL 15 SECOND)
");

$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

/* Pagination */
$limit = 20;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

/* Count filtered rows for pagination */
$countSql = "SELECT COUNT(*) AS total FROM computers WHERE 1=1";
$countParams = [];
$countTypes = '';

if ($search !== '') {
    $countSql .= " AND (
        pc_name LIKE ? OR
        pc_number LIKE ? OR
        ip_address LIKE ? OR
        mac_address LIKE ?
    )";
    $searchLike = "%{$search}%";
    $countParams[] = $searchLike;
    $countParams[] = $searchLike;
    $countParams[] = $searchLike;
    $countParams[] = $searchLike;
    $countTypes .= 'ssss';
}

if ($statusFilter !== '' && in_array($statusFilter, ['Online', 'Offline'])) {
    $countSql .= " AND status = ?";
    $countParams[] = $statusFilter;
    $countTypes .= 's';
}

$countStmt = $conn->prepare($countSql);

if (!$countStmt) {
    die("Count SQL prepare failed: " . $conn->error);
}

if (!empty($countParams)) {
    $countStmt->bind_param($countTypes, ...$countParams);
}

$countStmt->execute();
$countResult = $countStmt->get_result();
$countRow = $countResult ? $countResult->fetch_assoc() : ['total' => 0];

$totalFiltered = (int)($countRow['total'] ?? 0);
$totalPages = max(1, (int)ceil($totalFiltered / $limit));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

$sql = "SELECT id, pc_name, pc_number, ip_address, mac_address, status, last_seen, created_at, admin_message, message_pending,
        {$activeUserSql}
        FROM computers
        WHERE 1=1";

$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (
        pc_name LIKE ? OR
        pc_number LIKE ? OR
        ip_address LIKE ? OR
        mac_address LIKE ?
    )";
    $searchLike = "%{$search}%";
    $params[] = $searchLike;
    $params[] = $searchLike;
    $params[] = $searchLike;
    $params[] = $searchLike;
    $types .= 'ssss';
}

if ($statusFilter !== '' && in_array($statusFilter, ['Online', 'Offline'])) {
    $sql .= " AND status = ?";
    $params[] = $statusFilter;
    $types .= 's';
}

$sql .= " ORDER BY
            CASE WHEN status = 'Online' THEN 0 ELSE 1 END,
            last_seen DESC,
            pc_name ASC
          LIMIT ? OFFSET ?";

$params[] = $limit;
$params[] = $offset;
$types .= 'ii';

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("SQL prepare failed: " . $conn->error);
}

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$totalRes = $conn->query("SELECT COUNT(*) AS total FROM computers");
$totalRow = $totalRes ? $totalRes->fetch_assoc() : ['total' => 0];
$totalComputers = (int)($totalRow['total'] ?? 0);

$onlineRes = $conn->query("SELECT COUNT(*) AS total_online FROM computers WHERE status='Online'");
$onlineRow = $onlineRes ? $onlineRes->fetch_assoc() : ['total_online' => 0];
$totalOnline = (int)($onlineRow['total_online'] ?? 0);

$offline = $totalComputers - $totalOnline;

function formatLastSeen($value) {
    if (!$value || $value === '0000-00-00 00:00:00') {
        return '—';
    }

    $timestamp = strtotime($value);
    if (!$timestamp) {
        return htmlspecialchars($value);
    }

    return date('M d, Y h:i A', $timestamp);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>DMSF LRC Admin — Computers</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">

<style>
:root {
  --bg: #eef7fd;
  --surface: #ffffff;
  --glass: rgba(255,255,255,0.78);
  --border: rgba(38,148,217,0.16);
  --primary: #2694d9;
  --primary2: #4eaee8;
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

html {
  font-size: clamp(13px, 0.92vw, 16px);
}

body {
  background: var(--bg);
  color: var(--text);
  display: flex;
  min-height: 100vh;
  overflow-x: hidden;
}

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
  transition: width .3s cubic-bezier(.4,0,.2,1), transform .3s cubic-bezier(.4,0,.2,1);
  overflow: hidden;
}

.sidebar.collapsed {
  width: var(--sidebar-collapsed);
}

.sidebar-brand {
  padding: clamp(18px, 2vw, 28px) 22px 20px;
  display: flex;
  align-items: center;
  gap: 14px;
  border-bottom: 1px solid rgba(255,255,255,0.10);
  white-space: nowrap;
}

.brand-icon.brand-logo-box {
  width: 42px;
  height: 42px;
  background: rgba(255,255,255,0.95);
  border-radius: 12px;
  box-shadow: 0 4px 10px rgba(0,0,0,0.18);
  padding: 3px;
  flex-shrink: 0;
}

.sidebar-logo {
  width: 100%;
  height: 100%;
  object-fit: contain;
  display: block;
}

.brand-text h2 {
  font-size: 13.5px;
  font-weight: 800;
  color: #fff;
}

.brand-text span {
  font-size: 10.5px;
  color: rgba(255,255,255,0.65);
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
  z-index: 110;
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
  overflow-y: auto;
}

.nav-label {
  font-size: 10px;
  font-weight: 700;
  color: rgba(255,255,255,0.40);
  letter-spacing: 1.2px;
  padding: 10px 22px 5px;
  text-transform: uppercase;
}

.sidebar.collapsed .nav-label,
.sidebar.collapsed .brand-text,
.sidebar.collapsed .sidebar-footer {
  opacity: 0;
  pointer-events: none;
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

.nav-item:hover,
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
}

.nav-item.logout {
  color: rgba(255,220,220,0.88);
  margin-top: auto;
}

.sidebar-footer {
  padding: 16px 22px;
  border-top: 1px solid rgba(255,255,255,0.10);
}

.sidebar-footer p {
  font-size: 11px;
  color: rgba(255,255,255,0.45);
  line-height: 1.6;
}

.main {
  margin-left: var(--sidebar-w);
  flex: 1;
  min-width: 0;
  min-height: 100vh;
  transition: margin-left .3s;
}

body.collapsed .main {
  margin-left: var(--sidebar-collapsed);
}

.topbar {
  background: var(--glass);
  border-bottom: 1px solid var(--border);
  padding: 0 clamp(16px, 2.3vw, 32px);
  min-height: 64px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  position: sticky;
  top: 0;
  z-index: 50;
  backdrop-filter: blur(12px);
}

.topbar h1 {
  font-size: clamp(16px, 1.5vw, 18px);
  font-weight: 700;
  color: var(--primary);
}

.page-body {
  padding: clamp(16px, 2.4vw, 32px);
  width: 100%;
  max-width: 100%;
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

.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: clamp(12px, 1.4vw, 18px);
  margin-bottom: clamp(18px, 2vw, 28px);
}

.stat-card,
.card {
  background: var(--surface);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  border: 1px solid var(--border);
}

.stat-card {
  padding: clamp(16px, 1.8vw, 22px) clamp(15px, 1.6vw, 20px);
}

.stat-card:hover {
  transform: translateY(-3px);
  box-shadow: var(--shadow-lg);
}

.stat-value {
  font-size: clamp(24px, 2.4vw, 30px);
  font-weight: 800;
  margin-top: 8px;
}

.stat-label {
  font-size: 13px;
  color: var(--muted);
}

.card {
  padding: clamp(16px, 1.9vw, 24px);
}

.filters-card {
  margin-bottom: 22px;
}

.filters-top {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(280px, auto);
  gap: 14px;
  margin-bottom: 14px;
  align-items: start;
}

.control-actions {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
  justify-content: flex-end;
}

.message-all-form {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
  justify-content: flex-end;
}

.message-all-form input {
  height: 44px;
  width: min(420px, 42vw);
  min-width: 240px;
  padding: 0 14px;
  border: 1px solid #d1d5db;
  border-radius: 12px;
  font-size: 14px;
}

.message-all-btn,
.filter-btn,
.message-btn {
  border: none;
  border-radius: 12px;
  font-size: 13px;
  font-weight: 800;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  white-space: nowrap;
}

.message-all-btn {
  height: 44px;
  padding: 0 18px;
  background: #2563eb;
  color: #fff;
}

.message-all-btn:hover {
  background: #1d4ed8;
}

.filters-form {
  display: grid;
  grid-template-columns: minmax(220px, 1fr) minmax(150px, 220px) auto auto;
  gap: 12px;
  align-items: center;
}

.filters-form input,
.filters-form select {
  height: 44px;
  padding: 0 14px;
  border: 1px solid #d1d5db;
  border-radius: 12px;
  font-size: 14px;
  background: #fff;
  outline: none;
  width: 100%;
  min-width: 0;
}

.filters-form button,
.filters-form a {
  height: 44px;
  padding: 0 18px;
  border-radius: 12px;
  font-size: 14px;
  font-weight: 700;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  white-space: nowrap;
}

.filters-form button {
  border: none;
  background: linear-gradient(135deg,var(--primary),var(--primary2));
  color: #fff;
}

.filters-form a {
  background: #e5e7eb;
  color: #111827;
}

.table-card {
  padding: 0;
  overflow: hidden;
}

.table-head {
  padding: clamp(16px, 1.8vw, 20px) clamp(16px, 2vw, 24px);
  border-bottom: 1px solid #edf2f7;
}

.table-title {
  font-size: clamp(15px, 1.4vw, 16px);
  font-weight: 700;
}

.table-subtitle {
  font-size: 12px;
  color: var(--muted);
  margin-top: 4px;
}

.table-wrap {
  overflow-x: hidden;
  width: 100%;
}

.table-wrap::-webkit-scrollbar {
  height: 10px;
}

.table-wrap::-webkit-scrollbar-thumb {
  background: #bfdbfe;
  border-radius: 999px;
}

table {
  width: 100%;
  table-layout: fixed;
  border-collapse: collapse;
}

thead {
  background: #eff6ff;
}

thead th {
  text-align: left;
  padding: 14px 12px;
  font-size: 13px;
  color: #1e3a8a;
  border-bottom: 1px solid #dbeafe;
  white-space: nowrap;
}

tbody td {
  padding: 13px 12px;
  border-bottom: 1px solid #f1f5f9;
  font-size: 13px;
  vertical-align: middle;
}

thead th,
tbody td {
  white-space: normal;
  word-break: break-word;
  overflow-wrap: anywhere;
}

tbody tr:hover {
  background: #f8fbff;
}

/* Column auto-fit sizing */
th:nth-child(1), td:nth-child(1) { width: 11%; }
th:nth-child(2), td:nth-child(2) { width: 8%; }
th:nth-child(3), td:nth-child(3) { width: 10%; }
th:nth-child(4), td:nth-child(4) { width: 12%; }
th:nth-child(5), td:nth-child(5) { width: 8%; }
th:nth-child(6), td:nth-child(6) { width: 16%; }
th:nth-child(7), td:nth-child(7) { width: 9%; }
th:nth-child(8), td:nth-child(8) { width: 10%; }
th:nth-child(9), td:nth-child(9) { width: 9%; }
th:nth-child(10), td:nth-child(10) { width: 17%; }

.status-badge,
.signal-badge,
.message-badge {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 7px 12px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 800;
  white-space: nowrap;
}

.status-online {
  background: #dcfce7;
  color: #166534;
}

.status-offline {
  background: #f3f4f6;
  color: #4b5563;
}

.signal-badge {
  background: #fff7ed;
  color: #c2410c;
}

.message-badge {
  background: #dbeafe;
  color: #1d4ed8;
}

.user-badge {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  max-width: 100%;
  padding: 7px 12px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 800;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  background: #ecfdf5;
  color: #047857;
}


.dot {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  display: inline-block;
  flex-shrink: 0;
}

.dot-online {
  background: #22c55e;
}

.dot-offline {
  background: #9ca3af;
}

.small-muted {
  color: #6b7280;
  font-size: 12px;
}

.pc-name {
  font-weight: 700;
  color: #1f2937;
}

.action-box {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-width: 230px;
}

.action-form {
  display: flex;
  gap: 8px;
  align-items: center;
  flex-wrap: wrap;
}

.action-form textarea {
  width: 100%;
  min-width: 0;
  min-height: 38px;
  max-height: 80px;
  resize: vertical;
  padding: 8px 10px;
  border: 1px solid #d1d5db;
  border-radius: 10px;
  font-family: inherit;
  font-size: 12px;
}

.message-btn {
  padding: 9px 13px;
  background: #dbeafe;
  color: #1d4ed8;
}

.message-btn:hover {
  background: #bfdbfe;
}

.message-btn:disabled {
  background: #f3f4f6;
  color: #9ca3af;
  cursor: not-allowed;
}


.pagination {
  padding: 20px;
  display: flex;
  justify-content: center;
  gap: 8px;
  flex-wrap: wrap;
  border-top: 1px solid #edf2f7;
}

.pagination a,
.pagination span {
  min-width: 42px;
  height: 40px;
  padding: 0 13px;
  border-radius: 10px;
  text-decoration: none;
  font-size: 13px;
  font-weight: 800;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.pagination a {
  background: #e5e7eb;
  color: #111827;
}

.pagination a:hover {
  background: #dbeafe;
  color: #1d4ed8;
}

.pagination .active-page {
  background: #2694d9;
  color: #fff;
}

.pagination .disabled-page {
  background: #f3f4f6;
  color: #9ca3af;
}

.pagination-info {
  padding: 0 20px 18px;
  text-align: center;
  color: #6b7280;
  font-size: 12px;
}

.empty-state {
  padding: 56px 20px;
  text-align: center;
}

.empty-state i {
  font-size: 34px;
  color: #bfd0e1;
  margin-bottom: 10px;
}

.empty-state h3 {
  font-size: 18px;
  color: #334155;
  margin-bottom: 6px;
}

.empty-state p {
  font-size: 14px;
  color: #64748b;
}

@media (max-width: 1280px){
  body:not(.collapsed) .sidebar {
    width: var(--sidebar-collapsed);
  }

  body:not(.collapsed) .main {
    margin-left: var(--sidebar-collapsed);
  }

  body:not(.collapsed) .sidebar .nav-label,
  body:not(.collapsed) .sidebar .brand-text,
  body:not(.collapsed) .sidebar .sidebar-footer {
    opacity: 0;
    pointer-events: none;
  }
}

@media (max-width: 1100px){
  .filters-top {
    grid-template-columns: 1fr;
  }

  .control-actions,
  .message-all-form {
    justify-content: flex-start;
    width: 100%;
  }

  .message-all-form input {
    width: min(100%, 520px);
  }

  .filters-form {
    grid-template-columns: 1fr 180px auto auto;
  }
}

@media (max-width: 900px){
  .sidebar {
    width: var(--sidebar-collapsed);
  }

  .sidebar .nav-label,
  .sidebar .brand-text,
  .sidebar .sidebar-footer {
    opacity: 0;
    pointer-events: none;
  }

  .main,
  body.collapsed .main {
    margin-left: var(--sidebar-collapsed);
  }

  .sidebar-toggle {
    display: none;
  }

  .topbar {
    align-items: flex-start;
    flex-direction: column;
    justify-content: center;
    padding-top: 10px;
    padding-bottom: 10px;
  }

  .filters-form {
    grid-template-columns: 1fr 1fr;
  }

  .filters-form button,
  .filters-form a {
    width: 100%;
  }
}

@media (max-width: 640px){
  html {
    font-size: 13px;
  }

  .sidebar {
    width: 58px;
  }

  .main,
  body.collapsed .main {
    margin-left: 58px;
  }

  .sidebar-brand {
    padding-left: 8px;
    padding-right: 8px;
    justify-content: center;
  }

  .brand-icon.brand-logo-box {
    width: 38px;
    height: 38px;
  }

  .nav-item {
    padding: 10px 15px;
    justify-content: center;
  }

  .nav-item span:not(.icon) {
    display: none;
  }

  .nav-item .icon {
    width: 28px;
  }

  .page-body {
    padding: 14px;
  }

  .stats-grid {
    grid-template-columns: 1fr;
  }

  .message-all-form,
  .control-actions,
  .filters-form,
  .action-form {
    display: grid;
    grid-template-columns: 1fr;
    width: 100%;
  }

  .message-all-form input,
  .action-form textarea {
    width: 100%;
    min-width: 0;
  }

  .message-all-btn,
  .message-btn {
    width: 100%;
    min-height: 42px;
  }
}


/* ===== RESPONSIVE AUTO-ADJUST FIX ===== */
@media (min-width: 1400px){
  .page-body{max-width:1600px;margin:0 auto;}
  .stats-grid{grid-template-columns:repeat(3,minmax(0,1fr));}
}

@media (max-width: 1280px){
  .sidebar{width:var(--sidebar-collapsed);}
  .main{margin-left:var(--sidebar-collapsed);}
  .sidebar .nav-label,
  .sidebar .brand-text,
  .sidebar .sidebar-footer{opacity:0;pointer-events:none;}
}

@media (max-width: 1024px){
  .filters-top{grid-template-columns:1fr;}
  .control-actions,.message-all-form{justify-content:flex-start;width:100%;}
  .message-all-form input{width:100%;min-width:0;flex:1 1 260px;}
  .filters-form{grid-template-columns:1fr 180px;}
  .filters-form button,.filters-form a{width:100%;}
  .action-form{align-items:stretch;}
}

@media (max-width: 768px){
  html{font-size:13px;}
  .sidebar{width:64px;}
  .main,body.collapsed .main{margin-left:64px;}
  .sidebar-toggle{display:none;}
  .sidebar-brand{padding:14px 8px;justify-content:center;}
  .brand-icon.brand-logo-box{width:40px;height:40px;}
  .nav-item{padding:11px 0;justify-content:center;}
  .nav-item span:not(.icon),
  .sidebar .nav-label,
  .sidebar .brand-text,
  .sidebar .sidebar-footer{display:none;}
  .nav-item .icon{width:100%;}
  .topbar{min-height:auto;padding:14px 16px;align-items:flex-start;flex-direction:column;}
  .page-body{padding:14px;}
  .stats-grid{grid-template-columns:1fr;}
  .filters-form{grid-template-columns:1fr;}
  .message-all-form,.action-form{display:grid;grid-template-columns:1fr;width:100%;}
  .message-all-form input,.action-form textarea{width:100%;min-width:0;}
  .message-all-btn,.message-btn{width:100%;min-height:42px;}
  .table-head{padding:14px;}
}

@media (max-width: 480px){
  body{display:block;padding-bottom:70px;}
  .sidebar{
    width:100%;
    height:64px;
    min-height:64px;
    top:auto;
    bottom:0;
    left:0;
    right:0;
    flex-direction:row;
    z-index:999;
  }
  .sidebar-brand,.sidebar-toggle,.sidebar-footer,.nav-label{display:none!important;}
  .sidebar-nav{
    padding:0;
    width:100%;
    flex-direction:row;
    align-items:center;
    justify-content:space-around;
    overflow-x:auto;
    gap:0;
  }
  .nav-item{
    flex:1 0 54px;
    height:64px;
    padding:0;
    justify-content:center;
    margin-top:0!important;
  }
  .nav-item.active::before{
    left:12px;
    right:12px;
    top:auto;
    bottom:0;
    width:auto;
    height:3px;
    border-radius:3px 3px 0 0;
  }
  .main,body.collapsed .main{margin-left:0;min-height:calc(100vh - 64px);}
  .topbar{position:relative;border-radius:0;}
  .topbar h1{font-size:16px;}
  .stats-grid{gap:10px;}
  .stat-card{padding:14px;}
  .stat-value{font-size:24px;}
  .card{border-radius:12px;}
  .filters-card{padding:14px;}
  .filters-top{gap:12px;}
  .table-wrap{border-radius:0;}
}


@media (max-width: 768px){
  th:nth-child(3), td:nth-child(3),
  th:nth-child(4), td:nth-child(4),
  th:nth-child(9), td:nth-child(9) { display:none; }
  th:nth-child(1), td:nth-child(1) { width: 16%; }
  th:nth-child(2), td:nth-child(2) { width: 12%; }
  th:nth-child(5), td:nth-child(5) { width: 13%; }
  th:nth-child(6), td:nth-child(6) { width: 22%; }
  th:nth-child(7), td:nth-child(7) { width: 13%; }
  th:nth-child(8), td:nth-child(8) { width: 12%; }
  th:nth-child(10), td:nth-child(10) { width: 12%; }
  thead th, tbody td { padding: 10px 7px; font-size: 11px; }
  .status-badge, .message-badge, .user-badge { padding: 6px 8px; font-size: 10px; }
}

@media (max-width: 480px){
  th:nth-child(2), td:nth-child(2),
  th:nth-child(7), td:nth-child(7),
  th:nth-child(8), td:nth-child(8) { display:none; }
  th:nth-child(1), td:nth-child(1) { width: 24%; }
  th:nth-child(5), td:nth-child(5) { width: 18%; }
  th:nth-child(6), td:nth-child(6) { width: 30%; }
  th:nth-child(10), td:nth-child(10) { width: 28%; }
  .action-form textarea { min-height: 34px; }
  .message-btn { padding: 8px 10px; font-size: 11px; }
}

</style>
</head>
<body>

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

    <a href="dashboard.php" class="nav-item">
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

    <a href="computers.php" class="nav-item active">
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

<div class="main" id="main">
  <div class="topbar">
    <h1><i class="fa-solid fa-computer" style="font-size:16px;margin-right:8px;opacity:.7"></i>Computers</h1>
    <div style="font-size:13px;color:var(--muted)">
      <?= date('l, F j, Y') ?>
    </div>
  </div>

  <div class="page-body">

    <?php if ($msg): ?>
      <div class="alert <?= htmlspecialchars($msgType) ?>">
        <i class="fa-solid <?= $msgType === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
        <?= htmlspecialchars($msg) ?>
      </div>
    <?php endif; ?>

    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-label">Total Computers</div>
        <div class="stat-value"><?= $totalComputers ?></div>
      </div>

      <div class="stat-card">
        <div class="stat-label">Online</div>
        <div class="stat-value"><?= $totalOnline ?></div>
      </div>

      <div class="stat-card">
        <div class="stat-label">Offline</div>
        <div class="stat-value"><?= $offline ?></div>
      </div>
    </div>

    <div class="card filters-card">
      <div class="filters-top">
        <div>
          <strong style="font-size:15px;color:var(--text)">PC Controls</strong>
          <div style="font-size:12px;color:var(--muted);margin-top:3px;">
            Send notification messages to one PC or all online PCs.
          </div>
        </div>

        <div class="control-actions">
          <form method="POST" class="message-all-form" onsubmit="return confirm('Send this message to ALL online PCs?');">
            <input type="hidden" name="action" value="send_message_all">
            <input type="text" name="admin_message_all" placeholder="Message to all online PCs..." required>
            <button type="submit" class="message-all-btn">
              <i class="fa-solid fa-paper-plane"></i>
              Send All
            </button>
          </form>
        </div>
      </div>

      <form method="GET" class="filters-form">
        <input type="text" name="search" placeholder="Search PC name, number, IP, MAC..." value="<?= htmlspecialchars($search) ?>">

        <select name="status">
          <option value="">All Status</option>
          <option value="Online" <?= $statusFilter === 'Online' ? 'selected' : '' ?>>Online</option>
          <option value="Offline" <?= $statusFilter === 'Offline' ? 'selected' : '' ?>>Offline</option>
        </select>

        <button type="submit">Search</button>
        <a href="computers.php">Reload Search</a>
      </form>
    </div>

    <div class="card table-card">
      <div class="table-head">
        <div class="table-title">Registered Computers</div>
        <div class="table-subtitle">
          Showing <?= $totalFiltered > 0 ? ($offset + 1) : 0 ?> - <?= min($offset + $limit, $totalFiltered) ?> of <?= $totalFiltered ?> records
        </div>
      </div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>PC Name</th>
              <th>PC Number</th>
              <th>IP Address</th>
              <th>MAC Address</th>
              <th>Status</th>
              <th>Logged-in User</th>
              <th>Message Signal</th>
              <th>Last Seen</th>
              <th>Added</th>
              <th>Action</th>
            </tr>
          </thead>

          <tbody>
          <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
              <tr>
                <td class="pc-name"><?= htmlspecialchars($row['pc_name']) ?></td>
                <td><?= htmlspecialchars($row['pc_number'] ?: '—') ?></td>
                <td><?= htmlspecialchars($row['ip_address'] ?: '—') ?></td>
                <td><?= htmlspecialchars($row['mac_address'] ?: '—') ?></td>

                <td>
                  <?php if ($row['status'] === 'Online'): ?>
                    <span class="status-badge status-online">
                      <span class="dot dot-online"></span> Online
                    </span>
                  <?php else: ?>
                    <span class="status-badge status-offline">
                      <span class="dot dot-offline"></span> Offline
                    </span>
                  <?php endif; ?>
                </td>

                <td>
                  <?php if (!empty($row['active_user'])): ?>
                    <span class="user-badge">
                      <i class="fa-solid fa-user-check"></i>
                      <?= htmlspecialchars($row['active_user']) ?>
                    </span>
                  <?php else: ?>
                    <span class="small-muted">No active user</span>
                  <?php endif; ?>
                </td>

                <td>
                  <?php if ((int)$row['message_pending'] === 1): ?>
                    <span class="message-badge">
                      <i class="fa-solid fa-envelope"></i> Pending
                    </span>
                  <?php else: ?>
                    <span class="small-muted">None</span>
                  <?php endif; ?>
                </td>

                <td><?= formatLastSeen($row['last_seen']) ?></td>

                <td class="small-muted">
                  <?= !empty($row['created_at']) ? date('M d, Y h:i A', strtotime($row['created_at'])) : '—' ?>
                </td>

                <td>
                  <div class="action-box">
                    <form method="POST" class="action-form" onsubmit="return confirm('Send this message to this PC?');">
                      <input type="hidden" name="action" value="send_message_pc">
                      <input type="hidden" name="computer_id" value="<?= (int)$row['id'] ?>">
                      <textarea name="admin_message" placeholder="Type message..." required></textarea>
                      <button type="submit" class="message-btn" <?= $row['status'] !== 'Online' ? 'disabled' : '' ?>>
                        <i class="fa-solid fa-paper-plane"></i>
                        Send
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endwhile; ?>
          <?php else: ?>
            <tr>
              <td colspan="10" style="padding:0;">
                <div class="empty-state">
                  <i class="fa-solid fa-computer"></i>
                  <h3>No computers found</h3>
                  <p>There are no computer records stored in the system at this time.</p>
                </div>
              </td>
            </tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>

      <?php if ($totalFiltered > 0): ?>
        <div class="pagination">
          <?php if ($page > 1): ?>
            <a href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($statusFilter) ?>">Prev</a>
          <?php else: ?>
            <span class="disabled-page">Prev</span>
          <?php endif; ?>

          <?php
            $startPage = max(1, $page - 2);
            $endPage = min($totalPages, $page + 2);

            if ($startPage > 1) {
                echo '<a href="?page=1&search=' . urlencode($search) . '&status=' . urlencode($statusFilter) . '">1</a>';
                if ($startPage > 2) {
                    echo '<span class="disabled-page">...</span>';
                }
            }

            for ($i = $startPage; $i <= $endPage; $i++):
          ?>
              <?php if ($i == $page): ?>
                <span class="active-page"><?= $i ?></span>
              <?php else: ?>
                <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($statusFilter) ?>"><?= $i ?></a>
              <?php endif; ?>
          <?php endfor; ?>

          <?php
            if ($endPage < $totalPages) {
                if ($endPage < $totalPages - 1) {
                    echo '<span class="disabled-page">...</span>';
                }
                echo '<a href="?page=' . $totalPages . '&search=' . urlencode($search) . '&status=' . urlencode($statusFilter) . '">' . $totalPages . '</a>';
            }
          ?>

          <?php if ($page < $totalPages): ?>
            <a href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($statusFilter) ?>">Next</a>
          <?php else: ?>
            <span class="disabled-page">Next</span>
          <?php endif; ?>
        </div>

        <div class="pagination-info">
          Page <?= $page ?> of <?= $totalPages ?> · 20 computers per page
        </div>
      <?php endif; ?>
    </div>

  </div>
</div>

<script>
const sidebar = document.getElementById('sidebar');
const body = document.body;
const sidebarToggle = document.getElementById('sidebarToggle');

function autoAdjustLayout() {
  if (!sidebar) return;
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

if (sidebarToggle) {
  sidebarToggle.addEventListener('click', () => {
    sidebar.classList.toggle('collapsed');
    body.classList.toggle('collapsed');
  });
}
</script>

</body>
</html>