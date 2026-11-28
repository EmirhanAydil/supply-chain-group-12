<?php
require __DIR__ . '/db.php';

if (is_post() && is_logged_in()) {
    check_csrf();
    audit('Logout', 'Session closed');
    $_SESSION = [];
    session_destroy();
}
redirect('login.php');
