<?php
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

$respond = static function (array $body, int $status = 200): never {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
};

if (!is_logged_in() || current_user_id() === null) {
    $respond(['success' => false, 'error' => 'You must be logged in.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    $respond(['success' => false, 'error' => 'Invalid request method.'], 405);
}

csrf_verify();
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$scholarshipId = filter_var($_POST['scholarship_id'] ?? null, FILTER_VALIDATE_INT);
$savedId = filter_var($_POST['saved_id'] ?? null, FILTER_VALIDATE_INT);
$userId = (int)current_user_id();
$pdo = db();

try {
    if ($action === 'save' && $scholarshipId !== false && $scholarshipId > 0) {
        $exists = $pdo->prepare('SELECT scholarship_id FROM scholarships WHERE scholarship_id = ?');
        $exists->execute([$scholarshipId]);
        if ($exists->fetchColumn() === false) {
            $respond(['success' => false, 'error' => 'Scholarship not found.'], 404);
        }

        $hasStatus = false;
        try {
            $column = $pdo->query("SHOW COLUMNS FROM saved_scholarships LIKE 'status'");
            $hasStatus = $column !== false && $column->fetch(PDO::FETCH_ASSOC) !== false;
        } catch (Throwable $exception) {
            $hasStatus = false;
        }

        if ($hasStatus) {
            $save = $pdo->prepare("INSERT IGNORE INTO saved_scholarships (user_id, scholarship_id, status) VALUES (?, ?, 'Interested')");
        } else {
            $save = $pdo->prepare('INSERT IGNORE INTO saved_scholarships (user_id, scholarship_id) VALUES (?, ?)');
        }
        $save->execute([$userId, $scholarshipId]);
        $respond(['success' => true, 'action' => $save->rowCount() === 0 ? 'already_saved' : 'saved']);
    }

    if ($action === 'unsave' && $savedId !== false && $savedId > 0) {
        // Include the session owner in the DELETE to prevent cross-account removal.
        $remove = $pdo->prepare('DELETE FROM saved_scholarships WHERE saved_id = ? AND user_id = ?');
        $remove->execute([$savedId, $userId]);
        if ($remove->rowCount() !== 1) {
            $respond(['success' => false, 'error' => 'Saved scholarship not found.'], 404);
        }
        $respond(['success' => true, 'action' => 'unsaved']);
    }

    $respond(['success' => false, 'error' => 'Invalid action or ID.'], 400);
} catch (Throwable $exception) {
    error_log('Toggle save error: ' . $exception->getMessage());
    $respond(['success' => false, 'error' => 'The saved scholarship could not be updated.'], 500);
}
