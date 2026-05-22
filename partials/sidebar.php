<?php
// partials/sidebar.php — Reusable sidebar
$currentPage = basename($_SERVER['PHP_SELF']);
function navActive(string $page, string $current): string {
    return $page === $current ? ' active' : '';
}
?>
<nav class="sidebar">
    <div class="sidebar-brand">
        <div class="brand-title">DMSF LRC &amp;<br>Virtual Library</div>
        <div class="brand-sub">Admin Panel</div>
    </div>

    <nav>
        <a href="dashboard.php" class="nav-link<?= navActive('dashboard.php', $currentPage) ?>">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                <rect x="1" y="1" width="6" height="6" rx="1.5" fill="white"/>
                <rect x="9" y="1" width="6" height="6" rx="1.5" fill="white" opacity="0.6"/>
                <rect x="1" y="9" width="6" height="6" rx="1.5" fill="white" opacity="0.6"/>
                <rect x="9" y="9" width="6" height="6" rx="1.5" fill="white" opacity="0.6"/>
            </svg>
            Dashboard
        </a>
        <a href="users.php" class="nav-link<?= navActive('users.php', $currentPage) ?>">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                <circle cx="8" cy="5" r="3.5" stroke="white" stroke-width="1.3" opacity="0.85"/>
                <path d="M2 15c0-3.3 2.7-6 6-6s6 2.7 6 6" stroke="white" stroke-width="1.3" stroke-linecap="round" opacity="0.85"/>
            </svg>
            Users
        </a>
        <a href="logs.php" class="nav-link<?= navActive('logs.php', $currentPage) ?>">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                <rect x="2" y="3" width="12" height="1.5" rx="0.75" fill="white" opacity="0.85"/>
                <rect x="2" y="7" width="12" height="1.5" rx="0.75" fill="white" opacity="0.85"/>
                <rect x="2" y="11" width="8" height="1.5" rx="0.75" fill="white" opacity="0.85"/>
            </svg>
            Usage Logs
        </a>
        </a>
    </nav>

    <div class="sidebar-footer">
        <a href="logout.php" class="nav-link nav-logout">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                <path d="M6 8h7M10 6l2 2-2 2" stroke="rgba(255,255,255,0.7)" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M9 3H4a1 1 0 00-1 1v8a1 1 0 001 1h5" stroke="rgba(255,255,255,0.7)" stroke-width="1.3" stroke-linecap="round"/>
            </svg>
            Logout
        </a>
    </div>
</nav>
