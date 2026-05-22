<?php
session_start();
require_once 'db.php';

// ── Redirect if already logged in ────────────────────────────────────────────
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: dashboard.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| ADMIN ACCOUNT TABLE AUTO SETUP
|--------------------------------------------------------------------------
| This creates admin_accounts table automatically if it does not exist.
| Default account:
| username: admin
| password: admin123
|--------------------------------------------------------------------------
*/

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

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Please enter username and password.';
    } else {
        $stmt = $conn->prepare("SELECT id, username, password FROM admin_accounts WHERE username = ? LIMIT 1");

        if ($stmt) {
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($admin = $result->fetch_assoc()) {
                if (password_verify($password, $admin['password'])) {
                    session_regenerate_id(true);

                    $_SESSION['admin_logged_in'] = true;
                    $_SESSION['admin_id'] = (int)$admin['id'];
                    $_SESSION['admin_user'] = $admin['username'];

                    header('Location: dashboard.php');
                    exit;
                } else {
                    $error = 'Invalid username or password.';
                }
            } else {
                $error = 'Invalid username or password.';
            }
        } else {
            $error = 'Login prepare failed: ' . $conn->error;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>DMSF LRC Admin — Login</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<style>
:root {
  --primary:  #2694d9;
  --primary2: #4eaee8;
  --accent:   #7ac9f3;
  --text:     #1e2235;
  --muted:    #6b7280;
  --border:   rgba(38,148,217,0.16);
  --shadow:   0 8px 40px rgba(38,148,217,0.18);
  font-family: 'Plus Jakarta Sans', sans-serif;
}

*, *::before, *::after { 
  box-sizing: border-box; 
  margin: 0; 
  padding: 0; 
}

body {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(135deg, #eef7fd 0%, #f5fbff 50%, #e8f6fd 100%);
  position: relative;
  overflow-x: hidden;
  overflow-y: auto;
  padding: 24px;
}

body::before {
  content: '';
  position: fixed;
  top: -160px; 
  left: -160px;
  width: 520px; 
  height: 520px;
  background: radial-gradient(circle, rgba(38,148,217,0.18) 0%, transparent 70%);
  border-radius: 50%;
  pointer-events: none;
}

body::after {
  content: '';
  position: fixed;
  bottom: -140px; 
  right: -140px;
  width: 480px; 
  height: 480px;
  background: radial-gradient(circle, rgba(78,174,232,0.15) 0%, transparent 70%);
  border-radius: 50%;
  pointer-events: none;
}

.blob-mid {
  position: fixed;
  top: 50%; 
  right: -100px;
  transform: translateY(-50%);
  width: 360px; 
  height: 360px;
  background: radial-gradient(circle, rgba(122,201,243,0.14) 0%, transparent 70%);
  border-radius: 50%;
  pointer-events: none;
}

.login-card {
  background: rgba(255,255,255,0.84);
  backdrop-filter: blur(20px);
  -webkit-backdrop-filter: blur(20px);
  border: 1px solid rgba(255,255,255,0.9);
  border-radius: 24px;
  box-shadow: var(--shadow), 0 1px 0 rgba(255,255,255,0.8) inset;
  width: 100%;
  max-width: 440px;
  padding: 40px 40px 28px;
  position: relative;
  z-index: 10;
  animation: cardIn .5s cubic-bezier(.4,0,.2,1) both;
}

@keyframes cardIn {
  from { opacity: 0; transform: translateY(28px) scale(0.97); }
  to   { opacity: 1; transform: translateY(0) scale(1); }
}

.brand {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 14px;
  margin-bottom: 30px;
  text-align: center;
}

.brand-logo-wrap {
  width: 110px;
  height: 110px;
  display: grid;
  place-items: center;
  animation: logoIn .6s .1s cubic-bezier(.4,0,.2,1) both;
}

.brand-logo-img {
  width: 100%;
  height: 100%;
  object-fit: contain;
  filter: drop-shadow(0 10px 22px rgba(38,148,217,0.18));
}

@keyframes logoIn {
  from { opacity: 0; transform: scale(0.7) rotate(-6deg); }
  to   { opacity: 1; transform: scale(1) rotate(0deg); }
}

.brand h1 {
  font-size: 21px;
  font-weight: 800;
  color: var(--text);
  letter-spacing: .2px;
  line-height: 1.2;
}

.brand p {
  font-size: 13px;
  color: var(--muted);
  font-weight: 500;
}

.divider {
  height: 1px;
  background: linear-gradient(90deg, transparent, var(--border), transparent);
  margin-bottom: 26px;
}

.alert-error {
  background: #fef2f2;
  border: 1px solid #fca5a5;
  color: #991b1b;
  border-radius: 12px;
  padding: 11px 16px;
  font-size: 13px;
  font-weight: 600;
  display: flex;
  align-items: center;
  gap: 9px;
  margin-bottom: 20px;
  animation: shake .4s ease;
}

@keyframes shake {
  0%,100% { transform: translateX(0); }
  20% { transform: translateX(-6px); }
  40% { transform: translateX(6px); }
  60% { transform: translateX(-4px); }
  80% { transform: translateX(4px); }
}

.form-group {
  margin-bottom: 18px;
}

.form-group label {
  display: block;
  font-size: 11.5px;
  font-weight: 700;
  color: var(--muted);
  text-transform: uppercase;
  letter-spacing: .6px;
  margin-bottom: 7px;
}

.input-wrap {
  position: relative;
}

.input-wrap i.icon-left {
  position: absolute;
  left: 14px; 
  top: 50%;
  transform: translateY(-50%);
  color: var(--muted);
  font-size: 14px;
  pointer-events: none;
  transition: color .2s;
}

.input-wrap input {
  width: 100%;
  padding: 12px 42px;
  border: 1.5px solid var(--border);
  border-radius: 12px;
  font-family: inherit;
  font-size: 14px;
  color: var(--text);
  background: #fafcff;
  outline: none;
  transition: border .2s, box-shadow .2s, background .2s;
}

.input-wrap input:focus {
  border-color: var(--primary);
  box-shadow: 0 0 0 4px rgba(38,148,217,0.12);
  background: #fff;
}

.input-wrap:focus-within i.icon-left {
  color: var(--primary);
}

.toggle-pw {
  position: absolute;
  right: 14px; 
  top: 50%;
  transform: translateY(-50%);
  background: none;
  border: none;
  cursor: pointer;
  color: var(--muted);
  font-size: 14px;
  padding: 0;
  transition: color .2s;
}

.toggle-pw:hover { 
  color: var(--primary); 
}

.btn-login {
  width: 100%;
  padding: 13px;
  border-radius: 12px;
  border: none;
  background: linear-gradient(135deg, var(--primary), var(--primary2));
  color: #fff;
  font-family: inherit;
  font-size: 15px;
  font-weight: 700;
  cursor: pointer;
  box-shadow: 0 6px 20px rgba(38,148,217,0.35);
  transition: transform .2s, box-shadow .2s;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin-top: 8px;
  letter-spacing: .2px;
}

.btn-login:hover {
  transform: translateY(-2px);
  box-shadow: 0 10px 28px rgba(38,148,217,0.42);
}

.btn-login:active {
  transform: translateY(0);
}

.login-footer {
  text-align: center;
  margin-top: 24px;
  font-size: 12px;
  color: var(--muted);
  line-height: 1.7;
}

.login-footer strong {
  color: var(--text);
  font-weight: 600;
}

.version-tag {
  text-align: center;
  margin-top: 10px;
  font-size: 11.5px;
  color: rgba(107,114,128,0.75);
  font-weight: 500;
  letter-spacing: .3px;
}

@media (max-width: 520px) {
  body {
    padding: 16px;
  }

  .login-card {
    margin: 0;
    padding: 34px 24px 24px;
  }

  .brand-logo-wrap {
    width: 92px;
    height: 92px;
  }

  .brand h1 {
    font-size: 18px;
  }
}
</style>
</head>
<body>

<div class="blob-mid"></div>

<div class="login-card">

  <div class="brand">
    <div class="brand-logo-wrap">
      <img src="cropped-3D_transparentLogoDarlBlue.png" alt="DMSF Logo" class="brand-logo-img">
    </div>
    <div>
      <h1>DMSF LRC & Virtual Library</h1>
      <p>PC Kiosk Admin Panel</p>
    </div>
  </div>

  <div class="divider"></div>

  <?php if ($error): ?>
  <div class="alert-error">
    <i class="fa-solid fa-circle-exclamation"></i>
    <?= htmlspecialchars($error) ?>
  </div>
  <?php endif; ?>

  <form method="POST" autocomplete="off">

    <div class="form-group">
      <label>Username</label>
      <div class="input-wrap">
        <i class="fa-solid fa-user icon-left"></i>
        <input
          type="text"
          name="username"
          placeholder="Enter admin username"
          value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
          required
          autofocus>
      </div>
    </div>

    <div class="form-group">
      <label>Password</label>
      <div class="input-wrap">
        <i class="fa-solid fa-lock icon-left"></i>
        <input
          type="password"
          name="password"
          id="passwordInput"
          placeholder="Enter your password"
          required>
        <button type="button" class="toggle-pw" onclick="togglePassword()" id="toggleBtn">
          <i class="fa-solid fa-eye" id="eyeIcon"></i>
        </button>
      </div>
    </div>

    <button type="submit" class="btn-login">
      <i class="fa-solid fa-right-to-bracket"></i> Sign In
    </button>

  </form>

  <div class="login-footer">
    Restricted to authorized administrators only.<br>
    <strong>DMSF LRC</strong> &mdash; PC Kiosk System &copy; 2026
  </div>

  <div class="version-tag">DMSF LRC Admin &nbsp;·&nbsp; v1.0.0</div>

</div>

<script>
function togglePassword() {
  const input = document.getElementById('passwordInput');
  const icon = document.getElementById('eyeIcon');
  const visible = input.type === 'text';

  input.type = visible ? 'password' : 'text';
  icon.className = visible ? 'fa-solid fa-eye' : 'fa-solid fa-eye-slash';
}
</script>
</body>
</html>