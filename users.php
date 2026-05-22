<?php
require_once 'db.php';

$msg = $msgType = '';

// Make sure needed columns exist before actions run
$checkNeedsYearUpdate = $conn->query("SHOW COLUMNS FROM students LIKE 'needs_year_update'");
if ($checkNeedsYearUpdate && $checkNeedsYearUpdate->num_rows === 0) {
    $conn->query("ALTER TABLE students ADD COLUMN needs_year_update TINYINT(1) NOT NULL DEFAULT 0");
}

// Detect if created_at exists
$hasCreatedAt = false;
$checkCreatedAt = $conn->query("SHOW COLUMNS FROM students LIKE 'created_at'");
if ($checkCreatedAt && $checkCreatedAt->num_rows > 0) {
    $hasCreatedAt = true;
}

// Course / User Type options
$courseOptions = [
    'Dentistry',
    'Nursing',
    'Midwifery',
    'Biology',
    'GraduateSchool',
    'Medicine',
    'AP Med',
    'Admin Staff',
    'Faculty',
    'Guest'
];

$noYearLevelOptions = [
    'Admin Staff',
    'Faculty',
    'Guest'
];

$yearLevelOptions = [
    '1st Year',
    '2nd Year',
    '3rd Year',
    '4th Year',
    '5th Year',
    '6th Year'
];

function normalizeName(string $value): string {
    $value = trim($value);
    $value = preg_replace('/\s+/', ' ', $value);
    return $value;
}

function normalizeHeader(string $value): string {
    $value = preg_replace('/^\xEF\xBB\xBF/', '', $value);
    $value = trim($value);
    $value = preg_replace('/\s+/', ' ', $value);
    return strtolower($value);
}

function requiresYearLevel(string $course, array $noYearLevelOptions): bool {
    return !in_array($course, $noYearLevelOptions, true);
}

