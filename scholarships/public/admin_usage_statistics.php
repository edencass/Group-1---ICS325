<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/db.php';

require_role(['Administrator', 'Super-admin']);

$pdo = $pdo ?? $db ?? null;

if (!$pdo instanceof PDO) {
    die('Database connection was not found.');
}

function h($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// 1. Users by role
$usersByRole = $pdo->query("
    SELECT r.role_name, COUNT(u.user_id) AS total
    FROM roles r
    LEFT JOIN users u ON u.role_id = r.role_id
    GROUP BY r.role_id, r.role_name
    ORDER BY total DESC
")->fetchAll(PDO::FETCH_ASSOC);

// 2. Most-saved scholarships
$mostSaved = $pdo->query("
    SELECT s.title, COUNT(ss.scholarship_id) AS total_saved
    FROM scholarships s
    INNER JOIN saved_scholarships ss
        ON ss.scholarship_id = s.scholarship_id
    GROUP BY s.scholarship_id, s.title
    ORDER BY total_saved DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

// 3. Most-searched states
// 4. Most-searched fields of study
$mostSearchedStates = [];
$mostSearchedFields = [];
$searchLogAvailable = true;

try {
    $mostSearchedStates = $pdo->query("
        SELECT
            COALESCE(st.state_name, asl.state_code) AS state_name,
            COUNT(*) AS total_searches
        FROM anonymous_search_log asl
        LEFT JOIN states st
            ON st.state_code = asl.state_code
        WHERE asl.state_code IS NOT NULL
        GROUP BY asl.state_code, st.state_name
        ORDER BY total_searches DESC
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);

    $mostSearchedFields = $pdo->query("
        SELECT
            COALESCE(f.field_name, CONCAT('Field ', asl.field_id)) AS field_name,
            COUNT(*) AS total_searches
        FROM anonymous_search_log asl
        LEFT JOIN fields_of_study f
            ON f.field_id = asl.field_id
        WHERE asl.field_id IS NOT NULL
        GROUP BY asl.field_id, f.field_name
        ORDER BY total_searches DESC
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $searchLogAvailable = false;
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="container my-4">

    <h1>Admin Usage Statistics</h1>
    <p>View how people use the scholarship website.</p>

    <hr>

    <h2>1. Users by Role</h2>

    <div class="table-responsive">
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>Role</th>
                    <th>Number of Users</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($usersByRole as $row): ?>
                    <tr>
                        <td><?= h($row['role_name']) ?></td>
                        <td><?= h($row['total']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <hr>

    <h2>2. Most-Saved Scholarships</h2>

    <div class="table-responsive">
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>Scholarship</th>
                    <th>Times Saved</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($mostSaved as $row): ?>
                    <tr>
                        <td><?= h($row['title']) ?></td>
                        <td><?= h($row['total_saved']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <hr>

    <h2>3. Most-Searched States</h2>

    <?php if (!$searchLogAvailable): ?>
        <p>Search activity is not available yet.</p>
    <?php elseif (empty($mostSearchedStates)): ?>
        <p>No state searches recorded yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>State</th>
                        <th>Number of Searches</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mostSearchedStates as $row): ?>
                        <tr>
                            <td><?= h($row['state_name']) ?></td>
                            <td><?= h($row['total_searches']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <hr>

    <h2>4. Most-Searched Fields of Study</h2>

    <?php if (!$searchLogAvailable): ?>
        <p>Search activity is not available yet.</p>
    <?php elseif (empty($mostSearchedFields)): ?>
        <p>No field searches recorded yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>Field of Study</th>
                        <th>Number of Searches</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mostSearchedFields as $row): ?>
                        <tr>
                            <td><?= h($row['field_name']) ?></td>
                            <td><?= h($row['total_searches']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
