<?php
session_start();
if (isset($_SESSION['admin'])) {
    header('Location: dashboard.php');
    exit;
}

define('ADMIN_USER', 'admin');
define('ADMIN_PASS', 'dmsf@2024');

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = trim($_POST['username'] ?? '');
    $pass = $_POST['password'] ?? '';

    if ($user === ADMIN_USER && $pass === ADMIN_PASS) {
        session_regenerate_id(true);
        $_SESSION['admin'] = $user;
        header('Location: dashboard.php');
        exit;
    } else {
        $error = 'Invalid username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>DMSF LRC Admin</title>

<style>
*{
    margin:0;
    padding:0;
    box-sizing:border-box;
    font-family:'Segoe UI', sans-serif;
}

body{
    height:100vh;
    display:flex;
    align-items:center;
    justify-content:center;
    background: linear-gradient(135deg,#1e4d7a,#42c8f5);
}

/* CARD */
.login-card{
    width:100%;
    max-width:380px;
    background:#ffffff;
    border-radius:18px;
    padding:34px;
    box-shadow:0 25px 60px rgba(0,0,0,0.25);
}

/* HEADER */
.logo{
    text-align:center;
    margin-bottom:28px;
}

.logo h1{
    font-size:20px;
    font-weight:600;
    color:#196199;
    line-height:1.4;
}

.logo p{
    font-size:13px;
    color:#777;
}

/* FORM */
.form-group{
    margin-bottom:18px;
}

.form-group label{
    font-size:13px;
    color:#555;
    margin-bottom:6px;
    display:block;
}

/* INPUT */
.form-control{
    width:100%;
    padding:12px 14px;
    border:1px solid #ddd;
    border-radius:10px;
    font-size:14px;
    transition:0.2s;
}

.form-control:focus{
    border-color:#196199;
    box-shadow:0 0 0 3px rgba(25,97,153,0.15);
    outline:none;
}

/* ✅ NEW STRUCTURE FIX */
.input-wrapper{
    position:relative;
}

.input-wrapper input{
    padding-right:70px;
}

/* ✅ PERFECT CENTER */
.toggle-pass{
    position:absolute;
    right:14px;
    top:50%;
    transform:translateY(-50%);
    
    font-size:13px;
    color:#196199;
    cursor:pointer;
    user-select:none;
    font-weight:500;
}

.toggle-pass:hover{
    opacity:0.7;
    text-decoration:underline;
}

/* BUTTON */
.btn{
    width:100%;
    padding:13px;
    border:none;
    border-radius:10px;
    background:#196199;
    color:#fff;
    font-weight:600;
    cursor:pointer;
    transition:0.2s;
}

.btn:hover{
    background:#154d82;
}

/* ERROR */
.alert{
    background:#ffe5e5;
    color:#d8000c;
    padding:11px;
    border-radius:8px;
    font-size:13px;
    margin-bottom:16px;
    text-align:center;
}

/* FOOTER */
.footer{
    margin-top:20px;
    text-align:center;
    font-size:12px;
    color:#aaa;
}
</style>
</head>

<body>

<div class="login-card">

    <div class="logo">
        <h1>DMSF LRC<br>Virtual Library</h1>
        <p>Admin Panel</p>
    </div>

    <?php if ($error): ?>
        <div class="alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">

        <div class="form-group">
            <label>Username</label>
            <input type="text" name="username" class="form-control"
                   value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required>
        </div>

        <!-- ✅ FIXED PASSWORD FIELD -->
        <div class="form-group">
            <label>Password</label>

            <div class="input-wrapper">
                <input type="password" id="password" name="password" class="form-control" required>
                <span class="toggle-pass" onclick="togglePassword()">Show</span>
            </div>
        </div>

        <button class="btn">Sign In</button>

    </form>

    <div class="footer">
        © <?= date('Y') ?> DMSF LRC System
    </div>

</div>

<script>
function togglePassword(){
    const pass = document.getElementById('password');
    const toggle = document.querySelector('.toggle-pass');

    if(pass.type === "password"){
        pass.type = "text";
        toggle.textContent = "Hide";
    } else {
        pass.type = "password";
        toggle.textContent = "Show";
    }
}
</script>

</body>
</html>