// ── Add / Edit / Delete / Import / Year Update Request ────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $first_name = normalizeName($_POST['first_name'] ?? '');
        $last_name  = normalizeName($_POST['last_name'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $course     = trim($_POST['course'] ?? '');
        $year_level = trim($_POST['year_level'] ?? '');

        $full_name = trim($first_name . ' ' . $last_name);

        if ($first_name === '' || $last_name === '' || $email === '' || $course === '') {
            $msg = "First name, last name, email, and course/user type are required.";
            $msgType = 'error';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $msg = "Invalid email address format.";
            $msgType = 'error';
        } elseif (!in_array($course, $courseOptions, true)) {
            $msg = "Invalid course or user type selected.";
            $msgType = 'error';
        } elseif (requiresYearLevel($course, $noYearLevelOptions) && $year_level === '') {
            $msg = "Year level is required for student courses.";
            $msgType = 'error';
        } elseif ($year_level !== '' && !in_array($year_level, $yearLevelOptions, true)) {
            $msg = "Invalid year level selected.";
            $msgType = 'error';
        } else {
            if (!requiresYearLevel($course, $noYearLevelOptions)) {
                $year_level = '';
            }

            $chk = $conn->prepare("SELECT id FROM students WHERE email = ?");
            $chk->bind_param('s', $email);
            $chk->execute();
            $chk->store_result();

            if ($chk->num_rows > 0) {
                $msg = "Email already exists.";
                $msgType = 'error';
            } else {
                $stmt = $conn->prepare("INSERT INTO students (email, full_name, course, year_level) VALUES (?,?,?,?)");
                $stmt->bind_param('ssss', $email, $full_name, $course, $year_level);

                if ($stmt->execute()) {
                    $msg = "User added successfully.";
                    $msgType = 'success';
                } else {
                    $msg = "Error: " . $stmt->error;
                    $msgType = 'error';
                }
            }
        }
    }

    if ($action === 'edit') {
        $id         = (int)($_POST['id'] ?? 0);
        $first_name = normalizeName($_POST['first_name'] ?? '');
        $last_name  = normalizeName($_POST['last_name'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $course     = trim($_POST['course'] ?? '');
        $year_level = trim($_POST['year_level'] ?? '');

        $full_name = trim($first_name . ' ' . $last_name);

        if ($first_name === '' || $last_name === '' || $email === '' || $course === '') {
            $msg = "First name, last name, email, and course/user type are required.";
            $msgType = 'error';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $msg = "Invalid email address format.";
            $msgType = 'error';
        } elseif (!in_array($course, $courseOptions, true)) {
            $msg = "Invalid course or user type selected.";
            $msgType = 'error';
        } elseif (requiresYearLevel($course, $noYearLevelOptions) && $year_level === '') {
            $msg = "Year level is required for student courses.";
            $msgType = 'error';
        } elseif ($year_level !== '' && !in_array($year_level, $yearLevelOptions, true)) {
            $msg = "Invalid year level selected.";
            $msgType = 'error';
        } else {
            if (!requiresYearLevel($course, $noYearLevelOptions)) {
                $year_level = '';
            }

            $chk = $conn->prepare("SELECT id FROM students WHERE email = ? AND id != ?");
            $chk->bind_param('si', $email, $id);
            $chk->execute();
            $chk->store_result();

            if ($chk->num_rows > 0) {
                $msg = "Email already exists for another user.";
                $msgType = 'error';
            } else {
                $stmt = $conn->prepare("UPDATE students SET email=?, full_name=?, course=?, year_level=? WHERE id=?");
                $stmt->bind_param('ssssi', $email, $full_name, $course, $year_level, $id);

                if ($stmt->execute()) {
                    $msg = "User updated successfully.";
                    $msgType = 'success';
                } else {
                    $msg = "Error: " . $stmt->error;
                    $msgType = 'error';
                }
            }
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);

        if ($id <= 0) {
            $msg = "Invalid user selected for delete.";
            $msgType = 'error';
        } else {
            $stmt = $conn->prepare("DELETE FROM students WHERE id=?");
            $stmt->bind_param('i', $id);

            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    $msg = "User deleted.";
                    $msgType = 'success';
                } else {
                    $msg = "User not found or already deleted.";
                    $msgType = 'error';
                }
            } else {
                $msg = "Delete failed: " . $stmt->error;
                $msgType = 'error';
            }
        }
    }

    if ($action === 'toggle_year_update') {
        $id = (int)($_POST['id'] ?? 0);
        $newStatus = (int)($_POST['new_status'] ?? 0);

        $stmt = $conn->prepare("UPDATE students SET needs_year_update=? WHERE id=?");
        $stmt->bind_param('ii', $newStatus, $id);

        if ($stmt->execute()) {
            $msg = $newStatus ? "Year update request set successfully." : "Year update request cleared successfully.";
            $msgType = 'success';
        } else {
            $msg = "Failed to update year update status.";
            $msgType = 'error';
        }
    }

    if ($action === 'bulk_toggle_year_update') {
        $bulkCourse = trim($_POST['bulk_course'] ?? '');
        $bulkYear = trim($_POST['bulk_year'] ?? '');
        $newStatus = (int)($_POST['new_status'] ?? 0);

        $where = [];
        $params = [];
        $types = '';

        if ($bulkCourse !== '') {
            if (!in_array($bulkCourse, $courseOptions, true) || in_array($bulkCourse, $noYearLevelOptions, true)) {
                $msg = "Invalid course selected for bulk year update.";
                $msgType = 'error';
            } else {
                $where[] = "course = ?";
                $params[] = $bulkCourse;
                $types .= 's';
            }
        }

        if ($msgType !== 'error' && $bulkYear !== '') {
            if (!in_array($bulkYear, $yearLevelOptions, true)) {
                $msg = "Invalid year level selected for bulk update.";
                $msgType = 'error';
            } else {
                $where[] = "year_level = ?";
                $params[] = $bulkYear;
                $types .= 's';
            }
        }

        if ($msgType !== 'error') {
            if (empty($where)) {
                $msg = "Please choose at least one filter for bulk update.";
                $msgType = 'error';
            } else {
                $sql = "UPDATE students SET needs_year_update=? WHERE " . implode(' AND ', $where);
                $stmt = $conn->prepare($sql);

                if (!$stmt) {
                    $msg = "Bulk update prepare failed: " . $conn->error;
                    $msgType = 'error';
                } else {
                    $bindTypes = 'i' . $types;
                    $bindValues = array_merge([$newStatus], $params);
                    $stmt->bind_param($bindTypes, ...$bindValues);

                    if ($stmt->execute()) {
                        $affected = $stmt->affected_rows;
                        if ($affected > 0) {
                            $msg = ($newStatus ? "Requested year update for" : "Cleared year update request for") . " {$affected} user(s) successfully.";
                            $msgType = 'success';
                        } else {
                            $msg = "No matching users were changed.";
                            $msgType = 'error';
                        }
                    } else {
                        $msg = "Bulk update failed: " . $stmt->error;
                        $msgType = 'error';
                    }
                }
            }
        }
    }

    if ($action === 'import_csv') {
        $file = $_FILES['csv_file'] ?? null;

        if ($file && $file['error'] === 0) {
            $handle = fopen($file['tmp_name'], 'r');

            if ($handle) {
                $header = fgetcsv($handle);

                if ($header && isset($header[0])) {
                    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
                }

                if (!$header || count($header) < 5) {
                    $msg = "Invalid CSV header format.";
                    $msgType = 'error';
                } else {
                    $normalizedHeader = [];
                    foreach ($header as $index => $col) {
                        $key = normalizeHeader((string)$col);
                        $normalizedHeader[$key] = $index;
                    }

                    $requiredHeaders = [
                        'first name [required]',
                        'last name [required]',
                        'email address [required]',
                        'course',
                        'yearlevel'
                    ];

                    $missingHeaders = [];
                    foreach ($requiredHeaders as $requiredHeader) {
                        if (!isset($normalizedHeader[$requiredHeader])) {
                            $missingHeaders[] = $requiredHeader;
                        }
                    }

                    if (!empty($missingHeaders)) {
                        $msg = "Missing required CSV header(s): " . implode(', ', $missingHeaders);
                        $msgType = 'error';
                    } else {
                        $added = 0;
                        $skipped = 0;

                        $stmt = $conn->prepare("INSERT IGNORE INTO students (email, full_name, course, year_level) VALUES (?,?,?,?)");

                        while (($row = fgetcsv($handle)) !== false) {
                            $first_name = normalizeName($row[$normalizedHeader['first name [required]']] ?? '');
                            $last_name  = normalizeName($row[$normalizedHeader['last name [required]']] ?? '');
                            $email      = trim($row[$normalizedHeader['email address [required]']] ?? '');
                            $course     = trim($row[$normalizedHeader['course']] ?? '');
                            $year_level = trim($row[$normalizedHeader['yearlevel']] ?? '');

                            if ($first_name === '' || $last_name === '' || $email === '' || $course === '') {
                                $skipped++;
                                continue;
                            }

                            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                                $skipped++;
                                continue;
                            }

                            if (!in_array($course, $courseOptions, true)) {
                                $skipped++;
                                continue;
                            }

                            if (!requiresYearLevel($course, $noYearLevelOptions)) {
                                $year_level = '';
                            }

                            if (requiresYearLevel($course, $noYearLevelOptions) && $year_level === '') {
                                $skipped++;
                                continue;
                            }

                            if ($year_level !== '' && !in_array($year_level, $yearLevelOptions, true)) {
                                $skipped++;
                                continue;
                            }

                            $full_name = trim($first_name . ' ' . $last_name);

                            $stmt->bind_param('ssss', $email, $full_name, $course, $year_level);
                            $stmt->execute();

                            if ($stmt->affected_rows > 0) {
                                $added++;
                            } else {
                                $skipped++;
                            }
                        }

                        $msg = "Import done: {$added} added, {$skipped} skipped (duplicates or invalid rows).";
                        $msgType = 'success';
                    }
                }

                fclose($handle);
            } else {
                $msg = "Unable to read the uploaded CSV file.";
                $msgType = 'error';
            }
        } else {
            $msg = "No valid file uploaded.";
            $msgType = 'error';
        }
    }
}

