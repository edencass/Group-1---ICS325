<?php
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/scholarship_row_cleaner.php'; 

$pdo = db();

$stateCode = trim((string)($_GET['state'] ?? ''));
$grade     = (int)($_GET['grade'] ?? 0);
$fieldId   = (int)($_GET['field'] ?? 0);
$keyword   = trim((string)($_GET['q'] ?? ''));
$showExpired = isset($_GET['show_expired']) && $_GET['show_expired'] == '1';
$amountMin = trim((string)($_GET['amount_min'] ?? ''));
$amountMax = trim((string)($_GET['amount_max'] ?? ''));
$deadlineFrom = trim((string)($_GET['deadline_from'] ?? ''));
$deadlineTo = trim((string)($_GET['deadline_to'] ?? ''));
$categoryId = (int)($_GET['category'] ?? 0);
$sort = (string)($_GET['sort'] ?? 'deadline_asc');

// --- ANONYMOUS SEARCH LOGGING ---
if (isset($_GET['state']) || isset($_GET['grade']) || isset($_GET['field']) || isset($_GET['q'])) {
    try {
        $log = $pdo->prepare('INSERT INTO anonymous_search_log (state_code, grade, field_id) VALUES (?, ?, ?)');
        $log->execute([$stateCode ?: null, $grade ?: null, $fieldId ?: null]);
    } catch (PDOException $e) {
        error_log('Search logging failed: ' . $e->getMessage());
    }
}

$where  = ["s.scholarship_id IS NOT NULL"];
$params = [];

// 1. Hide expired scholarships by default
if (!$showExpired) {
    $where[] = "(s.deadline >= CURRENT_DATE OR s.deadline IS NULL)";
}

// 2. Filter by State
if ($stateCode !== '') {
    $where[] = "(s.state_code = :state OR s.is_national = 1)";
    $params['state'] = $stateCode;
}

// 3. Filter by Grade
if ($grade >= 6 && $grade <= 12) {
    $where[] = "EXISTS (
        SELECT 1 FROM scholarship_grades sg
        JOIN grade_levels gl ON gl.grade_level_id = sg.grade_level_id
        WHERE sg.scholarship_id = s.scholarship_id AND gl.grade_name = :grade_name
    )";
    $params['grade_name'] = 'Grade ' . $grade;
}

// 4. Filter by Field of Interest
if ($fieldId > 0) {
    $where[] = "EXISTS (
        SELECT 1 FROM scholarship_fields sf
        WHERE sf.scholarship_id = s.scholarship_id AND sf.field_id = :field_id
    )";
    $params['field_id'] = $fieldId;
}

// 5. Keyword Search (FIXED: unique parameter names for each column)
if ($keyword !== '') {
    $where[] = '(s.title LIKE :kw_title OR p.provider_name LIKE :kw_provider OR s.description LIKE :kw_desc)';
    $params['kw_title'] = '%' . $keyword . '%';
    $params['kw_provider'] = '%' . $keyword . '%';
    $params['kw_desc'] = '%' . $keyword . '%';
}

// 6. Award amount range
if ($amountMin !== '' && is_numeric($amountMin) && (float)$amountMin >= 0) {
    $where[] = 's.amount >= :amount_min';
    $params['amount_min'] = (float)$amountMin;
}
if ($amountMax !== '' && is_numeric($amountMax) && (float)$amountMax >= 0) {
    $where[] = 's.amount <= :amount_max';
    $params['amount_max'] = (float)$amountMax;
}

// 7. Deadline range
$isValidDate = static function (string $value): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
};
if ($isValidDate($deadlineFrom)) {
    $where[] = 's.deadline >= :deadline_from';
    $params['deadline_from'] = $deadlineFrom;
}
if ($isValidDate($deadlineTo)) {
    $where[] = 's.deadline <= :deadline_to';
    $params['deadline_to'] = $deadlineTo;
}

// 8. Category
if ($categoryId > 0) {
    $where[] = 'EXISTS (
        SELECT 1 FROM scholarship_categories sc
        WHERE sc.scholarship_id = s.scholarship_id AND sc.category_id = :category_id
    )';
    $params['category_id'] = $categoryId;
}

