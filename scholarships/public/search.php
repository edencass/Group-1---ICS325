<?php
$page_title = 'Search Scholarships';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/header.php';

$pdo = db();
$states = $pdo->query("SELECT state_code, state_name FROM states ORDER BY state_code = 'NA' DESC, state_name")->fetchAll();
$fields = $pdo->query("SELECT field_id, field_name FROM fields_of_study ORDER BY field_name")->fetchAll();
$categories = $pdo->query("SELECT category_id, category_name FROM categories ORDER BY category_name")->fetchAll();

$stateCode = trim((string)($_GET['state'] ?? ''));
$grade     = (int)($_GET['grade'] ?? 0);
$fieldId   = (int)($_GET['field'] ?? 0);
$keyword   = trim((string)($_GET['q'] ?? ''));
$amountMin = trim((string)($_GET['amount_min'] ?? ''));
$amountMax = trim((string)($_GET['amount_max'] ?? ''));
$deadlineFrom = trim((string)($_GET['deadline_from'] ?? ''));
$deadlineTo = trim((string)($_GET['deadline_to'] ?? ''));
$categoryId = (int)($_GET['category'] ?? 0);
$renewable = (string)($_GET['renewable'] ?? '');
$essayRequired = (string)($_GET['essay_required'] ?? '');
$financialNeedRequired = (string)($_GET['financial_need_required'] ?? '');
$sort = (string)($_GET['sort'] ?? 'deadline_asc');
?>

<h1 class="mb-4">Search Scholarships</h1>