// ── Fetch users with search + filters + sort + pagination ──────────────────
$search       = trim($_GET['q'] ?? '');
$filterCourse = trim($_GET['course_filter'] ?? '');
$filterYear   = trim($_GET['year_filter'] ?? '');
$sortBy       = trim($_GET['sort_by'] ?? '');
$sortOrder    = strtolower(trim($_GET['sort_order'] ?? 'asc'));

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 100;
$offset = ($page - 1) * $limit;

if (!in_array($sortOrder, ['asc', 'desc'], true)) {
    $sortOrder = 'asc';
}

$whereParts = [];
$params = [];
$types = '';

if ($search !== '') {
    $whereParts[] = "(full_name LIKE ? OR email LIKE ? OR course LIKE ? OR year_level LIKE ?)";
    $like = "%{$search}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'ssss';
}

if ($filterCourse !== '') {
    $whereParts[] = "course = ?";
    $params[] = $filterCourse;
    $types .= 's';
}

if ($filterYear !== '') {
    $whereParts[] = "year_level = ?";
    $params[] = $filterYear;
    $types .= 's';
}

$whereSql = $whereParts ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

$sortableColumns = [
    'full_name'  => 'full_name',
    'email'      => 'email',
    'course'     => 'course',
    'year_level' => 'year_level',
];

if ($hasCreatedAt) {
    $sortableColumns['registered'] = 'created_at';
} else {
    $sortableColumns['registered'] = 'id';
}

if (isset($sortableColumns[$sortBy])) {
    $orderBy = "ORDER BY {$sortableColumns[$sortBy]} " . strtoupper($sortOrder) . ", id DESC";
} else {
    $orderBy = $hasCreatedAt ? 'ORDER BY created_at DESC' : 'ORDER BY id DESC';
}

$countSql = "SELECT COUNT(*) as total FROM students $whereSql";
$countStmt = $conn->prepare($countSql);
if (!$countStmt) {
    die("Count SQL prepare failed: " . $conn->error);
}
if ($types !== '') {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$totalFiltered = (int)$countStmt->get_result()->fetch_assoc()['total'];
$totalPages = max(1, (int)ceil($totalFiltered / $limit));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

$sql = "SELECT * FROM students $whereSql $orderBy LIMIT ? OFFSET ?";

if ($types !== '') {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        die("Users SQL prepare failed: " . $conn->error);
    }
    $bindParams = array_merge($params, [$limit, $offset]);
    $stmt->bind_param($types . 'ii', ...$bindParams);
} else {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        die("Users SQL prepare failed: " . $conn->error);
    }
    $stmt->bind_param('ii', $limit, $offset);
}

$stmt->execute();
$students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$totalStudents = (int)$conn->query("SELECT COUNT(*) c FROM students")->fetch_assoc()['c'];

function buildSortUrl($column) {
    $currentSortBy = $_GET['sort_by'] ?? '';
    $currentSortOrder = strtolower($_GET['sort_order'] ?? 'asc');

    $nextOrder = 'asc';
    if ($currentSortBy === $column && $currentSortOrder === 'asc') {
        $nextOrder = 'desc';
    }

    $params = $_GET;
    $params['sort_by'] = $column;
    $params['sort_order'] = $nextOrder;
    $params['page'] = 1;

    return 'users.php?' . http_build_query($params);
}

function getSortIcon($column) {
    $currentSortBy = $_GET['sort_by'] ?? '';
    $currentSortOrder = strtolower($_GET['sort_order'] ?? 'asc');

    if ($currentSortBy === $column) {
        return $currentSortOrder === 'asc' ? 'fa-sort-up' : 'fa-sort-down';
    }

    return 'fa-sort';
}

