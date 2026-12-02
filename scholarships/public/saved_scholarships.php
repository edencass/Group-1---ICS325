<?php
require_once __DIR__ . '/../includes/security.php';

header('Location: ' . APP_URL . '/public/my_matches.php?tab=saved', true, 302);
exit;