// 9. Sort results
$sortOrders = [
    'title_asc' => 's.title ASC, s.scholarship_id ASC',
    'title_desc' => 's.title DESC, s.scholarship_id ASC',
    'provider_asc' => 'p.provider_name ASC, s.title ASC, s.scholarship_id ASC',
    'provider_desc' => 'p.provider_name DESC, s.title ASC, s.scholarship_id ASC',
    'deadline_asc' => 's.deadline IS NULL, s.deadline ASC, s.scholarship_id ASC',
    'deadline_desc' => 's.deadline IS NULL, s.deadline DESC, s.scholarship_id ASC',
    'amount_asc' => 's.amount IS NULL, s.amount ASC, s.deadline IS NULL, s.deadline ASC, s.scholarship_id ASC',
    'amount_desc' => 's.amount IS NULL, s.amount DESC, s.deadline IS NULL, s.deadline ASC, s.scholarship_id ASC',
];
$orderBy = $sortOrders[$sort] ?? $sortOrders['deadline_asc'];
$pageSize = 30;
$showAll = ($_GET['show_all'] ?? '') === '1';
$page = max(1, (int)($_GET['page'] ?? 1));

// 9. Renewable, essay, and financial-need requirements
foreach ([
    'renewable' => ['renewable', '$.renewable'],
    'essay_required' => ['essay_required', '$.essay'],
    'financial_need_required' => ['financial_need_required', '$.financial_need'],
] as $filter => [$column, $jsonPath]) {
    $value = (string)($_GET[$filter] ?? '');
    if (in_array($value, ['Yes', 'No'], true)) {
        $descriptionValue = "NULLIF(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(s.description), s.description, '{}'), '{$jsonPath}')), 'Unknown')";
        $where[] = "COALESCE({$descriptionValue}, NULLIF(s.{$column}, '')) = :{$filter}";
        $params[$filter] = $value;
    }
}

$fromWhere = "FROM scholarships s
          JOIN providers p ON p.provider_id = s.provider_id
          LEFT JOIN states st ON st.state_id = s.state_id
         WHERE " . implode(' AND ', $where);
$countStmt = $pdo->prepare("SELECT COUNT(*) {$fromWhere}");
$countStmt->execute($params);
$totalResults = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalResults / $pageSize));
$page = min($page, $totalPages);
$offset = ($page - 1) * $pageSize;

$sql = "SELECT s.scholarship_id, s.title, s.amount, s.deadline, s.description,
               s.official_url, s.state_code, s.is_national, s.verification_date,
               st.state_name,
               p.provider_name
          {$fromWhere}
         ORDER BY {$orderBy}";
if (!$showAll) {
    $sql .= " LIMIT {$pageSize} OFFSET {$offset}";
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();
$firstResult = $totalResults === 0 ? 0 : ($showAll ? 1 : $offset + 1);
$lastResult = $showAll ? $totalResults : min($offset + $pageSize, $totalResults);
?>

<p class="text-muted small mb-3">
  Showing <?= $firstResult ?>-<?= $lastResult ?> of <?= $totalResults ?> result<?= $totalResults === 1 ? '' : 's' ?>.
</p>

<?php include __DIR__ . '/responsive.php'; ?>

<?php if ($totalResults > $pageSize): ?>
  <nav class="d-flex justify-content-center align-items-center gap-2 my-3" aria-label="Search result pages">
    <?php if ($showAll): ?>
      <button class="btn btn-outline-primary results-page-button" type="button" data-page="1" data-show-all="0">Show 30 per page</button>
    <?php else: ?>
      <button class="btn btn-outline-primary results-page-button" type="button" data-page="<?= max(1, $page - 1) ?>" data-show-all="0" <?= $page <= 1 ? 'disabled' : '' ?>>Previous</button>
      <span class="text-muted">Page <?= $page ?> of <?= $totalPages ?></span>
      <button class="btn btn-outline-primary results-page-button" type="button" data-page="<?= min($totalPages, $page + 1) ?>" data-show-all="0" <?= $page >= $totalPages ? 'disabled' : '' ?>>Next</button>
      <button class="btn btn-link results-page-button" type="button" data-page="1" data-show-all="1">Show all results</button>
    <?php endif; ?>
  </nav>
<?php endif; ?>
