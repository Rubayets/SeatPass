<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Database;
use SeatPass\Core\View;
use SeatPass\Models\Event;

$filters = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'category' => trim((string) ($_GET['category'] ?? '')),
    'availability' => trim((string) ($_GET['availability'] ?? '')),
];
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($appConfig['events_per_page'] ?? 10);

$categories = Event::DEFAULT_CATEGORIES;
$result = [
    'items' => [],
    'total' => 0,
    'page' => 1,
    'per_page' => $perPage,
    'total_pages' => 1,
];
$dbError = null;

try {
    $eventModel = new Event(Database::getConnection());
    $categories = $eventModel->getCategories();
    $result = $eventModel->listPublicUpcoming($filters, $page, $perPage);
} catch (Throwable $e) {
    $dbError = 'Unable to load events right now. Please verify your database setup.';
}

$buildPageUrl = static function (int $targetPage) use ($filters): string {
    $query = array_filter([
        'q' => $filters['q'],
        'category' => $filters['category'],
        'availability' => $filters['availability'],
        'page' => (string) $targetPage,
    ], static fn (string $v): bool => $v !== '');

    return View::url('/events.php?' . http_build_query($query));
};

$pageTitle = 'Upcoming Events — SeatPass';
require __DIR__ . '/partials/header.php';
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Upcoming Events</h1>
        <p class="text-muted mb-0">Find campus and community events, check remaining seats, or join a waitlist.</p>
    </div>
    <span class="text-muted small"><?= (int) $result['total'] ?> upcoming event(s)</span>
</div>

<form method="get" action="<?= View::e(View::url('/events.php')) ?>" class="card border-0 shadow-sm p-3 mb-4">
    <div class="row g-2 align-items-end">
        <div class="col-md-5">
            <label for="q" class="form-label small text-muted mb-1">Search by Title</label>
            <input
                type="text"
                id="q"
                name="q"
                class="form-control"
                placeholder="e.g. Web Workshop, Hackathon..."
                value="<?= View::e($filters['q']) ?>"
            >
        </div>
        <div class="col-md-3">
            <label for="category" class="form-label small text-muted mb-1">Category</label>
            <select id="category" name="category" class="form-select">
                <option value="">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= View::e($cat) ?>" <?= $filters['category'] === $cat ? 'selected' : '' ?>>
                        <?= View::e($cat) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label for="availability" class="form-label small text-muted mb-1">Availability</label>
            <select id="availability" name="availability" class="form-select">
                <option value="">Any</option>
                <option value="available" <?= $filters['availability'] === 'available' ? 'selected' : '' ?>>Seats Available</option>
                <option value="waitlist" <?= $filters['availability'] === 'waitlist' ? 'selected' : '' ?>>Waitlist Only</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary w-100">Filter</button>
            <?php if ($filters['q'] !== '' || $filters['category'] !== '' || $filters['availability'] !== ''): ?>
                <a href="<?= View::e(View::url('/events.php')) ?>" class="btn btn-outline-secondary">Reset</a>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php if ($dbError !== null): ?>
    <div class="alert alert-warning"><?= View::e($dbError) ?></div>
<?php elseif ($result['items'] === []): ?>
    <div class="card border-0 shadow-sm p-5 text-center">
        <h2 class="h5 fw-semibold mb-2">No matching upcoming events</h2>
        <p class="text-muted mb-0">Try clearing your search or checking back later for new events.</p>
    </div>
<?php else: ?>
    <div class="row g-4 mb-4">
        <?php foreach ($result['items'] as $event): ?>
            <?php require __DIR__ . '/partials/event-card.php'; ?>
        <?php endforeach; ?>
    </div>

    <?php if ($result['total_pages'] > 1): ?>
        <nav aria-label="Events pagination">
            <ul class="pagination justify-content-center">
                <li class="page-item <?= $result['page'] <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= View::e($buildPageUrl(max(1, $result['page'] - 1))) ?>">Previous</a>
                </li>
                <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
                    <li class="page-item <?= $p === $result['page'] ? 'active' : '' ?>">
                        <a class="page-link" href="<?= View::e($buildPageUrl($p)) ?>"><?= $p ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= $result['page'] >= $result['total_pages'] ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= View::e($buildPageUrl(min($result['total_pages'], $result['page'] + 1))) ?>">Next</a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/partials/footer.php'; ?>
