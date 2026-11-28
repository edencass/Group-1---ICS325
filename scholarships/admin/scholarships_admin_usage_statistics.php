<?php
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/db.php';

require_role(['Administrator', 'Super-admin']);

$page_title = 'Usage Statistics';
$pdo = db();

$usersByRole = $pdo->query(
    "SELECT r.role_name, COUNT(u.user_id) AS total
       FROM roles r
       LEFT JOIN users u ON u.role_id = r.role_id
      GROUP BY r.role_id, r.role_name
      ORDER BY total DESC, r.role_name"
)->fetchAll(PDO::FETCH_ASSOC);

$mostSaved = $pdo->query(
    "SELECT s.title, COUNT(ss.saved_id) AS total
       FROM saved_scholarships ss
       JOIN scholarships s ON s.scholarship_id = ss.scholarship_id
      GROUP BY s.scholarship_id, s.title
      ORDER BY total DESC, s.title
      LIMIT 10"
)->fetchAll(PDO::FETCH_ASSOC);

$mostSearchedStates = $pdo->query(
    "SELECT COALESCE(st.state_name, asl.state_code) AS label,
            COUNT(*) AS total
       FROM anonymous_search_log asl
       LEFT JOIN states st ON st.state_code = asl.state_code
      WHERE asl.state_code IS NOT NULL
        AND asl.state_code <> ''
      GROUP BY asl.state_code, st.state_name
      ORDER BY total DESC, label
      LIMIT 10"
)->fetchAll(PDO::FETCH_ASSOC);

$mostSearchedFields = $pdo->query(
    "SELECT fos.field_name AS label, COUNT(*) AS total
       FROM anonymous_search_log asl
       JOIN fields_of_study fos ON fos.field_id = asl.field_id
      WHERE asl.field_id IS NOT NULL
      GROUP BY fos.field_id, fos.field_name
      ORDER BY total DESC, label
      LIMIT 10"
)->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../includes/header.php';
?>

<h1 class="h3 mb-4">Admin Usage Statistics</h1>

<section class="mb-5" aria-labelledby="users-role-heading">
  <h2 class="h4" id="users-role-heading">Users by role</h2>
  <?php if (!$usersByRole): ?>
    <p class="text-muted">No user or role data is available.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-striped">
        <thead>
          <tr><th scope="col">Role</th><th scope="col">Users</th></tr>
        </thead>
        <tbody>
        <?php foreach ($usersByRole as $row): ?>
          <tr>
            <th scope="row"><?= e($row['role_name']) ?></th>
            <td><?= (int)$row['total'] ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="mb-5" aria-labelledby="saved-heading">
  <h2 class="h4" id="saved-heading">Most-saved scholarships</h2>
  <?php if (!$mostSaved): ?>
    <p class="text-muted">No saved scholarships yet.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-striped">
        <thead>
          <tr><th scope="col">Scholarship</th><th scope="col">Saves</th></tr>
        </thead>
        <tbody>
        <?php foreach ($mostSaved as $row): ?>
          <tr>
            <th scope="row"><?= e($row['title']) ?></th>
            <td><?= (int)$row['total'] ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="mb-5" aria-labelledby="states-heading">
  <h2 class="h4" id="states-heading">Most-searched states</h2>
  <?php if (!$mostSearchedStates): ?>
    <p class="text-muted">No state-filter searches recorded yet.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-striped">
        <thead>
          <tr><th scope="col">State</th><th scope="col">Searches</th></tr>
        </thead>
        <tbody>
        <?php foreach ($mostSearchedStates as $row): ?>
          <tr>
            <th scope="row"><?= e($row['label']) ?></th>
            <td><?= (int)$row['total'] ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="mb-5" aria-labelledby="fields-heading">
  <h2 class="h4" id="fields-heading">Most-searched fields of study</h2>
  <?php if (!$mostSearchedFields): ?>
    <p class="text-muted">No field-of-study searches recorded yet.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-striped">
        <thead>
          <tr><th scope="col">Field</th><th scope="col">Searches</th></tr>
        </thead>
        <tbody>
        <?php foreach ($mostSearchedFields as $row): ?>
          <tr>
            <th scope="row"><?= e($row['label']) ?></th>
            <td><?= (int)$row['total'] ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