$startRow = $totalFiltered > 0 ? $offset + 1 : 0;
$endRow   = $totalFiltered > 0 ? min($offset + $limit, $totalFiltered) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>DMSF LRC Admin — Users</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<style>
:root{
  --bg:#eef7fd;
  --surface:#ffffff;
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
  --shadow-lg:0 8px 40px rgba(38,148,217,0.18);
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

.sidebar-logo{
  width:100%;
  height:100%;
  object-fit:contain;
  display:block;
}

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
.nav-item.logout{
  color:rgba(255,220,220,.88);
  margin-top:auto
}
.nav-item.logout:hover{color:#fff;background:rgba(255,255,255,.10)}
.sidebar-footer{padding:16px 22px;border-top:1px solid rgba(255,255,255,.10);white-space:nowrap}
.sidebar-footer p{font-size:11px;color:rgba(255,255,255,.45);line-height:1.6}

.main{margin-left:var(--sidebar-w);flex:1;transition:margin-left .3s cubic-bezier(.4,0,.2,1);min-height:100vh}
body.collapsed .main{margin-left:var(--sidebar-collapsed)}

.topbar{background:var(--glass);backdrop-filter:blur(16px);-webkit-backdrop-filter:blur(16px);border-bottom:1px solid var(--border);padding:0 32px;height:66px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:50}
.topbar h1{font-size:18px;font-weight:700;background:linear-gradient(90deg,var(--primary),var(--primary2));-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.topbar-right{display:flex;align-items:center;gap:12px;flex-wrap:wrap;justify-content:flex-end}
.chip{background:linear-gradient(135deg,#e9f6fe,#f5fbff);border:1px solid rgba(38,148,217,.20);border-radius:30px;padding:6px 14px;font-size:12.5px;font-weight:600;color:var(--primary)}
.page-body{padding:32px}

.alert{padding:13px 18px;border-radius:12px;font-size:13.5px;font-weight:600;margin-bottom:22px;display:flex;align-items:center;gap:10px;animation:fadeIn .3s ease}
@keyframes fadeIn{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:translateY(0)}}
.alert.success{background:#ecf8fe;color:#0f5f8f;border:1px solid #9adcf9}
.alert.error{background:#fef2f2;color:#991b1b;border:1px solid #fca5a5}

.toolbar{display:flex;align-items:center;gap:12px;margin-bottom:22px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:9px 18px;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;border:none;transition:all .2s;font-family:inherit;text-decoration:none;white-space:nowrap}
.btn-primary{background:linear-gradient(135deg,var(--primary),var(--primary2));color:#fff;box-shadow:0 4px 12px rgba(38,148,217,.28)}
.btn-primary:hover{transform:translateY(-1px);box-shadow:0 6px 18px rgba(38,148,217,.38)}
.btn-outline{background:#fff;color:var(--primary);border:1.5px solid rgba(38,148,217,.28)}
.btn-outline:hover{background:#eef8ff}
.btn-sm{padding:6px 12px;font-size:12px;border-radius:8px}
.btn-danger{background:#fef2f2;color:#b91c1c;border:1.5px solid #fca5a5}
.btn-danger:hover{background:#ffe4e6}

.search-wrap{display:flex;align-items:center;gap:8px;background:#fff;border:1.5px solid var(--border);border-radius:10px;padding:8px 14px;flex:1;min-width:220px}
.search-wrap input{border:none;outline:none;background:transparent;font-family:inherit;font-size:13px;width:100%;color:var(--text)}
.search-wrap i{color:var(--muted);font-size:13px}

.toolbar-form{display:flex;flex:1;gap:10px;align-items:center;flex-wrap:wrap}
.filter-select{padding:10px 14px;border:1.5px solid var(--border);border-radius:10px;background:#fff;font-family:inherit;font-size:13px;color:var(--text);outline:none;min-width:160px}
.filter-select:focus{border-color:var(--primary)}
.year-filter-wrap{display:block}

.card{background:var(--surface);border-radius:var(--radius);box-shadow:var(--shadow);border:1px solid var(--border);overflow:hidden}
.card-head{padding:16px 22px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;background:linear-gradient(135deg,#f5fbff,#eef8ff);gap:10px;flex-wrap:wrap}
.card-head h3{font-size:15px;font-weight:700;color:var(--text)}
.card-head small{font-size:12.5px;color:var(--muted)}

.table-wrap{
  width:100%;
  overflow-x:auto;
  overflow-y:hidden;
  -webkit-overflow-scrolling:touch;
  scrollbar-width:thin;
  scrollbar-color:rgba(38,148,217,0.45) transparent;
}
.table-wrap::-webkit-scrollbar{height:10px}
.table-wrap::-webkit-scrollbar-thumb{background:rgba(38,148,217,0.45);border-radius:999px}
.table-wrap::-webkit-scrollbar-track{background:transparent}

table{
  width:100%;
  border-collapse:separate;
  border-spacing:0;
  min-width:980px;
}

thead tr{background:linear-gradient(135deg,#e9f6fe,#f5fbff)}

thead th{
  padding:14px 12px;
  font-size:11.5px;
  font-weight:700;
  color:var(--muted);
  text-transform:uppercase;
  letter-spacing:.7px;
  text-align:left;
  white-space:nowrap;
}

tbody tr{
  border-bottom:1px solid #edf5fb;
  transition:background .15s
}
tbody tr:nth-child(even){background:#fbfdff}
tbody tr:hover{background:#eef8ff}
tbody tr:last-child{border-bottom:none}

tbody td{
  padding:14px 12px;
  font-size:13.5px;
  color:var(--text);
  vertical-align:middle;
  line-height:1.4;
}

.empty-row td{text-align:center;padding:50px;color:var(--muted);font-size:14px}
.badge{display:inline-block;padding:4px 12px;border-radius:20px;font-size:11.5px;font-weight:600}
.badge-blue{background:#e9f6fe;color:#2694d9}
.badge-purple{background:#eef8ff;color:#1f7fbe}
.badge-green{background:#ecfdf5;color:#15803d}
.badge-orange{background:#fff7ed;color:#c2410c}
.badge-gray{background:#f3f4f6;color:#4b5563}

thead th:nth-child(1), tbody td:nth-child(1){min-width:42px;}
thead th:nth-child(2), tbody td:nth-child(2){min-width:210px;}
thead th:nth-child(3), tbody td:nth-child(3){min-width:220px;}
thead th:nth-child(4), tbody td:nth-child(4){min-width:130px;}
thead th:nth-child(5), tbody td:nth-child(5){min-width:95px;}
thead th:nth-child(6), tbody td:nth-child(6){min-width:135px;}
thead th:nth-child(7), tbody td:nth-child(7){min-width:110px;}
thead th:nth-child(8), tbody td:nth-child(8){min-width:145px;}

tbody td:nth-child(2),
tbody td:nth-child(3){
  white-space:normal;
  word-break:break-word;
}

.actions{
  display:flex;
  flex-direction:column;
  gap:8px;
  align-items:flex-start;
}

.sort-link{
  display:inline-flex;
  align-items:center;
  gap:8px;
  color:var(--muted);
  text-decoration:none;
  font-weight:700;
  transition:.2s ease;
}
.sort-link:hover{color:var(--primary);}
.sort-link i{font-size:11px;opacity:.9;}
.sort-link.active{color:var(--primary);}

.pagination-wrap{
  padding:16px 20px;
  border-top:1px solid var(--border);
  display:flex;
  justify-content:space-between;
  align-items:center;
  gap:12px;
  flex-wrap:wrap;
  background:#fcfeff;
}
.pagination-info{
  font-size:13px;
  color:var(--muted);
}
.pagination-controls{
  display:flex;
  gap:6px;
  flex-wrap:wrap;
}

.modal-overlay{display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);backdrop-filter:blur(5px);z-index:200;align-items:center;justify-content:center;padding:20px}
.modal-overlay.open{display:flex}
.modal{
  background:#fff;
  border-radius:18px;
  padding:30px;
  width:100%;
  max-width:680px;
  box-shadow:0 24px 64px rgba(38,148,217,.18);
  animation:slideUp .25s ease;
  max-height:90vh;
  overflow-y:auto
}
.modal.import-modal{max-width:760px;}
@keyframes slideUp{from{transform:translateY(22px);opacity:0}to{transform:translateY(0);opacity:1}}
.modal-title{font-size:17px;font-weight:800;margin-bottom:22px;color:var(--text);display:flex;align-items:center;gap:10px}
.modal-icon{width:36px;height:36px;border-radius:10px;display:grid;place-items:center;font-size:16px;flex-shrink:0}
.form-group{margin-bottom:15px}
.form-group label{display:block;font-size:11.5px;font-weight:700;color:var(--muted);margin-bottom:5px;text-transform:uppercase;letter-spacing:.5px}
.form-group input,.form-group select{width:100%;padding:10px 14px;border:1.5px solid var(--border);border-radius:10px;font-family:inherit;font-size:13.5px;color:var(--text);outline:none;transition:border .2s,box-shadow .2s;background:#fafcff}
.form-group input:focus,.form-group select:focus{border-color:var(--primary);box-shadow:0 0 0 3px rgba(38,148,217,.12);background:#fff}
.form-hint{font-size:11px;color:var(--muted);margin-top:4px;line-height:1.6}
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.modal-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:22px;padding-top:18px;border-top:1px solid var(--border);flex-wrap:wrap}
.modal-desc{font-size:13px;color:var(--muted);margin-bottom:18px;line-height:1.7}
code{background:#eef8ff;padding:2px 8px;border-radius:6px;font-size:12px;color:var(--primary)}
.year-level-wrap{display:block}

.csv-header-preview{
  background:#f8fbff;
  border:1px dashed #9adcf9;
  border-radius:12px;
  padding:14px;
  margin-bottom:16px;
  overflow-x:auto;
}
.csv-header-preview code{
  display:inline-block;
  white-space:nowrap;
  font-size:12px;
  line-height:1.7;
}

@media (max-width: 1200px){
  .toolbar{align-items:stretch;}
  .toolbar > .btn{width:100%;}
  .toolbar-form{width:100%;}
}

@media (max-width: 992px){
  .main{margin-left:var(--sidebar-collapsed);}
  .sidebar{width:var(--sidebar-collapsed);}
  .sidebar .brand-text,
  .sidebar .nav-label,
  .sidebar .nav-item span:not(.icon),
  .sidebar .sidebar-footer{
    opacity:0;
    pointer-events:none;
  }
  .page-body{padding:20px;}
  .topbar{
    padding:0 20px;
    height:auto;
    min-height:66px;
    flex-wrap:wrap;
    gap:10px;
  }
  .form-row{grid-template-columns:1fr;}
}

@media (max-width: 640px){
  .page-body{padding:14px;}
  .topbar{padding:14px;}
  .topbar h1{font-size:16px;}
  .chip{font-size:12px;}
  .modal{
    padding:20px 16px;
    border-radius:16px;
  }
  .filter-select,
  .search-wrap,
  .toolbar-form .btn{
    width:100%;
    min-width:unset;
  }
  .modal-actions .btn{width:100%;}
  .pagination-wrap{
    flex-direction:column;
    align-items:flex-start;
  }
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
    <a href="users.php" class="nav-item active"><span class="icon"><i class="fa-solid fa-users"></i></span><span>Users</span></a>
    <a href="logs.php" class="nav-item"><span class="icon"><i class="fa-solid fa-clock-rotate-left"></i></span><span>Usage Logs</span></a>
    <a href="computers.php" class="nav-item"><span class="icon"><i class="fa-solid fa-computer"></i></span><span>Computers</span></a>
    <a href="print_report.php" class="nav-item"><span class="icon"><i class="fa-solid fa-print"></i></span><span>Print Report</span></a>
    <a href="logout.php" class="nav-item logout"><span class="icon"><i class="fa-solid fa-right-from-bracket"></i></span><span>Logout</span></a>
  </nav>
  <div class="sidebar-footer"><p>DMSF LRC & Virtual Library<br>PC Kiosk System © 2025</p></div>
</aside>

<div class="main" id="main">
  <div class="topbar">
    <h1><i class="fa-solid fa-users" style="font-size:16px;margin-right:8px;opacity:.7"></i>Users Management</h1>
    <div class="topbar-right">
      <div class="chip"><i class="fa-solid fa-users" style="margin-right:6px"></i><?= $totalStudents ?> User<?= $totalStudents!==1?'s':'' ?></div>
      <div style="font-size:13px;color:var(--muted)"><?= date('l, F j, Y') ?></div>
    </div>
  </div>

  <div class="page-body">

    <?php if ($msg): ?>
    <div class="alert <?= htmlspecialchars($msgType) ?>">
      <i class="fa-solid <?= $msgType==='success'?'fa-circle-check':'fa-circle-exclamation' ?>"></i>
      <?= htmlspecialchars($msg) ?>
    </div>
    <?php endif; ?>

    <div class="toolbar">
      <button class="btn btn-primary" onclick="openModal('addModal')">
        <i class="fa-solid fa-user-plus"></i> Add User
      </button>

      <button class="btn btn-outline" onclick="openModal('importModal')">
        <i class="fa-solid fa-file-csv"></i> Import CSV
      </button>

      <button class="btn btn-outline" onclick="openModal('bulkYearUpdateModal')">
        <i class="fa-solid fa-user-pen"></i> Bulk Year Update Request
      </button>

      <form method="GET" class="toolbar-form">
        <div class="search-wrap">
          <i class="fa-solid fa-magnifying-glass"></i>
          <input type="text" name="q" placeholder="Search by name, email, course/user type, or year level…" value="<?= htmlspecialchars($search) ?>">
        </div>

        <select name="course_filter" id="courseFilter" class="filter-select">
          <option value="">All Course / Type</option>
          <?php foreach ($courseOptions as $course): ?>
            <option value="<?= htmlspecialchars($course) ?>" <?= $filterCourse === $course ? 'selected' : '' ?>>
              <?= htmlspecialchars($course) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <div id="yearFilterWrap" class="year-filter-wrap">
          <select name="year_filter" class="filter-select">
            <option value="">All Year Levels</option>
            <?php foreach ($yearLevelOptions as $yearOpt): ?>
              <option value="<?= htmlspecialchars($yearOpt) ?>" <?= $filterYear === $yearOpt ? 'selected' : '' ?>>
                <?= htmlspecialchars($yearOpt) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <button type="submit" class="btn btn-primary">Search</button>

        <?php if ($search || $filterCourse || $filterYear || $sortBy || $sortOrder !== 'asc'): ?>
        <a href="users.php" class="btn btn-outline"><i class="fa-solid fa-xmark"></i> Clear</a>
        <?php endif; ?>
      </form>
    </div>

    <div class="card">
      <div class="card-head">
        <h3>User Records</h3>
        <small><?= $totalFiltered ?> result<?= $totalFiltered!==1?'s':'' ?> found</small>
      </div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>
                <a href="<?= htmlspecialchars(buildSortUrl('full_name')) ?>" class="sort-link <?= $sortBy === 'full_name' ? 'active' : '' ?>">
                  <span>Name</span>
                  <i class="fa-solid <?= getSortIcon('full_name') ?>"></i>
                </a>
              </th>
              <th>
                <a href="<?= htmlspecialchars(buildSortUrl('email')) ?>" class="sort-link <?= $sortBy === 'email' ? 'active' : '' ?>">
                  <span>Email</span>
                  <i class="fa-solid <?= getSortIcon('email') ?>"></i>
                </a>
              </th>
              <th>
                <a href="<?= htmlspecialchars(buildSortUrl('course')) ?>" class="sort-link <?= $sortBy === 'course' ? 'active' : '' ?>">
                  <span>Course / Type</span>
                  <i class="fa-solid <?= getSortIcon('course') ?>"></i>
                </a>
              </th>
              <th>
                <a href="<?= htmlspecialchars(buildSortUrl('year_level')) ?>" class="sort-link <?= $sortBy === 'year_level' ? 'active' : '' ?>">
                  <span>Year Level</span>
                  <i class="fa-solid <?= getSortIcon('year_level') ?>"></i>
                </a>
              </th>
              <th>Year Update Status</th>
              <th>
                <a href="<?= htmlspecialchars(buildSortUrl('registered')) ?>" class="sort-link <?= $sortBy === 'registered' ? 'active' : '' ?>">
                  <span>Registered</span>
                  <i class="fa-solid <?= getSortIcon('registered') ?>"></i>
                </a>
              </th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($students)): ?>
            <tr class="empty-row">
              <td colspan="8">
                <i class="fa-solid fa-users-slash" style="font-size:30px;display:block;margin-bottom:10px;opacity:.25"></i>
                No users found.
              </td>
            </tr>
            <?php else: foreach ($students as $i => $s): ?>
            <?php $isNoYearUser = in_array($s['course'], $noYearLevelOptions, true); ?>
            <tr>
              <td style="color:var(--muted);font-size:12px;font-weight:600"><?= $startRow + $i ?></td>
              <td style="font-weight:700"><?= htmlspecialchars($s['full_name'] !== '' ? $s['full_name'] : '—') ?></td>
              <td style="color:var(--muted);font-size:13px"><?= htmlspecialchars($s['email']) ?></td>
              <td>
                <span class="badge <?= $isNoYearUser ? 'badge-gray' : 'badge-blue' ?>">
                  <?= htmlspecialchars($s['course']) ?>
                </span>
              </td>
              <td>
                <span class="badge badge-purple">
                  <?= htmlspecialchars($s['year_level'] !== '' ? $s['year_level'] : '—') ?>
                </span>
              </td>
              <td>
                <?php if ($isNoYearUser): ?>
                  <span class="badge badge-gray">Not Required</span>
                <?php elseif (!empty($s['needs_year_update'])): ?>
                  <span class="badge badge-orange">Needs Update</span>
                <?php else: ?>
                  <span class="badge badge-green">Ready</span>
                <?php endif; ?>
              </td>
              <td style="color:var(--muted);font-size:12px">
                <?= $hasCreatedAt && !empty($s['created_at']) ? date('M d, Y', strtotime($s['created_at'])) : '—' ?>
              </td>
              <td>
                <div class="actions">
                  <button class="btn btn-sm btn-outline" onclick='openEdit(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                    <i class="fa-solid fa-pen"></i> Edit
                  </button>

                  <?php if (!$isNoYearUser): ?>
                    <?php if (!empty($s['needs_year_update'])): ?>
                      <form method="POST" style="display:inline;">
                        <input type="hidden" name="action" value="toggle_year_update">
                        <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                        <input type="hidden" name="new_status" value="0">
                        <button type="submit" class="btn btn-sm" style="background:#ecfdf5;color:#15803d;border:1.5px solid #86efac;">
                          <i class="fa-solid fa-check"></i> Clear Request
                        </button>
                      </form>
                    <?php else: ?>
                      <form method="POST" style="display:inline;">
                        <input type="hidden" name="action" value="toggle_year_update">
                        <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                        <input type="hidden" name="new_status" value="1">
                        <button type="submit" class="btn btn-sm" style="background:#fff7ed;color:#c2410c;border:1.5px solid #fdba74;">
                          <i class="fa-solid fa-user-pen"></i> Require Update
                        </button>
                      </form>
                    <?php endif; ?>
                  <?php endif; ?>

                  <button
                    type="button"
                    class="btn btn-sm btn-danger"
                    onclick='openDelete(<?= (int)$s["id"] ?>, <?= json_encode($s["full_name"], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                    <i class="fa-solid fa-trash"></i> Delete
                  </button>
                </div>
              </td>
            </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>

      <div class="pagination-wrap">
        <div class="pagination-info">
          Showing <?= $startRow ?>–<?= $endRow ?> of <?= $totalFiltered ?> result<?= $totalFiltered!==1?'s':'' ?> • Page <?= $page ?> of <?= $totalPages ?>
        </div>

        <div class="pagination-controls">
          <?php $baseParams = $_GET; ?>

          <?php if ($page > 1): ?>
            <a class="btn btn-sm btn-outline" href="?<?= htmlspecialchars(http_build_query(array_merge($baseParams, ['page' => $page - 1]))) ?>">
              <i class="fa-solid fa-chevron-left"></i> Prev
            </a>
          <?php endif; ?>

          <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
            <a class="btn btn-sm <?= $i == $page ? 'btn-primary' : 'btn-outline' ?>" href="?<?= htmlspecialchars(http_build_query(array_merge($baseParams, ['page' => $i]))) ?>">
              <?= $i ?>
            </a>
          <?php endfor; ?>

          <?php if ($page < $totalPages): ?>
            <a class="btn btn-sm btn-outline" href="?<?= htmlspecialchars(http_build_query(array_merge($baseParams, ['page' => $page + 1]))) ?>">
              Next <i class="fa-solid fa-chevron-right"></i>
            </a>
          <?php endif; ?>
        </div>
      </div>
    </div>

  </div>
</div>

<div class="modal-overlay" id="addModal">
  <div class="modal">
    <div class="modal-title">
      <div class="modal-icon" style="background:#e9f6fe;color:var(--primary)"><i class="fa-solid fa-user-plus"></i></div>
      Add New User
    </div>
    <form method="POST" id="addStudentForm">
      <input type="hidden" name="action" value="add">

      <div class="form-row">
        <div class="form-group">
          <label>First Name</label>
          <input type="text" name="first_name" required placeholder="e.g. Juan">
        </div>
        <div class="form-group">
          <label>Last Name</label>
          <input type="text" name="last_name" required placeholder="e.g. Dela Cruz">
        </div>
      </div>

      <div class="form-group">
        <label>Email Address</label>
        <input type="email" name="email" required placeholder="e.g. juan@school.edu.ph">
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>Course / User Type</label>
          <select name="course" id="add_course" required>
            <option value="">Select…</option>
            <?php foreach ($courseOptions as $course): ?>
              <option value="<?= htmlspecialchars($course) ?>"><?= htmlspecialchars($course) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group year-level-wrap" id="add_year_wrap">
          <label>Year Level</label>
          <select name="year_level" id="add_year_level">
            <option value="">Select…</option>
            <?php foreach ($yearLevelOptions as $yearOpt): ?>
              <option value="<?= htmlspecialchars($yearOpt) ?>"><?= htmlspecialchars($yearOpt) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-hint">Required only for student courses.</div>
        </div>
      </div>

      <div class="modal-actions">
        <button type="button" class="btn btn-outline" onclick="closeModal('addModal')">Cancel</button>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Save User</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="editModal">
  <div class="modal">
    <div class="modal-title">
      <div class="modal-icon" style="background:#e9f6fe;color:var(--primary)"><i class="fa-solid fa-pen"></i></div>
      Edit User
    </div>
    <form method="POST" id="editStudentForm">
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="id" id="edit_id">

      <div class="form-row">
        <div class="form-group">
          <label>First Name</label>
          <input type="text" name="first_name" id="edit_first_name" required>
        </div>
        <div class="form-group">
          <label>Last Name</label>
          <input type="text" name="last_name" id="edit_last_name" required>
        </div>
      </div>

      <div class="form-group">
        <label>Email Address</label>
        <input type="email" name="email" id="edit_email" required>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>Course / User Type</label>
          <select name="course" id="edit_course" required>
            <option value="">Select…</option>
            <?php foreach ($courseOptions as $course): ?>
              <option value="<?= htmlspecialchars($course) ?>"><?= htmlspecialchars($course) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group year-level-wrap" id="edit_year_wrap">
          <label>Year Level</label>
          <select name="year_level" id="edit_year_level">
            <option value="">Select…</option>
            <?php foreach ($yearLevelOptions as $yearOpt): ?>
              <option value="<?= htmlspecialchars($yearOpt) ?>"><?= htmlspecialchars($yearOpt) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-hint">Required only for student courses.</div>
        </div>
      </div>

      <div class="modal-actions">
        <button type="button" class="btn btn-outline" onclick="closeModal('editModal')">Cancel</button>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Update</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="deleteModal">
  <div class="modal">
    <div class="modal-title">
      <div class="modal-icon" style="background:#fef2f2;color:#ef4444"><i class="fa-solid fa-triangle-exclamation"></i></div>
      Delete User
    </div>

    <p class="modal-desc" id="deleteName"></p>

    <form method="POST" action="users.php">
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="id" id="delete_id">

      <div class="modal-actions">
        <button type="button" class="btn btn-outline" onclick="closeModal('deleteModal')">
          Cancel
        </button>

        <button type="submit" class="btn btn-danger" style="background:#ef4444;color:#fff;border:none">
          <i class="fa-solid fa-trash"></i> Yes, Delete
        </button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="importModal">
  <div class="modal import-modal">
    <div class="modal-title">
      <div class="modal-icon" style="background:#e9f6fe;color:var(--primary)"><i class="fa-solid fa-file-csv"></i></div>
      Import Users via CSV
    </div>

    <p class="modal-desc">
      Upload a CSV file using the exact column format below.
    </p>

    <div class="csv-header-preview">
      <code>First Name [Required],Last Name [Required],Email Address [Required],Course,YearLevel</code>
    </div>

    <p class="modal-desc" style="margin-top:-4px">
      Example rows:<br><br>
      <code>JILLIAN ERICA SANTOS,YAP,jill.yap@email.dmsf.edu.ph,Biology,1st Year</code><br>
      <code>MARIA,SANTOS,maria.staff@email.dmsf.edu.ph,Admin Staff,</code><br>
      <code>JUAN,DELA CRUZ,juan.faculty@email.dmsf.edu.ph,Faculty,</code><br>
      <code>GUEST,USER,guest@email.dmsf.edu.ph,Guest,</code><br><br>
      Notes:<br>
      • <code>Course</code> may also be <code>Admin Staff</code>, <code>Faculty</code>, or <code>Guest</code><br>
      • <code>YearLevel</code> is required only for student courses<br>
      • For <code>Admin Staff</code>, <code>Faculty</code>, and <code>Guest</code>, leave <code>YearLevel</code> blank<br>
      • Duplicate email addresses will be skipped automatically
    </p>

    <form method="POST" enctype="multipart/form-data">
      <input type="hidden" name="action" value="import_csv">
      <div class="form-group">
        <label>Choose CSV File</label>
        <input type="file" name="csv_file" accept=".csv" required>
        <div class="form-hint">File must be .csv format and follow the exact header setup above.</div>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-outline" onclick="closeModal('importModal')">Cancel</button>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-upload"></i> Import</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="bulkYearUpdateModal">
  <div class="modal">
    <div class="modal-title">
      <div class="modal-icon" style="background:#eef8ff;color:var(--primary)">
        <i class="fa-solid fa-user-pen"></i>
      </div>
      Bulk Year Update Request
    </div>

    <p class="modal-desc">
      This is only for student courses. Admin Staff, Faculty, and Guest do not require year level updates.
    </p>

    <form method="POST">
      <input type="hidden" name="action" value="bulk_toggle_year_update">

      <div class="form-row">
        <div class="form-group">
          <label>Course</label>
          <select name="bulk_course" id="bulk_course" required>
            <option value="">Select…</option>
            <?php foreach ($courseOptions as $course): ?>
              <?php if (!in_array($course, $noYearLevelOptions, true)): ?>
                <option value="<?= htmlspecialchars($course) ?>"><?= htmlspecialchars($course) ?></option>
              <?php endif; ?>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group year-level-wrap" id="bulk_year_wrap">
          <label>Year Level</label>
          <select name="bulk_year" id="bulk_year_level">
            <option value="">All Year Levels</option>
            <?php foreach ($yearLevelOptions as $yearOpt): ?>
              <option value="<?= htmlspecialchars($yearOpt) ?>"><?= htmlspecialchars($yearOpt) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-hint">You may choose a specific year or leave it as All Year Levels.</div>
        </div>
      </div>

      <div class="form-group">
        <label>Action</label>
        <select name="new_status" required>
          <option value="1">Require year update</option>
          <option value="0">Clear year update request</option>
        </select>
      </div>

      <div class="modal-actions">
        <button type="button" class="btn btn-outline" onclick="closeModal('bulkYearUpdateModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">
          <i class="fa-solid fa-check"></i> Apply
        </button>
      </div>
    </form>
  </div>
</div>

<script>
const noYearLevelOptions = ['Admin Staff', 'Faculty', 'Guest'];

const sidebarToggle = document.getElementById('sidebarToggle');
if (sidebarToggle) {
  sidebarToggle.addEventListener('click', () => {
    const sidebar = document.getElementById('sidebar');
    if (sidebar) sidebar.classList.toggle('collapsed');
    document.body.classList.toggle('collapsed');
  });
}

function openModal(id) {
  document.getElementById(id).classList.add('open');

  if (id === 'addModal') {
    toggleYearLevel('add_course', 'add_year_wrap', 'add_year_level');
  }
}

function closeModal(id) {
  document.getElementById(id).classList.remove('open');
}

document.querySelectorAll('.modal-overlay').forEach(o => {
  o.addEventListener('click', e => {
    if (e.target === o) o.classList.remove('open');
  });
});

function splitName(fullName) {
  fullName = (fullName || '').trim();
  if (!fullName) {
    return { firstName: '', lastName: '' };
  }

  const parts = fullName.split(/\s+/);
  if (parts.length === 1) {
    return { firstName: parts[0], lastName: '' };
  }

  return {
    firstName: parts.shift(),
    lastName: parts.join(' ')
  };
}

function toggleYearLevel(courseSelectId, yearWrapId, yearSelectId) {
  const course = document.getElementById(courseSelectId);
  const wrap = document.getElementById(yearWrapId);
  const year = document.getElementById(yearSelectId);

  if (!course || !wrap || !year) return;

  if (noYearLevelOptions.includes(course.value)) {
    wrap.style.display = 'none';
    year.required = false;
    year.value = '';
  } else {
    wrap.style.display = 'block';
    year.required = true;
  }
}

function openEdit(s) {
  const parts = splitName(s.full_name || '');

  document.getElementById('edit_id').value = s.id;
  document.getElementById('edit_first_name').value = parts.firstName;
  document.getElementById('edit_last_name').value = parts.lastName;
  document.getElementById('edit_email').value = s.email;
  document.getElementById('edit_course').value = s.course;
  document.getElementById('edit_year_level').value = s.year_level || '';

  toggleYearLevel('edit_course', 'edit_year_wrap', 'edit_year_level');
  openModal('editModal');
}

function escapeHtml(text) {
  const div = document.createElement('div');
  div.textContent = text || '';
  return div.innerHTML;
}

function openDelete(id, name) {
  document.getElementById('delete_id').value = id;

  document.getElementById('deleteName').innerHTML =
    'Are you sure you want to delete <strong>"' +
    escapeHtml(name) +
    '"</strong>? This action cannot be undone.';

  document.getElementById('deleteModal').classList.add('open');
}

const addCourse = document.getElementById('add_course');
if (addCourse) {
  addCourse.addEventListener('change', function() {
    toggleYearLevel('add_course', 'add_year_wrap', 'add_year_level');
  });
}

const editCourse = document.getElementById('edit_course');
if (editCourse) {
  editCourse.addEventListener('change', function() {
    toggleYearLevel('edit_course', 'edit_year_wrap', 'edit_year_level');
  });
}

toggleYearLevel('add_course', 'add_year_wrap', 'add_year_level');
</script>
</body>
</html>