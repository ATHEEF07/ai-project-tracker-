<?php
require_once __DIR__ . '/includes/auth.php';

$pdo = getDbConnection();
$currentUser = getCurrentUser($pdo);
$demoUsers = getAllDemoUsers($pdo);

$allSkills = $pdo->query("SELECT skill_id, skill_name FROM dbo.AI_Skills ORDER BY skill_name ASC")->fetchAll();
$skillId = isset($_GET['skill_id']) && $_GET['skill_id'] !== '' ? (int) $_GET['skill_id'] : null;

// Call Stored Procedure: sp_FindFreelancersBySkill
$stmt = $pdo->prepare("EXEC dbo.sp_FindFreelancersBySkill @skill_id = ?");
$stmt->execute([$skillId]);
$freelancers = $stmt->fetchAll();
$stmt->closeCursor();

// Fetch skills & services per freelancer for clean display
$skillsMap = [];
foreach ($pdo->query("
    SELECT fs.freelancer_id, s.skill_name, fs.proficiency_level
    FROM dbo.Freelancer_Skills fs
    INNER JOIN dbo.AI_Skills s ON fs.skill_id = s.skill_id
")->fetchAll() as $row) {
    $skillsMap[(int) $row['freelancer_id']][] = $row;
}

$servicesMap = [];
foreach ($pdo->query("
    SELECT freelancer_id, service_title, base_price, delivery_days
    FROM dbo.AI_Services
")->fetchAll() as $row) {
    $servicesMap[(int) $row['freelancer_id']][] = $row;
}

$pageTitle = 'Freelancers & AI Services';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h2 class="mb-1">AI Freelancers &amp; Offered Services</h2>
        <p class="text-muted mb-0">Browse verified AI specialists, skills, and offered services.</p>
    </div>
</div>

<div class="card p-3 mb-4">
    <form method="GET" class="row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label small fw-semibold mb-1">Filter by AI Skill</label>
            <select name="skill_id" class="form-select">
                <option value="">All AI Skills</option>
                <?php foreach ($allSkills as $s): ?>
                    <option value="<?= (int) $s['skill_id'] ?>" <?= $skillId === (int) $s['skill_id'] ? 'selected' : '' ?>>
                        <?= e($s['skill_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-dark flex-grow-1">Search</button>
            <a href="browse_freelancers.php" class="btn btn-outline-secondary">Reset</a>
        </div>
    </form>
</div>

<div class="row g-3">
    <?php foreach ($freelancers as $fr): ?>
        <?php $fid = (int) $fr['freelancer_id']; ?>
        <div class="col-md-6">
            <div class="card p-4 h-100">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div>
                        <h5 class="mb-0"><?= e($fr['full_name']) ?></h5>
                        <div class="text-muted small"><?= e($fr['headline']) ?></div>
                    </div>
                    <span class="badge bg-warning text-dark">
                        Rating: <?= number_format((float) $fr['avg_rating'], 2) ?> / 5
                    </span>
                </div>

                <div class="small text-muted mb-2">
                    Hourly Rate: <strong><?= e(formatCurrency($fr['hourly_rate'])) ?>/hr</strong>
                    &middot; Experience: <strong><?= (int) $fr['experience_years'] ?> yrs</strong>
                    &middot; Assignments: <strong><?= (int) $fr['total_assignments'] ?></strong>
                </div>

                <div class="mb-3">
                    <?php foreach ($skillsMap[$fid] ?? [] as $sk): ?>
                        <span class="skill-badge"><?= e($sk['skill_name']) ?> (<?= e($sk['proficiency_level']) ?>)</span>
                    <?php endforeach; ?>
                </div>

                <?php if (!empty($servicesMap[$fid])): ?>
                    <div class="border-top pt-2 mt-auto">
                        <div class="small fw-semibold mb-1">Offered AI Services:</div>
                        <?php foreach ($servicesMap[$fid] as $sv): ?>
                            <div class="small text-muted">
                                &bull; <strong><?= e($sv['service_title']) ?></strong> — <?= e(formatCurrency($sv['base_price'])) ?> (<?= (int) $sv['delivery_days'] ?> days)
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
