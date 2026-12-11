<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Auth;
use SeatPass\Core\Database;
use SeatPass\Core\View;
use SeatPass\Models\Event;

$eventId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($eventId === false || $eventId <= 0) {
    View::abort(404, 'Event Not Found', 'The requested event could not be found.');
}

$event = null;
try {
    $eventModel = new Event(Database::getConnection());
    $event = $eventModel->findById((int) $eventId);
} catch (Throwable $e) {
    View::abort(500, 'Database Error', 'Unable to load event details right now.');
}

if ($event === null) {
    View::abort(404, 'Event Not Found', 'The requested event does not exist.');
}

$seatLimit = (int) $event['seat_limit'];
$confirmed = (int) ($event['confirmed_count'] ?? 0);
$waitlisted = (int) ($event['waitlisted_count'] ?? 0);
$remaining = max(0, $seatLimit - $confirmed);
$isClosed = $event['status'] !== 'open';
$eventDateLabel = date('l, F j, Y', strtotime((string) $event['event_date']));
$eventTimeLabel = date('g:i A', strtotime((string) $event['event_time']));
$currentUser = Auth::user();

$pageTitle = $event['title'] . ' — SeatPass';
require __DIR__ . '/partials/header.php';
?>
<div class="mb-3">
    <a href="<?= View::e(View::url('/events.php')) ?>" class="text-decoration-none small">&larr; Back to Events</a>
</div>

<div class="card border-0 shadow-sm overflow-hidden">
    <?php if (!empty($event['banner_path'])): ?>
        <img
            src="<?= View::e(View::url('/uploads/' . basename((string) $event['banner_path']))) ?>"
            alt="<?= View::e((string) $event['title']) ?> banner"
            class="event-banner-hero"
        >
    <?php endif; ?>

    <div class="card-body p-4 p-md-5">
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <span class="badge text-bg-primary-subtle text-primary-emphasis"><?= View::e((string) $event['category']) ?></span>
                    <?php if ($isClosed): ?>
                        <span class="badge text-bg-secondary">Closed</span>
                    <?php elseif ($remaining > 0): ?>
                        <span class="badge text-bg-success"><?= $remaining ?> seats remaining</span>
                    <?php else: ?>
                        <span class="badge text-bg-warning text-dark">Full &bull; Waitlist Open (<?= $waitlisted ?> waiting)</span>
                    <?php endif; ?>
                </div>

                <h1 class="h2 fw-bold mb-3"><?= View::e((string) $event['title']) ?></h1>
                <p class="text-muted mb-4">Organised by <strong><?= View::e((string) $event['organiser_name']) ?></strong></p>

                <h2 class="h6 text-uppercase text-muted fw-bold mb-2">About This Event</h2>
                <p class="mb-0" style="white-space: pre-line;"><?= View::e((string) $event['description']) ?></p>
            </div>

            <div class="col-lg-4">
                <div class="bg-light rounded-4 p-4 border">
                    <h2 class="h6 text-uppercase text-muted fw-bold mb-3">Event Info</h2>
                    <p class="mb-2"><strong>Date:</strong><br><?= View::e($eventDateLabel) ?></p>
                    <p class="mb-2"><strong>Time:</strong><br><?= View::e($eventTimeLabel) ?></p>
                    <p class="mb-3"><strong>Venue:</strong><br><?= View::e((string) $event['venue']) ?></p>
                    <p class="mb-4">
                        <strong>Capacity:</strong><br>
                        <?= $confirmed ?> / <?= $seatLimit ?> confirmed
                        <?php if ($waitlisted > 0): ?>
                            <br><small class="text-muted"><?= $waitlisted ?> on waitlist</small>
                        <?php endif; ?>
                    </p>

                    <?php if ($isClosed): ?>
                        <div class="alert alert-secondary mb-0">Registrations are closed for this event.</div>
                    <?php elseif ($currentUser === null): ?>
                        <a href="<?= View::e(View::url('/login.php')) ?>" class="btn btn-primary w-100 mb-2">Log In to Register</a>
                        <a href="<?= View::e(View::url('/signup.php')) ?>" class="btn btn-outline-primary w-100 btn-sm">Create Account</a>
                    <?php else: ?>
                        <button type="button" class="btn btn-primary w-100" disabled>
                            <?= $remaining > 0 ? 'Register for Seat (Phase 3)' : 'Join Waitlist (Phase 3)' ?>
                        </button>
                        <small class="d-block text-muted text-center mt-2">
                            Ticket issuing &amp; waitlist promotion arrive in Phase 3.
                        </small>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
