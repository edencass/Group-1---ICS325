<?php
require_once __DIR__ . '/../includes/security.php';

// Preserve old bookmarks, including a selected student profile, while sending
// users to the matching tab of the unified page.
$query = ['tab' => 'matches'];
$profileId = filter_var($_GET['profile_id'] ?? null, FILTER_VALIDATE_INT);
if ($profileId !== false && $profileId !== null && $profileId > 0) {
    $query['profile_id'] = (string)$profileId;
}
header('Location: ' . APP_URL . '/public/my_scholarships.php?' . http_build_query($query), true, 302);
exit;
