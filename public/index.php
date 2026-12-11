<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Auth;
use SeatPass\Core\Database;
use SeatPass\Core\View;
use SeatPass\Models\Event;

$pageTitle = 'SeatPass — Community Event Ticketing';
$user = Auth::user();
$upcomingEvents = [];

try {
    $eventModel = new Event(Database::getConnection());
    $upcoming = $eventModel->listPublicUpcoming([], 1, 3);
    $upcomingEvents = $upcoming['items'];
} catch (Throwable $e) {
    $upcomingEvents = [];
}

require __DIR__ . '/partials/header.php';
?>
<section class="hero-card p-4 p-md-5 mb-4 shadow-sm">
    <div class="row align-items-center g-4">
        <div class="col-lg-8">
            <span class="badge text-bg-light text-primary mb-2">Community Event Ticketing</span>
            <h1 class="display-6 fw-bold mb-3">Free campus &amp; community events, zero door-list chaos.</h1>
            <p class="lead mb-4 opacity-90">
                Publish events with fixed seat limits, issue digital QR tickets, automate waitlist promotions, and check guests in live at the door.
            </p>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?= View::e(View::url('/events.php')) ?>" class="btn btn-light text-primary fw-semibold">Browse Events</a>
                <?php if ($user === null): ?>
                    <a href="<?= View::e(View::url('/signup.php')) ?>" class="btn btn-outline-light">Create Account</a>
                <?php elseif (Auth::isOrganiserOrAdmin()): ?>
                    <a href="<?= View::e(View::url('/manage-events.php')) ?>" class="btn btn-outline-light">Manage Events</a>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="bg-white text-dark rounded-4 p-4 shadow-sm">
                <h2 class="h6 text-uppercase text-muted fw-bold mb-3">How SeatPass Works</h2>
                <div class="d-flex align-items-start gap-3 mb-3">
                    <span class="step-pill">1</span>
                    <div><strong>Publish</strong><br><small class="text-muted">Organisers set venue, schedule, and exact seat limits.</small></div>
                </div>
                <div class="d-flex align-items-start gap-3 mb-3">
                    <span class="step-pill">2</span>
                    <div><strong>Claim or Waitlist</strong><br><small class="text-muted">Attendees get a QR ticket or automatic FIFO waitlist spot.</small></div>
                </div>
                <div class="d-flex align-items-start gap-3">
                    <span class="step-pill">3</span>
                    <div><strong>Live Check-In</strong><br><small class="text-muted">Door staff verify and check in attendees without page reloads.</small></div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php if ($upcomingEvents !== []): ?>
    <section class="mb-5">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h4 fw-bold mb-0">Upcoming Public Events</h2>
            <a href="<?= View::e(View::url('/events.php')) ?>" class="btn btn-outline-primary btn-sm">View All Events</a>
        </div>
        <div class="row g-4">
            <?php foreach ($upcomingEvents as $event): ?>
                <?php require __DIR__ . '/partials/event-card.php'; ?>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<section class="row g-3">
    <div class="col-md-4">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <h3 class="h5 fw-semibold">Visitors</h3>
                <p class="text-muted mb-0">Browse upcoming community events, view remaining seat counts, venue info, and event banners.</p>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <h3 class="h5 fw-semibold">Attendees</h3>
                <p class="text-muted mb-0">Sign up once, manage your profile, view QR tickets or waitlist status, and cancel registrations anytime.</p>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <h3 class="h5 fw-semibold">Organisers &amp; Admins</h3>
                <p class="text-muted mb-0">Create and close events, check guests in live, export CSV rosters, and track platform totals.</p>
            </div>
        </div>
    </div>
</section>
<?php require __DIR__ . '/partials/footer.php'; ?>
