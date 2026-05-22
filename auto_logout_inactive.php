<?php
require_once 'db.php';

/*
|--------------------------------------------------------------------------
| AUTO OFFLINE COMPUTERS + ACTIVE SESSION CLEANUP
|--------------------------------------------------------------------------
|
| This file should NOT be included using require_once()
| inside dashboard.php, logs.php, or computers.php.
|
| Run separately using:
| - Task Scheduler
| - Cron Job
| - Browser background tab
|
*/

ignore_user_abort(true);
set_time_limit(0);

/*
|--------------------------------------------------------------------------
| AUTO OFFLINE COMPUTERS
|--------------------------------------------------------------------------
*/

$conn->query("
    UPDATE computers
    SET status = 'Offline'
    WHERE status = 'Online'
    AND last_seen IS NOT NULL
    AND last_seen < (NOW() - INTERVAL 10 SECOND)
");

/*
|--------------------------------------------------------------------------
| AUTO LOGOUT ACTIVE LOGS
|--------------------------------------------------------------------------
*/

$conn->query("
    UPDATE logs
    SET
        logout_time = NOW(),
        status = 'Offline',
        logout_reason = 'PC Shutdown / Connection Lost'
    WHERE logout_time IS NULL
    AND status IN ('Online', 'Active', 'online', 'active')
    AND last_seen IS NOT NULL
    AND last_seen < (NOW() - INTERVAL 10 SECOND)
");

/* no output */
?>