<?php
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/scholarship_row_cleaner.php';

$userId = current_user_id();
if ($userId === null) {
    header('Location: ' . APP_URL . '/public/login.php', true, 302);
    exit;
}

$role = normalized_role(current_role());
$isParent = $role === 'parent';
$canManageSaved = in_array($role, ['student', 'parent', 'administrator', 'super-admin'], true);
$tab = ($_GET['tab'] ?? 'matches') === 'saved' ? 'saved' : 'matches';
if ($tab === 'saved' && !$canManageSaved) {
    http_response_code(403);
    exit('You do not have permission to access saved scholarships.');
}

$pdo = db();

// Keep the saved list scoped to the signed-in user. Status is optional in
// existing installations, so the page continues to work with the base schema.
$hasSavedStatus = false;
try {
    $statusColumn = $pdo->query("SHOW COLUMNS FROM saved_scholarships LIKE 'status'");
    $hasSavedStatus = $statusColumn !== false && $statusColumn->fetch(PDO::FETCH_ASSOC) !== false;
} catch (Throwable $exception) {
    $hasSavedStatus = false;
}
$statusSelect = $hasSavedStatus ? 'ss.status,' : "'Interested' AS status,";
$savedStmt = $pdo->prepare(
    "SELECT ss.saved_id, {$statusSelect} ss.saved_at,
            s.scholarship_id, s.title, s.amount, s.deadline, s.official_url,
            p.provider_name
       FROM saved_scholarships ss
       JOIN scholarships s ON s.scholarship_id = ss.scholarship_id
       JOIN providers p ON p.provider_id = s.provider_id
      WHERE ss.user_id = ?
      ORDER BY CASE WHEN s.deadline IS NULL THEN 1 ELSE 0 END, s.deadline ASC, s.title ASC"
);
$savedStmt->execute([$userId]);
$saved = $savedStmt->fetchAll(PDO::FETCH_ASSOC);
$savedScholarshipIds = array_map('intval', array_column($saved, 'scholarship_id'));

// Retain the existing student and linked-student profile matching behavior.
if ($isParent) {
    $profilesStmt = $pdo->prepare(
        "SELECT p.profile_id, p.first_name, p.last_name, p.grade_level, p.state_id, u.email
           FROM parent_student_relationships psr
           JOIN users u ON u.user_id = psr.student_user_id
           JOIN roles r ON r.role_id = u.role_id
           JOIN profiles p ON p.profile_id = (
               SELECT MIN(p2.profile_id) FROM profiles p2 WHERE p2.user_id = u.user_id
           )
          WHERE psr.parent_user_id = ? AND u.is_active = 1 AND r.role_name = 'Student'
          ORDER BY p.first_name, p.last_name, u.email"
    );
} else {
    $profilesStmt = $pdo->prepare(
        'SELECT profile_id, first_name, last_name, grade_level, state_id, NULL AS email
           FROM profiles WHERE user_id = ? ORDER BY profile_id'
    );
}
$profilesStmt->execute([$userId]);
$profiles = $profilesStmt->fetchAll(PDO::FETCH_ASSOC);

$requestedProfileId = filter_var($_GET['profile_id'] ?? null, FILTER_VALIDATE_INT);
$selectedProfileId = $requestedProfileId !== false && $requestedProfileId !== null
    ? (int)$requestedProfileId
    : null;
$profile = null;
if ($isParent && $selectedProfileId !== null) {
    foreach ($profiles as $candidate) {
        if ((int)$candidate['profile_id'] === $selectedProfileId) {
            $profile = $candidate;
            break;
        }
    }
    if (!$profile) {
        http_response_code(404);
        exit('Student profile not found.');
    }
} elseif ($profiles) {
    $profile = $profiles[0];
    $selectedProfileId = (int)$profile['profile_id'];
}

