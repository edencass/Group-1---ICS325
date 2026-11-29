<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/db.php';

// Visitors are redirected to login; authenticated users need an allowed role.
require_role(['Administrator', 'Super-admin']);

$page_title = 'Admin Usage Statistics';
$pdo = db();

$roleRows = [];
$topSaved = [];
$topStates = [];
$topFields = [];

$totals = [
    'users' => 0,
    'saves' => 0,
    'state_searches' => 0,
    'field_searches' => 0,
];

$searchStatsAvailable = true;

// Show all requested roles, including roles with zero users.
// Support both "Admin" and "Administrator" in the roles table.
$roleStatement = $pdo->prepare(
    "SELECT requested.role_label, COUNT(DISTINCT u.user_id) AS total
       FROM (
            SELECT 'Visitor' AS role_label, 'visitor' AS role_key
            UNION ALL SELECT 'Student', 'student'
            UNION ALL SELECT 'Parent', 'parent'
            UNION ALL SELECT 'Admin', 'admin'
            UNION ALL SELECT 'Super-admin', 'superadmin'
       ) AS requested
       LEFT JOIN roles r
         ON CASE
              WHEN LOWER(REPLACE(REPLACE(REPLACE(TRIM(r.role_name), '-', ''), '_', ''), ' ', ''))
                   IN ('admin', 'administrator') THEN 'admin'
              ELSE LOWER(REPLACE(REPLACE(REPLACE(TRIM(r.role_name), '-', ''), '_', ''), ' ', ''))
            END = requested.role_key
       LEFT JOIN users u ON u.role_id = r.role_id
      GROUP BY requested.role_label, requested.role_key
      ORDER BY FIELD(requested.role_key, 'visitor', 'student', 'parent', 'admin', 'superadmin')"
);
$roleStatement->execute();
$roleRows = $roleStatement->fetchAll(PDO::FETCH_ASSOC);
$totals['users'] = array_sum(
    array_map(static fn(array $row): int => (int) $row['total'], $roleRows)
);

// Count saves made by student accounts only.
$saveTotalStatement = $pdo->prepare(
    "SELECT COUNT(*)
       FROM saved_scholarships ss
       JOIN users u ON u.user_id = ss.user_id
       JOIN roles r ON r.role_id = u.role_id
      WHERE LOWER(TRIM(r.role_name)) = 'student'"
);
$saveTotalStatement->execute();
$totals['saves'] = (int) $saveTotalStatement->fetchColumn();

$topSavedStatement = $pdo->prepare(
    "SELECT s.title, COUNT(*) AS total
       FROM saved_scholarships ss
       JOIN users u ON u.user_id = ss.user_id
       JOIN roles r ON r.role_id = u.role_id
       JOIN scholarships s ON s.scholarship_id = ss.scholarship_id
      WHERE LOWER(TRIM(r.role_name)) = 'student'
      GROUP BY s.scholarship_id, s.title
      ORDER BY total DESC, s.title ASC
      LIMIT 10"
);
$topSavedStatement->execute();
$topSaved = $topSavedStatement->fetchAll(PDO::FETCH_ASSOC);

