<?php
// db.php - Database Connection
// Database: dmsf_pc_kiosk

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'dmsf_pc_kiosk');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die(json_encode(['error' => 'Connection failed: ' . $conn->connect_error]));
}

$conn->set_charset('utf8mb4');

// ─── Auto-create tables if they don't exist ───────────────────────────────────

$conn->query("CREATE TABLE IF NOT EXISTS students (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(191) NOT NULL UNIQUE,
    password    VARCHAR(255) NOT NULL,
    full_name   VARCHAR(191) NOT NULL,
    course      VARCHAR(100) NOT NULL,
    year_level  VARCHAR(20)  NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS logs (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    student_id   INT          NOT NULL,
    full_name    VARCHAR(191) NOT NULL,
    pc_number    VARCHAR(20)  NOT NULL,
    location     VARCHAR(100) NOT NULL,
    login_time   DATETIME     NOT NULL,
    logout_time  DATETIME     DEFAULT NULL,
    duration     INT          DEFAULT NULL COMMENT 'minutes',
    status       ENUM('active','completed') DEFAULT 'active',
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
