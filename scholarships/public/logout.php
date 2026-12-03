<?php
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/scholarships_includes_audit.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Use the log out button to end your session.');
}

csrf_verify();
log_audit_event(db(), 'logout', 'users', current_user_id());
logout_user();
header('Location: ' . APP_URL . '/public/index.php', true, 303);
exit;