// Search filter requests are recorded anonymously by public/search_results.php.
// Keep the dashboard usable if the optional log table is not installed yet.
try {
    $stateTotalStatement = $pdo->prepare(
        "SELECT COUNT(*)
           FROM anonymous_search_log
          WHERE state_code IS NOT NULL AND TRIM(state_code) <> ''"
    );
    $stateTotalStatement->execute();
    $totals['state_searches'] = (int) $stateTotalStatement->fetchColumn();

    $topStatesStatement = $pdo->prepare(
        "SELECT asl.state_code,
                COALESCE(st.state_name, asl.state_code) AS state_name,
                COUNT(*) AS total
           FROM anonymous_search_log asl
           LEFT JOIN states st ON st.state_code = asl.state_code
          WHERE asl.state_code IS NOT NULL AND TRIM(asl.state_code) <> ''
          GROUP BY asl.state_code, st.state_name
          ORDER BY total DESC, state_name ASC
          LIMIT 10"
    );
    $topStatesStatement->execute();
    $topStates = $topStatesStatement->fetchAll(PDO::FETCH_ASSOC);

    $fieldTotalStatement = $pdo->prepare(
        "SELECT COUNT(*)
           FROM anonymous_search_log
          WHERE field_id IS NOT NULL"
    );
    $fieldTotalStatement->execute();
    $totals['field_searches'] = (int) $fieldTotalStatement->fetchColumn();

    $topFieldsStatement = $pdo->prepare(
        "SELECT f.field_name, COUNT(*) AS total
           FROM anonymous_search_log asl
           JOIN fields_of_study f ON f.field_id = asl.field_id
          WHERE asl.field_id IS NOT NULL
          GROUP BY f.field_id, f.field_name
          ORDER BY total DESC, f.field_name ASC
          LIMIT 10"
    );
    $topFieldsStatement->execute();
    $topFields = $topFieldsStatement->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $exception) {
    // Do not show database details to visitors.
    error_log('Usage statistics search query failed: ' . $exception->getMessage());
    $searchStatsAvailable = false;
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Admin Usage Statistics</h1>
        <p class="text-muted mb-0">Aggregated account, save, and scholarship search activity.</p>
    </div>
</div>

<?php if (!$searchStatsAvailable): ?>
    <div class="alert alert-warning" role="alert">
        Search statistics are not available yet. Apply
        <code>scholarships/database/admin_usage_statistics.sql</code> to the existing
        <code>scholarship_finder</code> database, then refresh this page.
    </div>
<?php endif; ?>

<div class="row g-3 mb-5">
    <?php foreach ([
        ['Registered users by role', $totals['users']],
        ['Scholarship saves by students', $totals['saves']],
        ['State-filter searches', $totals['state_searches']],
        ['Field-filter searches', $totals['field_searches']],
    ] as [$label, $value]): ?>
        <div class="col-6 col-xl-3">
            <div class="card h-100 shadow-sm">
                <div class="card-body">
                    <div class="small text-muted"><?= e($label) ?></div>
                    <div class="display-6 fw-semibold"><?= (int) $value ?></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<section class="mb-5" aria-labelledby="usage-roles-heading">
    <h2 class="h4" id="usage-roles-heading">Users by role</h2>
    <div class="table-responsive">
        <table class="table table-striped table-hover align-middle">
            <caption class="visually-hidden">Registered users counted by role</caption>
            <thead>
                <tr><th scope="col">Role</th><th scope="col">Users</th></tr>
            </thead>
            <tbody>
                <?php foreach ($roleRows as $row): ?>
                    <tr>
                        <th scope="row"><?= e((string) $row['role_label']) ?></th>
                        <td><?= (int) $row['total'] ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="mb-5" aria-labelledby="usage-saved-heading">
    <h2 class="h4" id="usage-saved-heading">Most-saved scholarships</h2>
    <?php if (!$topSaved): ?>
        <p class="text-muted">Students have not saved any scholarships yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle">
                <caption class="visually-hidden">Top scholarships saved by student accounts</caption>
                <thead>
                    <tr>
                        <th scope="col">Rank</th>
                        <th scope="col">Scholarship</th>
                        <th scope="col">Saves</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($topSaved as $index => $row): ?>
                        <tr>
                            <th scope="row"><?= (int) $index + 1 ?></th>
                            <td><?= e((string) $row['title']) ?></td>
                            <td><?= (int) $row['total'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="mb-5" aria-labelledby="usage-states-heading">
    <h2 class="h4" id="usage-states-heading">Most-searched states</h2>
    <?php if (!$searchStatsAvailable): ?>
        <p class="text-muted">State search statistics are unavailable until search logging is set up.</p>
    <?php elseif (!$topStates): ?>
        <p class="text-muted">No state-filter searches have been recorded yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle">
                <caption class="visually-hidden">States ranked by number of search filter requests</caption>
                <thead>
                    <tr>
                        <th scope="col">Rank</th>
                        <th scope="col">State</th>
                        <th scope="col">Searches</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($topStates as $index => $row): ?>
                        <tr>
                            <th scope="row"><?= (int) $index + 1 ?></th>
                            <td><?= e((string) $row['state_name']) ?> (<?= e((string) $row['state_code']) ?>)</td>
                            <td><?= (int) $row['total'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="mb-5" aria-labelledby="usage-fields-heading">
    <h2 class="h4" id="usage-fields-heading">Most-searched fields of study</h2>
    <?php if (!$searchStatsAvailable): ?>
        <p class="text-muted">Field search statistics are unavailable until search logging is set up.</p>
    <?php elseif (!$topFields): ?>
        <p class="text-muted">No field-of-study searches have been recorded yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle">
                <caption class="visually-hidden">Fields of study ranked by number of search filter requests</caption>
                <thead>
                    <tr>
                        <th scope="col">Rank</th>
                        <th scope="col">Field of study</th>
                        <th scope="col">Searches</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($topFields as $index => $row): ?>
                        <tr>
                            <th scope="row"><?= (int) $index + 1 ?></th>
                            <td><?= e((string) $row['field_name']) ?></td>
                            <td><?= (int) $row['total'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
