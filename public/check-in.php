<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Auth;
use SeatPass\Core\Database;
use SeatPass\Core\View;
use SeatPass\Models\Checkin;
use SeatPass\Models\Event;

Auth::requireRole('organiser', 'admin');

$currentUser = Auth::user();
assert($currentUser !== null);

$pdo = Database::getConnection();
$eventModel = new Event($pdo);
$checkinModel = new Checkin($pdo);

$managedEvents = $eventModel->listForManagement(Auth::isAdmin() ? null : $currentUser['id']);
$selectedEventId = filter_var($_GET['event_id'] ?? null, FILTER_VALIDATE_INT);
$search = trim((string) ($_GET['q'] ?? ''));

$selectedEvent = null;
if ($selectedEventId !== false && $selectedEventId > 0) {
    $candidate = $eventModel->findById((int) $selectedEventId);
    if ($candidate === null) {
        View::abort(404, 'Event Not Found', 'The selected event does not exist.');
    }
    Auth::requireOwnershipOrAdmin((int) $candidate['organiser_id']);
    $selectedEvent = $candidate;
} elseif ($managedEvents !== []) {
    $selectedEvent = $eventModel->findById((int) $managedEvents[0]['id']);
}

$confirmedRoster = [];
$waitlistRoster = [];
$checkedInCount = 0;

if ($selectedEvent !== null) {
    $eid = (int) $selectedEvent['id'];
    $confirmedRoster = $checkinModel->getConfirmedRosterForEvent($eid, $search);
    $waitlistRoster = $checkinModel->getWaitlistRosterForEvent($eid);
    $checkedInCount = $checkinModel->countCheckedInForEvent($eid);
}

$pageTitle = 'Door Check-In — SeatPass';
require __DIR__ . '/partials/header.php';
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Door Check-In &amp; Rosters</h1>
        <p class="text-muted mb-0">Search attendees or enter a ticket code to check guests in live without reloading.</p>
    </div>
    <?php if ($selectedEvent !== null): ?>
        <a href="<?= View::e(View::url('/export-csv.php?event_id=' . (int) $selectedEvent['id'])) ?>" class="btn btn-outline-success btn-sm">
            Export Confirmed CSV
        </a>
    <?php endif; ?>
</div>

<?php if ($managedEvents === []): ?>
    <div class="card border-0 shadow-sm p-5 text-center">
        <h2 class="h5 fw-semibold mb-2">No events available</h2>
        <p class="text-muted mb-3">Publish an event first to manage attendee rosters and door check-ins.</p>
        <div>
            <a href="<?= View::e(View::url('/manage-events.php')) ?>" class="btn btn-primary">Go to Manage Events</a>
        </div>
    </div>
