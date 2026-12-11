<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Auth;
use SeatPass\Core\Database;
use SeatPass\Core\View;
use SeatPass\Models\Checkin;

Auth::requireRole('organiser', 'admin');

$currentUser = Auth::user();
assert($currentUser !== null);

$summary = [
    'totals' => [
        'total_events' => 0,
        'open_events' => 0,
        'confirmed_tickets' => 0,
        'waitlisted_attendees' => 0,
        'total_checkins' => 0,
    ],
    'events' => [],
];
$dbError = null;

try {
    $checkinModel = new Checkin(Database::getConnection());
    $summary = $checkinModel->getDashboardSummary(Auth::isAdmin() ? null : $currentUser['id']);
} catch (Throwable $e) {
    $dbError = 'Unable to load dashboard totals right now.';
}

$totals = $summary['totals'];
$events = $summary['events'];

$pageTitle = 'Dashboard — SeatPass';
require __DIR__ . '/partials/header.php';
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1"><?= Auth::isAdmin() ? 'Admin Dashboard' : 'Organiser Dashboard' ?></h1>
        <p class="text-muted mb-0">
            <?= Auth::isAdmin() ? 'Platform-wide totals across all events and attendees.' : 'Live totals across your published events.' ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= View::e(View::url('/manage-events.php')) ?>" class="btn btn-primary btn-sm">Manage Events</a>
        <a href="<?= View::e(View::url('/check-in.php')) ?>" class="btn btn-outline-success btn-sm">Open Check-In</a>
    </div>
</div>

<?php if ($dbError !== null): ?>
    <div class="alert alert-warning"><?= View::e($dbError) ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold mb-1">Total Events</div>
                <div class="display-6 fw-bold text-dark"><?= (int) $totals['total_events'] ?></div>
                <div class="small text-muted"><?= (int) $totals['open_events'] ?> open</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold mb-1">Confirmed Tickets</div>
                <div class="display-6 fw-bold text-primary"><?= (int) $totals['confirmed_tickets'] ?></div>
                <div class="small text-muted">Active seats claimed</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold mb-1">Waitlisted Attendees</div>
                <div class="display-6 fw-bold text-warning"><?= (int) $totals['waitlisted_attendees'] ?></div>
                <div class="small text-muted">Waiting in queue</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small text-uppercase fw-semibold mb-1">Live Check-Ins</div>
                <div class="display-6 fw-bold text-success"><?= (int) $totals['total_checkins'] ?></div>
                <div class="small text-muted">Checked in at door</div>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-4">
        <h2 class="h5 fw-bold mb-3">Event Attendance Breakdown</h2>
        <?php if ($events === []): ?>
            <p class="text-muted mb-0">No events found yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Event</th>
                            <th>Date</th>
                            <th>Confirmed</th>
                            <th>Waitlisted</th>
                            <th>Checked In</th>
                            <th>Status</th>
                            <th class="text-end">Tools</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($events as $ev): ?>
                            <tr>
                                <td>
                                    <a href="<?= View::e(View::url('/event.php?id=' . (int) $ev['id'])) ?>" class="fw-semibold text-decoration-none">
                                        <?= View::e((string) $ev['title']) ?>
                                    </a>
                                    <?php if (Auth::isAdmin()): ?>
                                        <div class="small text-muted">By <?= View::e((string) $ev['organiser_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted"><?= View::e(date('M j, Y', strtotime((string) $ev['event_date']))) ?></td>
                                <td><?= (int) $ev['confirmed_count'] ?> / <?= (int) $ev['seat_limit'] ?></td>
                                <td><?= (int) $ev['waitlisted_count'] ?></td>
                                <td class="fw-semibold text-success"><?= (int) $ev['checked_in_count'] ?></td>
                                <td>
                                    <span class="badge <?= $ev['status'] === 'open' ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                        <?= View::e(ucfirst((string) $ev['status'])) ?>
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="<?= View::e(View::url('/check-in.php?event_id=' . (int) $ev['id'])) ?>" class="btn btn-outline-primary btn-sm">Check-In</a>
                                    <a href="<?= View::e(View::url('/export-csv.php?event_id=' . (int) $ev['id'])) ?>" class="btn btn-outline-success btn-sm">CSV</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