$matches = [];
$appliedFilters = [];
if ($profile) {
    $where = [
        's.scholarship_id IS NOT NULL',
        '(s.deadline >= CURRENT_DATE OR s.deadline IS NULL)',
    ];
    $params = [];

    if (!empty($profile['grade_level'])) {
        $where[] = 'EXISTS (
            SELECT 1 FROM scholarship_grades sg
            JOIN grade_levels gl ON gl.grade_level_id = sg.grade_level_id
            WHERE sg.scholarship_id = s.scholarship_id AND gl.grade_name = :grade_name
        )';
        $params['grade_name'] = $profile['grade_level'];
        $appliedFilters[] = (string)$profile['grade_level'];
    }

    if (!empty($profile['state_id'])) {
        $stateStmt = $pdo->prepare('SELECT state_name, state_code FROM states WHERE state_id = ?');
        $stateStmt->execute([(int)$profile['state_id']]);
        $state = $stateStmt->fetch(PDO::FETCH_ASSOC);
        if ($state) {
            $where[] = '(s.state_id = :state_id OR s.state_code = :state_code OR s.is_national = 1)';
            $params['state_id'] = (int)$profile['state_id'];
            $params['state_code'] = $state['state_code'];
            $appliedFilters[] = (string)$state['state_name'];
        }
    }

    $interestStmt = $pdo->prepare('SELECT COUNT(*) FROM profile_interests WHERE profile_id = ?');
    $interestStmt->execute([(int)$profile['profile_id']]);
    if ((int)$interestStmt->fetchColumn() > 0) {
        $where[] = 'EXISTS (
            SELECT 1 FROM scholarship_fields sf
            JOIN profile_interests pi ON pi.field_id = sf.field_id
            WHERE sf.scholarship_id = s.scholarship_id AND pi.profile_id = :profile_id
        )';
        $params['profile_id'] = (int)$profile['profile_id'];
        $appliedFilters[] = 'selected interests';
    }

    if ($appliedFilters) {
        $matchesStmt = $pdo->prepare(
            'SELECT s.scholarship_id, s.title, s.amount, s.deadline, s.description,
                    s.official_url, s.state_code, s.is_national, s.verification_date,
                    st.state_name, p.provider_name
               FROM scholarships s
               JOIN providers p ON p.provider_id = s.provider_id
               LEFT JOIN states st ON st.state_id = s.state_id
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY s.deadline IS NULL, s.deadline ASC
              LIMIT 100'
        );
        $matchesStmt->execute($params);
        $matches = $matchesStmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

$page_title = 'My Scholarships';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <h1 class="h3 mb-1">My Scholarships</h1>
    <p class="text-muted mb-0">Explore scholarships matched to your profile and manage the ones you save.</p>
  </div>
  <a class="btn btn-outline-primary" href="<?= e(APP_URL) ?>/public/profile.php">Manage <?= $isParent ? 'students' : 'profile' ?></a>
</div>

<ul class="nav nav-tabs mb-4" role="tablist" aria-label="My scholarships">
  <li class="nav-item" role="presentation">
    <a class="nav-link <?= $tab === 'matches' ? 'active' : '' ?>" href="<?= e(APP_URL) ?>/public/my_scholarships.php?tab=matches<?= $selectedProfileId ? '&amp;profile_id=' . (int)$selectedProfileId : '' ?>" role="tab" <?= $tab === 'matches' ? 'aria-current="page"' : '' ?>>Matched Scholarships</a>
  </li>
  <li class="nav-item" role="presentation">
    <a class="nav-link <?= $tab === 'saved' ? 'active' : '' ?>" href="<?= e(APP_URL) ?>/public/my_scholarships.php?tab=saved" role="tab" <?= $tab === 'saved' ? 'aria-current="page"' : '' ?>>Saved Scholarships <span class="badge bg-secondary"><?= count($saved) ?></span></a>
  </li>
</ul>

<?php if ($tab === 'saved'): ?>
  <?php if (!$saved): ?>
    <div class="alert alert-info">You haven't saved any scholarships yet. <a href="<?= e(APP_URL) ?>/public/my_scholarships.php?tab=matches">Browse matched scholarships</a> or <a href="<?= e(APP_URL) ?>/public/search.php">search all scholarships</a>.</div>
  <?php else: ?>
    <?php
      $upcoming = ['30' => [], '60' => [], '90' => []];
      $today = new DateTimeImmutable('today');
      foreach ($saved as $savedRow) {
          if (empty($savedRow['deadline'])) {
              continue;
          }
          try {
              $deadline = new DateTimeImmutable((string)$savedRow['deadline']);
          } catch (Throwable $exception) {
              continue;
          }
          if ($deadline < $today) {
              continue;
          }
          $daysUntil = (int)$today->diff($deadline)->format('%a');
          if ($daysUntil <= 30) {
              $upcoming['30'][] = $savedRow;
          } elseif ($daysUntil <= 60) {
              $upcoming['60'][] = $savedRow;
          } elseif ($daysUntil <= 90) {
              $upcoming['90'][] = $savedRow;
          }
      }
    ?>
    <div class="row g-3 mb-4">
      <?php foreach (['30' => 'Due in 30 Days', '60' => 'Due in 60 Days', '90' => 'Due in 90 Days'] as $days => $label): ?>
        <?php $color = $days === '30' ? 'danger' : ($days === '60' ? 'warning' : 'info'); ?>
        <div class="col-md-4">
          <div class="card shadow-sm h-100 border-<?= $color ?>">
            <div class="card-header bg-<?= $color ?> text-white"><h2 class="h6 mb-0"><?= e($label) ?></h2></div>
            <div class="card-body">
              <?php if (!$upcoming[$days]): ?>
                <p class="text-muted mb-0">No deadlines in this window.</p>
              <?php else: ?>
                <ul class="list-group list-group-flush">
                  <?php foreach ($upcoming[$days] as $item): ?>
                    <li class="list-group-item px-0 d-flex justify-content-between gap-2">
                      <a class="text-truncate" href="scholarship_detail.php?id=<?= (int)$item['scholarship_id'] ?>"><?= e($item['title']) ?></a>
                      <span class="badge bg-secondary flex-shrink-0"><?= e(format_date_us((string)$item['deadline'])) ?></span>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="table-responsive">
      <table class="table table-hover align-middle">
        <thead><tr><th>Scholarship</th><th>Award</th><th>Deadline</th><?php if ($hasSavedStatus): ?><th>Status</th><?php endif; ?><th class="text-end">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($saved as $row): ?>
          <tr>
            <td><a href="scholarship_detail.php?id=<?= (int)$row['scholarship_id'] ?>" class="fw-bold"><?= e($row['title']) ?></a><div class="small text-muted"><?= e($row['provider_name']) ?></div></td>
            <td><?= $row['amount'] !== null ? '$' . number_format((float)$row['amount']) : 'Varies' ?></td>
            <td><?= $row['deadline'] ? e(format_date_us((string)$row['deadline'])) : 'Rolling' ?></td>
            <?php if ($hasSavedStatus): ?>
              <td><select class="form-select form-select-sm status-select" data-saved-id="<?= (int)$row['saved_id'] ?>" style="width:auto">
                <?php foreach (['Interested', 'In Progress', 'Submitted', 'Awarded', 'Not Awarded'] as $status): ?>
                  <option value="<?= e($status) ?>" <?= $row['status'] === $status ? 'selected' : '' ?>><?= e($status) ?></option>
                <?php endforeach; ?>
              </select></td>
            <?php endif; ?>
            <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger unsave-btn" data-saved-id="<?= (int)$row['saved_id'] ?>">Remove</button></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
<?php else: ?>
  <?php if (!$profiles): ?>
    <div class="alert alert-info">
      <?= $isParent ? 'Link a student account and add a grade, state, or interests to see matching scholarships.' : 'Add a grade, state, or interests to your profile to see matching scholarships.' ?>
      <a href="<?= e(APP_URL) ?>/public/profile.php"><?= $isParent ? 'Manage students' : 'Create a profile' ?></a>.
    </div>
  <?php else: ?>
    <?php if ($isParent): ?>
      <form method="get" action="<?= e(APP_URL) ?>/public/my_scholarships.php" class="mb-3 d-flex align-items-end gap-2">
        <input type="hidden" name="tab" value="matches">
        <div>
          <label class="form-label" for="match-profile">Linked student</label>
          <select class="form-select" id="match-profile" name="profile_id">
            <?php foreach ($profiles as $candidate): ?>
              <?php $candidateName = trim((string)($candidate['first_name'] ?? '') . ' ' . (string)($candidate['last_name'] ?? '')); ?>
              <?php if ($candidateName === '') { $candidateName = $candidate['email'] ?: 'Student profile ' . (int)$candidate['profile_id']; } ?>
              <option value="<?= (int)$candidate['profile_id'] ?>" <?= $selectedProfileId === (int)$candidate['profile_id'] ? 'selected' : '' ?>><?= e($candidateName) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button class="btn btn-primary" type="submit">Show matches</button>
      </form>
    <?php endif; ?>

    <?php if ($profile): ?>
      <?php
        $studentName = trim((string)($profile['first_name'] ?? '') . ' ' . (string)($profile['last_name'] ?? ''));
        if ($studentName === '') {
            $studentName = 'this student';
        }
      ?>
      <p class="mb-3">Showing matches for <strong><?= e($studentName) ?></strong><?php if ($appliedFilters): ?> using <?= e(implode(', ', $appliedFilters)) ?>.<?php else: ?> &mdash; add a grade, state, or interests to the profile to see relevant results.<?php endif; ?></p>
      <?php if (!$appliedFilters): ?>
        <div class="alert alert-info">Add a grade, state, or interest to this profile to see relevant matches.</div>
      <?php elseif (!$matches): ?>
        <div class="alert alert-info">No current scholarships match this profile. Update the profile or check back later.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-striped align-middle">
            <thead><tr><th>Scholarship</th><th>Provider</th><th>State</th><th>Award</th><th>Deadline</th><th>Official site</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($matches as $match): ?>
              <?php $isSaved = in_array((int)$match['scholarship_id'], $savedScholarshipIds, true); ?>
              <tr>
                <td><a href="scholarship_detail.php?id=<?= (int)$match['scholarship_id'] ?>" class="fw-bold"><?= e($match['title']) ?></a></td>
                <td><?= e($match['provider_name']) ?></td>
                <td><?= !empty($match['is_national']) ? 'National' : e($match['state_name'] ?? 'State/Local') ?></td>
                <td><?= $match['amount'] !== null ? '$' . number_format((float)$match['amount']) : 'Varies' ?></td>
                <td><?= $match['deadline'] ? e(format_date_us((string)$match['deadline'])) : 'Rolling' ?></td>
                <td><?= !empty($match['official_url']) ? '<a href="' . e($match['official_url']) . '" target="_blank" rel="noopener">Official site</a>' : '—' ?></td>
                <td><button type="button" class="btn btn-sm <?= $isSaved ? 'btn-success' : 'btn-outline-primary' ?> save-btn" data-scholarship-id="<?= (int)$match['scholarship_id'] ?>" <?= $isSaved ? 'disabled' : '' ?>><?= $isSaved ? 'Saved' : 'Save' ?></button></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>

<script>
(function () {
  const csrfToken = <?= json_encode(csrf_token(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

  document.querySelectorAll('.save-btn:not([disabled])').forEach(function (button) {
    button.addEventListener('click', function () {
      button.disabled = true;
      button.textContent = 'Saving...';
      const body = new URLSearchParams({
        scholarship_id: button.dataset.scholarshipId,
        action: 'save',
        csrf_token: csrfToken
      });
      fetch('toggle_save.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: body.toString()
      }).then(function (response) {
        return response.json();
      }).then(function (data) {
        if (!data.success) {
          throw new Error(data.error || 'The scholarship could not be saved.');
        }
        button.textContent = 'Saved';
        button.classList.remove('btn-outline-primary');
        button.classList.add('btn-success');
      }).catch(function (error) {
        alert(error.message);
        button.disabled = false;
        button.textContent = 'Save';
      });
    });
  });

  document.querySelectorAll('.unsave-btn').forEach(function (button) {
    button.addEventListener('click', function () {
      if (!confirm('Remove this scholarship from your saved list?')) return;
      button.disabled = true;
      const body = new URLSearchParams({
        saved_id: button.dataset.savedId,
        scholarship_id: '0',
        action: 'unsave',
        csrf_token: csrfToken
      });
      fetch('toggle_save.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: body.toString()
      }).then(function (response) {
        return response.json();
      }).then(function (data) {
        if (!data.success) throw new Error(data.error || 'The scholarship could not be removed.');
        window.location.reload();
      }).catch(function (error) {
        alert(error.message);
        button.disabled = false;
      });
    });
  });

  document.querySelectorAll('.status-select').forEach(function (select) {
    select.addEventListener('change', function () {
      const body = new URLSearchParams({
        saved_id: select.dataset.savedId,
        status: select.value,
        csrf_token: csrfToken
      });
      fetch('update_saved_status.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: body.toString()
      }).then(function (response) {
        return response.json();
      }).then(function (data) {
        if (!data.success) throw new Error(data.error || 'The status could not be updated.');
      }).catch(function (error) {
        alert(error.message);
      });
    });
  });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