<form id="searchForm" class="row g-2 mb-4 bg-light p-3 rounded" role="search" aria-label="Scholarship search filters">
  <div class="col-md-3">
    <label class="form-label" for="state">State</label>
    <select class="form-select" id="state" name="state">
      <option value="">Any</option>
      <?php foreach ($states as $s): ?>
        <option value="<?= e($s['state_code']) ?>" <?= $s['state_code'] === $stateCode ? 'selected' : '' ?>>
          <?= e($s['state_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <label class="form-label" for="grade">Grade</label>
    <select class="form-select" id="grade" name="grade">
      <option value="">Any</option>
      <?php for ($g = 6; $g <= 12; $g++): ?>
        <option value="<?= $g ?>" <?= $grade === $g ? 'selected' : '' ?>><?= $g ?></option>
      <?php endfor; ?>
    </select>
  </div>
  <div class="col-md-3">
    <label class="form-label" for="field">Field of study</label>
    <select class="form-select" id="field" name="field">
      <option value="">Any</option>
      <?php foreach ($fields as $f): ?>
        <option value="<?= (int)$f['field_id'] ?>" <?= $fieldId === (int)$f['field_id'] ? 'selected' : '' ?>>
          <?= e($f['field_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-4">
    <label class="form-label" for="q">Keyword</label>
    <input class="form-control" id="q" name="q" value="<?= e($keyword) ?>" placeholder="e.g. Google">
  </div>

  <div class="col-md-3">
    <label class="form-label" for="amount_min">Minimum award amount</label>
    <input class="form-control" type="number" id="amount_min" name="amount_min" min="0" step="0.01" value="<?= e($amountMin) ?>" placeholder="Any">
  </div>
  <div class="col-md-3">
    <label class="form-label" for="amount_max">Maximum award amount</label>
    <input class="form-control" type="number" id="amount_max" name="amount_max" min="0" step="0.01" value="<?= e($amountMax) ?>" placeholder="Any">
  </div>
  <div class="col-md-3">
    <label class="form-label" for="deadline_from">Deadline from</label>
    <input class="form-control" type="date" id="deadline_from" name="deadline_from" value="<?= e($deadlineFrom) ?>">
  </div>
  <div class="col-md-3">
    <label class="form-label" for="deadline_to">Deadline to</label>
    <input class="form-control" type="date" id="deadline_to" name="deadline_to" value="<?= e($deadlineTo) ?>">
  </div>
  <div class="col-md-3">
    <label class="form-label" for="category">Category</label>
    <select class="form-select" id="category" name="category">
      <option value="">Any</option>
      <?php foreach ($categories as $category): ?>
        <option value="<?= (int)$category['category_id'] ?>" <?= $categoryId === (int)$category['category_id'] ? 'selected' : '' ?>>
          <?= e($category['category_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-3">
    <label class="form-label" for="sort">Sort by</label>
    <select class="form-select" id="sort" name="sort">
      <?php foreach ([
          'title_asc' => 'Scholarship name (A to Z)',
          'title_desc' => 'Scholarship name (Z to A)',
          'provider_asc' => 'Provider (A to Z)',
          'provider_desc' => 'Provider (Z to A)',
          'deadline_asc' => 'Deadline (soonest first)',
          'deadline_desc' => 'Deadline (latest first)',
          'amount_asc' => 'Dollar amount (lowest first)',
          'amount_desc' => 'Dollar amount (highest first)',
      ] as $value => $label): ?>
        <option value="<?= e($value) ?>" <?= $sort === $value ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <?php foreach ([
      'renewable' => ['Renewable', $renewable],
      'essay_required' => ['Essay required', $essayRequired],
      'financial_need_required' => ['Financial need required', $financialNeedRequired],
  ] as $name => [$label, $selected]): ?>
    <div class="col-md-3">
      <label class="form-label" for="<?= e($name) ?>"><?= e($label) ?></label>
      <select class="form-select" id="<?= e($name) ?>" name="<?= e($name) ?>">
        <option value="">Any</option>
        <option value="Yes" <?= $selected === 'Yes' ? 'selected' : '' ?>>Yes</option>
        <option value="No" <?= $selected === 'No' ? 'selected' : '' ?>>No</option>
      </select>
    </div>
  <?php endforeach; ?>

  <div class="col-12 mt-3 d-flex justify-content-between align-items-center">
    <div class="form-check">
      <input class="form-check-input" type="checkbox" id="show_expired" name="show_expired" value="1" <?= (isset($_GET['show_expired']) && $_GET['show_expired'] == '1') ? 'checked' : '' ?>>
      <label class="form-check-label" for="show_expired">Show expired scholarships</label>
    </div>
    <div>
      <button class="btn btn-primary" type="submit">Search</button>
      <a class="btn btn-link" href="<?= e(APP_URL) ?>/public/search.php">Reset</a>
    </div>
  </div>
</form>

<p id="searchStatus" class="visually-hidden" role="status" aria-live="polite" aria-atomic="true">Loading search results.</p>
<div id="resultsContainer" aria-busy="true">
  <div class="text-center py-5 text-muted">Loading results...</div>
</div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
$(document).ready(function() {
  const resultsContainer = $('#resultsContainer');
  const searchStatus = $('#searchStatus');

  function fetchResults(page = 1, showAll = false) {
    const formData = $('#searchForm').serialize() + '&' + $.param({
      page: page,
      show_all: showAll ? 1 : 0
    });
    resultsContainer.attr('aria-busy', 'true').css('opacity', '0.5');
    searchStatus.text('Updating search results.');

    $.ajax({
      url: 'search_results.php',
      type: 'GET',
      data: formData,
      success: function(response) {
        resultsContainer.html(response).css('opacity', '1').attr('aria-busy', 'false');
        searchStatus.text('Search results updated.');
      },
      error: function() {
        resultsContainer.html('<div class="alert alert-danger">Error loading results.</div>').css('opacity', '1').attr('aria-busy', 'false');
        searchStatus.text('Unable to load search results.');
      }
    });
  }

  $('#searchForm').on('submit', function(e) {
    e.preventDefault();
    fetchResults();
  });

  resultsContainer.on('click', '.results-page-button', function() {
    fetchResults(Number($(this).data('page')), Number($(this).data('show-all')) === 1);
  });

  // Trigger AJAX when dropdowns, range inputs, or checkbox change
  $('#state, #grade, #field, #show_expired, #amount_min, #amount_max, #deadline_from, #deadline_to, #category, #sort, #renewable, #essay_required, #financial_need_required').on('change', function() {
    fetchResults();
  });

  // Trigger AJAX when typing in keyword (with 500ms delay)
  let typingTimer;
  $('#q').on('input', function() {
    clearTimeout(typingTimer);
    typingTimer = setTimeout(fetchResults, 500);
  });

  fetchResults();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
