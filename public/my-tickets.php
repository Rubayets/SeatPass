<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Auth;
use SeatPass\Core\Database;
use SeatPass\Core\View;
use SeatPass\Models\Ticket;

Auth::requireAuth();

$tickets = [];
$dbError = null;
$now = new DateTimeImmutable();

try {
    $ticketModel = new Ticket(Database::getConnection());
    $tickets = $ticketModel->listByUser((int) Auth::id());
} catch (Throwable $e) {
    $dbError = 'Unable to load your tickets right now. Please verify database connectivity.';
}

$pageTitle = 'My Tickets — SeatPass';
require __DIR__ . '/partials/header.php';
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">My Tickets</h1>
        <p class="text-muted mb-0">View confirmed QR tickets, check your waitlist queue position, or cancel registrations.</p>
    </div>
    <a href="<?= View::e(View::url('/events.php')) ?>" class="btn btn-outline-primary btn-sm">Browse Events</a>
</div>

<div id="ticket-feedback" class="d-none alert" role="alert"></div>

<?php if ($dbError !== null): ?>
    <div class="alert alert-warning"><?= View::e($dbError) ?></div>
<?php elseif ($tickets === []): ?>
    <div class="card border-0 shadow-sm p-5 text-center">
        <h2 class="h5 fw-semibold mb-2">No tickets yet</h2>
        <p class="text-muted mb-3">Explore upcoming community events and claim your first seat.</p>
        <div>
            <a href="<?= View::e(View::url('/events.php')) ?>" class="btn btn-primary">Find an Event</a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-4" id="tickets-list" data-cancel-url="<?= View::e(View::url('/api/cancel-ticket.php')) ?>">
        <?php foreach ($tickets as $ticket): ?>
            <?php
            $status = (string) $ticket['status'];
            $eventStartStr = $ticket['event_date'] . ' ' . $ticket['event_time'];
            $eventStart = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $eventStartStr) ?: new DateTimeImmutable($eventStartStr);
            $canCancel = in_array($status, ['confirmed', 'waitlisted'], true) && $eventStart > $now && empty($ticket['checked_in_at']);
            ?>
            <div class="col-md-6 col-lg-4" data-ticket-card="<?= (int) $ticket['id'] ?>">
                <div class="card h-100 border-0 shadow-sm">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <span class="badge text-bg-light text-dark border"><?= View::e((string) $ticket['event_category']) ?></span>
                            <span class="badge js-status-badge <?php
                                echo match ($status) {
                                    'confirmed' => 'text-bg-success',
                                    'waitlisted' => 'text-bg-warning text-dark',
                                    default => 'text-bg-secondary',
                                };
                            ?>">
                                <?php if ($status === 'waitlisted'): ?>
                                    Waitlisted (#<?= (int) ($ticket['waitlist_position'] ?? 1) ?>)
                                <?php else: ?>
                                    <?= View::e(ucfirst($status)) ?>
                                <?php endif; ?>
                            </span>
                        </div>

                        <h2 class="h5 fw-bold mb-2">
                            <a href="<?= View::e(View::url('/event.php?id=' . (int) $ticket['event_id'])) ?>" class="text-decoration-none text-dark">
                                <?= View::e((string) $ticket['event_title']) ?>
                            </a>
                        </h2>
                        <p class="small text-muted mb-1">
                            <strong>When:</strong> <?= View::e(date('M j, Y', strtotime((string) $ticket['event_date']))) ?> at <?= View::e(date('g:i A', strtotime((string) $ticket['event_time']))) ?>
                        </p>
                        <p class="small text-muted mb-3">
                            <strong>Venue:</strong> <?= View::e((string) $ticket['event_venue']) ?>
                        </p>

                        <?php if ($status === 'confirmed' && !empty($ticket['ticket_code'])): ?>
                            <div class="js-qr-box bg-light rounded-3 p-3 text-center mb-3 border">
                                <div class="qr-code d-inline-block mb-2" data-ticket-code="<?= View::e((string) $ticket['ticket_code']) ?>"></div>
                                <div class="fw-bold font-monospace small"><?= View::e((string) $ticket['ticket_code']) ?></div>
                                <?php if (!empty($ticket['checked_in_at'])): ?>
                                    <span class="badge text-bg-info mt-2">Checked In</span>
                                <?php endif; ?>
                            </div>
                        <?php elseif ($status === 'waitlisted'): ?>
                            <div class="js-waitlist-box alert alert-warning py-2 px-3 small mb-3">
                                Position <strong>#<?= (int) ($ticket['waitlist_position'] ?? 1) ?></strong> in waitlist. You will be promoted automatically if a seat opens.
                            </div>
                        <?php endif; ?>

                        <div class="mt-auto">
                            <?php if ($canCancel): ?>
                                <button
                                    type="button"
                                    class="btn btn-outline-danger btn-sm w-100 js-cancel-ticket"
                                    data-ticket-id="<?= (int) $ticket['id'] ?>"
                                >
                                    <?= $status === 'confirmed' ? 'Cancel Ticket' : 'Leave Waitlist' ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script src="<?= View::e(View::url('/assets/js/my-tickets.js')) ?>"></script>
<?php require __DIR__ . '/partials/footer.php'; ?>
