<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Auth;
use SeatPass\Core\Csrf;
use SeatPass\Core\Database;
use SeatPass\Core\Session;
use SeatPass\Core\View;
use SeatPass\Helpers\BannerUpload;
use SeatPass\Models\Event;
use SeatPass\Services\EventService;

Auth::requireRole('organiser', 'admin');

$currentUser = Auth::user();
assert($currentUser !== null);

$pdo = Database::getConnection();
$eventModel = new Event($pdo);
$eventService = new EventService($eventModel, new BannerUpload($appConfig));

$errors = [];
$editingEvent = null;

if (isset($_GET['edit'])) {
    $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);
    if ($editId === false || $editId <= 0) {
        View::abort(404, 'Event Not Found', 'The event you tried to edit was not found.');
    }
    $editingEvent = $eventModel->findById((int) $editId);
    if ($editingEvent === null) {
        View::abort(404, 'Event Not Found', 'The event you tried to edit was not found.');
    }
    Auth::requireOwnershipOrAdmin((int) $editingEvent['organiser_id']);
}

$formValues = [
    'title' => (string) ($editingEvent['title'] ?? ''),
    'category' => (string) ($editingEvent['category'] ?? 'Workshop'),
    'venue' => (string) ($editingEvent['venue'] ?? ''),
    'event_date' => (string) ($editingEvent['event_date'] ?? date('Y-m-d', strtotime('+7 days'))),
    'event_time' => isset($editingEvent['event_time']) ? substr((string) $editingEvent['event_time'], 0, 5) : '14:00',
    'seat_limit' => (string) ($editingEvent['seat_limit'] ?? '50'),
    'description' => (string) ($editingEvent['description'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::verifyRequest()) {
        Session::flash('danger', 'Your form token expired. Please try again.');
        View::redirect('/manage-events.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'toggle_status') {
        $targetId = (int) ($_POST['event_id'] ?? 0);
        $newStatus = (string) ($_POST['status'] ?? '');
        $res = $eventService->setEventStatus($targetId, $currentUser, $newStatus);
        if ($res['ok']) {
            Session::flash('success', $newStatus === 'closed' ? 'Event closed.' : 'Event reopened.');
        } else {
            Session::flash('danger', (string) ($res['error'] ?? 'Unable to update status.'));
        }
        View::redirect('/manage-events.php');
    }

    foreach (array_keys($formValues) as $key) {
        $formValues[$key] = trim((string) ($_POST[$key] ?? ''));
    }
    $bannerFile = $_FILES['banner'] ?? null;

    if ($action === 'create') {
        $res = $eventService->createEvent($currentUser['id'], $_POST, $bannerFile);
        if ($res['ok']) {
            Session::flash('success', 'Event published successfully!');
            View::redirect('/manage-events.php');
        }
        $errors = $res['errors'];
    } elseif ($action === 'update') {
        $targetId = (int) ($_POST['event_id'] ?? 0);
        $removeBanner = isset($_POST['remove_banner']) && $_POST['remove_banner'] === '1';
        $res = $eventService->updateEvent($targetId, $currentUser, $_POST, $bannerFile, $removeBanner);
        if ($res['ok']) {
            Session::flash('success', 'Event updated successfully!');
            View::redirect('/manage-events.php');
        }
        $errors = $res['errors'];
        if ($editingEvent === null && $targetId > 0) {
            $candidate = $eventModel->findById($targetId);
            if ($candidate !== null && (Auth::isAdmin() || (int) $candidate['organiser_id'] === $currentUser['id'])) {
                $editingEvent = $candidate;
            }
        }
    }
}

$managedEvents = $eventModel->listForManagement(Auth::isAdmin() ? null : $currentUser['id']);
$categories = $eventModel->getCategories();
$isEditing = $editingEvent !== null;

$pageTitle = 'Manage Events — SeatPass';
require __DIR__ . '/partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">Manage Events</h1>
        <p class="text-muted mb-0">
            <?= Auth::isAdmin() ? 'Viewing all platform events (Admin).' : 'Create, edit, and close your events.' ?>
        </p>
    </div>
    <?php if ($isEditing): ?>
        <a href="<?= View::e(View::url('/manage-events.php')) ?>" class="btn btn-outline-secondary btn-sm">+ New Event</a>
    <?php endif; ?>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h2 class="h5 fw-bold mb-3"><?= $isEditing ? 'Edit Event' : 'Publish New Event' ?></h2>

                <?php if (isset($errors['general'])): ?>
                    <div class="alert alert-danger"><?= View::e($errors['general']) ?></div>
                <?php elseif ($errors !== []): ?>
                    <div class="alert alert-danger">
                        Please fix the highlighted fields below before publishing.
                        <?php if (isset($errors['banner'])): ?>
                            <br><strong>Banner:</strong> <?= View::e($errors['banner']) ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= View::e(View::url('/manage-events.php' . ($isEditing ? '?edit=' . (int) $editingEvent['id'] : ''))) ?>" enctype="multipart/form-data" class="needs-validation" novalidate>
                    <?= Csrf::input() ?>
                    <input type="hidden" name="action" value="<?= $isEditing ? 'update' : 'create' ?>">
                    <?php if ($isEditing): ?>
                        <input type="hidden" name="event_id" value="<?= (int) $editingEvent['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="title" class="form-label">Event Title</label>
                        <input type="text" id="title" name="title" class="form-control <?= isset($errors['title']) ? 'is-invalid' : '' ?>" value="<?= View::e($formValues['title']) ?>" minlength="3" maxlength="150" required>
                        <div class="invalid-feedback"><?= View::e($errors['title'] ?? 'Enter an event title (3-150 characters).') ?></div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label for="category" class="form-label">Category</label>
                            <select id="category" name="category" class="form-select <?= isset($errors['category']) ? 'is-invalid' : '' ?>" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= View::e($cat) ?>" <?= $formValues['category'] === $cat ? 'selected' : '' ?>><?= View::e($cat) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback"><?= View::e($errors['category'] ?? 'Select a category.') ?></div>
                        </div>
                        <div class="col-sm-6">
                            <label for="seat_limit" class="form-label">Seat Limit</label>
                            <input type="number" id="seat_limit" name="seat_limit" class="form-control <?= isset($errors['seat_limit']) ? 'is-invalid' : '' ?>" value="<?= View::e($formValues['seat_limit']) ?>" min="1" max="100000" required>
                            <div class="invalid-feedback"><?= View::e($errors['seat_limit'] ?? 'Enter a valid seat limit (min 1).') ?></div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="venue" class="form-label">Venue</label>
                        <input type="text" id="venue" name="venue" class="form-control <?= isset($errors['venue']) ? 'is-invalid' : '' ?>" value="<?= View::e($formValues['venue']) ?>" minlength="2" maxlength="150" required>
                        <div class="invalid-feedback"><?= View::e($errors['venue'] ?? 'Enter the venue name.') ?></div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-sm-6">
                            <label for="event_date" class="form-label">Date</label>
                            <input type="date" id="event_date" name="event_date" class="form-control <?= isset($errors['event_date']) ? 'is-invalid' : '' ?>" value="<?= View::e($formValues['event_date']) ?>" required>
                            <div class="invalid-feedback"><?= View::e($errors['event_date'] ?? 'Select a valid date.') ?></div>
                        </div>
                        <div class="col-sm-6">
                            <label for="event_time" class="form-label">Start Time</label>
                            <input type="time" id="event_time" name="event_time" class="form-control <?= isset($errors['event_time']) ? 'is-invalid' : '' ?>" value="<?= View::e($formValues['event_time']) ?>" required>
                            <div class="invalid-feedback"><?= View::e($errors['event_time'] ?? 'Select a valid start time.') ?></div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="description" class="form-label">Short Description</label>
                        <textarea id="description" name="description" rows="3" class="form-control <?= isset($errors['description']) ? 'is-invalid' : '' ?>" minlength="10" maxlength="5000" required><?= View::e($formValues['description']) ?></textarea>
                        <div class="invalid-feedback"><?= View::e($errors['description'] ?? 'Provide a description (at least 10 characters).') ?></div>
                    </div>

                    <div class="mb-4">
                        <label for="banner" class="form-label">Event Banner (Optional)</label>
                        <input type="file" id="banner" name="banner" accept="image/jpeg,image/png" class="form-control <?= isset($errors['banner']) ? 'is-invalid' : '' ?>">
                        <div class="form-text">JPG or PNG only, max 2 MB.</div>
                        <div class="invalid-feedback"><?= View::e($errors['banner'] ?? 'Invalid banner image.') ?></div>

                        <?php if ($isEditing && !empty($editingEvent['banner_path'])): ?>
                            <div class="mt-2 d-flex align-items-center gap-3">
                                <img src="<?= View::e(View::url('/uploads/' . basename((string) $editingEvent['banner_path']))) ?>" alt="Current banner" class="rounded border" style="width: 72px; height: 48px; object-fit: cover;">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" value="1" id="remove_banner" name="remove_banner">
                                    <label class="form-check-label small" for="remove_banner">Remove current banner</label>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-grow-1"><?= $isEditing ? 'Save Changes' : 'Publish Event' ?></button>
                        <?php if ($isEditing): ?>
                            <a href="<?= View::e(View::url('/manage-events.php')) ?>" class="btn btn-outline-secondary">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-4">
                <h2 class="h5 fw-bold mb-3">Your Events (<?= count($managedEvents) ?>)</h2>

                <?php if ($managedEvents === []): ?>
                    <p class="text-muted mb-0">No events created yet. Use the form to publish your first event.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Event</th>
                                    <th>Schedule</th>
                                    <th>Seats</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($managedEvents as $item): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <?php if (!empty($item['banner_path'])): ?>
                                                    <img
                                                        src="<?= View::e(View::url('/uploads/' . basename((string) $item['banner_path']))) ?>"
                                                        alt="<?= View::e((string) $item['title']) ?> banner"
                                                        class="rounded border flex-shrink-0"
                                                        style="width: 48px; height: 36px; object-fit: cover;"
                                                    >
                                                <?php endif; ?>
                                                <div>
                                                    <a href="<?= View::e(View::url('/event.php?id=' . (int) $item['id'])) ?>" class="fw-semibold text-decoration-none">
                                                        <?= View::e((string) $item['title']) ?>
                                                    </a>
                                                    <div class="small text-muted">
                                                        <?= View::e((string) $item['category']) ?> &bull; <?= View::e((string) $item['venue']) ?>
                                                        <?php if (Auth::isAdmin()): ?>
                                                            <br>By <?= View::e((string) $item['organiser_name']) ?>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="small">
                                            <?= View::e(date('M j, Y', strtotime((string) $item['event_date']))) ?><br>
                                            <span class="text-muted"><?= View::e(date('g:i A', strtotime((string) $item['event_time']))) ?></span>
                                        </td>
                                        <td class="small">
                                            <?= (int) $item['confirmed_count'] ?> / <?= (int) $item['seat_limit'] ?>
                                            <?php if ((int) $item['waitlisted_count'] > 0): ?>
                                                <div class="text-muted"><?= (int) $item['waitlisted_count'] ?> waitlisted</div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($item['status'] === 'open'): ?>
                                                <span class="badge text-bg-success">Open</span>
                                            <?php else: ?>
                                                <span class="badge text-bg-secondary">Closed</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a href="<?= View::e(View::url('/check-in.php?event_id=' . (int) $item['id'])) ?>" class="btn btn-outline-secondary btn-sm">Check-In</a>
                                            <a href="<?= View::e(View::url('/export-csv.php?event_id=' . (int) $item['id'])) ?>" class="btn btn-outline-success btn-sm">CSV</a>
                                            <a href="<?= View::e(View::url('/manage-events.php?edit=' . (int) $item['id'])) ?>" class="btn btn-outline-primary btn-sm">Edit</a>
                                            <form method="post" action="<?= View::e(View::url('/manage-events.php')) ?>" class="d-inline">
                                                <?= Csrf::input() ?>
                                                <input type="hidden" name="action" value="toggle_status">
                                                <input type="hidden" name="event_id" value="<?= (int) $item['id'] ?>">
                                                <?php if ($item['status'] === 'open'): ?>
                                                    <input type="hidden" name="status" value="closed">
                                                    <button type="submit" class="btn btn-outline-warning btn-sm">Close</button>
                                                <?php else: ?>
                                                    <input type="hidden" name="status" value="open">
                                                    <button type="submit" class="btn btn-outline-success btn-sm">Reopen</button>
                                                <?php endif; ?>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