<?php else: ?>
    <div class="card border-0 shadow-sm p-3 mb-4">
        <form method="get" action="<?= View::e(View::url('/check-in.php')) ?>" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label for="event_id" class="form-label small text-muted mb-1">Select Event</label>
                <select id="event_id" name="event_id" class="form-select" onchange="this.form.submit()">
                    <?php foreach ($managedEvents as $ev): ?>
                        <option value="<?= (int) $ev['id'] ?>" <?= $selectedEvent !== null && (int) $selectedEvent['id'] === (int) $ev['id'] ? 'selected' : '' ?>>
                            <?= View::e((string) $ev['title']) ?> (<?= View::e(date('M j, Y', strtotime((string) $ev['event_date']))) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-5">
                <label for="q" class="form-label small text-muted mb-1">Search Attendee Name or Ticket Code</label>
                <input type="text" id="q" name="q" class="form-control" value="<?= View::e($search) ?>" placeholder="e.g. Alex or SP-1A2B3C4D">
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">Search</button>
                <?php if ($search !== ''): ?>
                    <a href="<?= View::e(View::url('/check-in.php?event_id=' . (int) $selectedEvent['id'])) ?>" class="btn btn-outline-secondary">Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <?php if ($selectedEvent !== null): ?>
        <div id="checkin-app"
             data-checkin-url="<?= View::e(View::url('/api/checkin.php')) ?>"
             data-event-id="<?= (int) $selectedEvent['id'] ?>">

            <div class="row g-3 mb-4">
                <div class="col-md-7">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <h2 class="h6 text-uppercase text-muted fw-bold mb-2">Quick Check-In by Ticket Code</h2>
                            <form id="code-checkin-form" class="d-flex gap-2 needs-validation" novalidate>
                                <input
                                    type="text"
                                    id="ticket_code_input"
                                    class="form-control font-monospace text-uppercase"
                                    placeholder="Enter ticket code (e.g. SP-A1B2C3D4)"
                                    required
                                >
                                <button type="submit" id="code-checkin-btn" class="btn btn-success text-nowrap">Check In</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-md-5">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body d-flex justify-content-around align-items-center text-center">
                            <div>
                                <div class="h3 fw-bold text-success mb-0" id="checked-in-count"><?= $checkedInCount ?></div>
                                <div class="small text-muted">Checked In</div>
                            </div>
                            <div class="vr"></div>
                            <div>
                                <div class="h3 fw-bold text-primary mb-0"><?= (int) $selectedEvent['confirmed_count'] ?> / <?= (int) $selectedEvent['seat_limit'] ?></div>
                                <div class="small text-muted">Confirmed</div>
                            </div>
                            <div class="vr"></div>
                            <div>
                                <div class="h3 fw-bold text-warning mb-0"><?= count($waitlistRoster) ?></div>
                                <div class="small text-muted">Waitlisted</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div id="checkin-feedback" class="d-none alert" role="alert"></div>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold mb-3">Confirmed Attendee Roster (<?= count($confirmedRoster) ?>)</h2>
                    <?php if ($confirmedRoster === []): ?>
                        <p class="text-muted mb-0">No matching confirmed attendees for this event.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Attendee</th>
                                        <th>Ticket Code</th>
                                        <th>Status</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($confirmedRoster as $row): ?>
                                        <?php $isCheckedIn = !empty($row['checked_in_at']); ?>
                                        <tr data-ticket-row="<?= (int) $row['ticket_id'] ?>">
                                            <td>
                                                <div class="fw-semibold"><?= View::e((string) $row['attendee_name']) ?></div>
                                                <div class="small text-muted"><?= View::e((string) $row['attendee_email']) ?></div>
                                            </td>
                                            <td><code><?= View::e((string) $row['ticket_code']) ?></code></td>
                                            <td class="js-checkin-status">
                                                <?php if ($isCheckedIn): ?>
                                                    <span class="badge text-bg-success">Checked In</span>
                                                    <div class="small text-muted"><?= View::e((string) $row['checked_in_at']) ?></div>
                                                <?php else: ?>
                                                    <span class="badge text-bg-secondary">Not Checked In</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end js-checkin-action">
                                                <?php if ($isCheckedIn): ?>
                                                    <span class="text-success small fw-semibold">Done</span>
                                                <?php else: ?>
                                                    <button
                                                        type="button"
                                                        class="btn btn-sm btn-success js-checkin-btn"
                                                        data-ticket-id="<?= (int) $row['ticket_id'] ?>"
                                                    >
                                                        Mark Checked In
                                                    </button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold mb-3">Waitlist Roster (<?= count($waitlistRoster) ?>)</h2>
                    <?php if ($waitlistRoster === []): ?>
                        <p class="text-muted mb-0">No attendees currently on the waitlist.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Queue #</th>
                                        <th>Attendee</th>
                                        <th>Waitlisted At</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($waitlistRoster as $index => $wait): ?>
                                        <tr>
                                            <td><span class="badge text-bg-warning text-dark">#<?= $index + 1 ?></span></td>
                                            <td>
                                                <div class="fw-semibold"><?= View::e((string) $wait['attendee_name']) ?></div>
                                                <div class="small text-muted"><?= View::e((string) $wait['attendee_email']) ?></div>
                                            </td>
                                            <td class="small text-muted"><?= View::e((string) $wait['waitlisted_at']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<script src="<?= View::e(View::url('/assets/js/check-in.js')) ?>"></script>
<?php require __DIR__ . '/partials/footer.php'; ?>
