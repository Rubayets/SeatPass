<?php

declare(strict_types=1);

use SeatPass\Core\View;

/** @var array<string, mixed> $event */
$seatLimit = (int) $event['seat_limit'];
$confirmed = (int) ($event['confirmed_count'] ?? 0);
$remaining = max(0, $seatLimit - $confirmed);
$eventDateLabel = date('M j, Y', strtotime((string) $event['event_date']));
$eventTimeLabel = date('g:i A', strtotime((string) $event['event_time']));
?>
<div class="col-md-6 col-lg-4">
    <div class="card h-100 border-0 shadow-sm overflow-hidden">
        <?php if (!empty($event['banner_path'])): ?>
            <img
                src="<?= View::e(View::url('/uploads/' . basename((string) $event['banner_path']))) ?>"
                alt="<?= View::e((string) $event['title']) ?> banner"
                class="event-banner-thumb"
            >
        <?php else: ?>
            <div class="event-banner-placeholder d-flex align-items-center justify-content-center text-white fw-semibold">
                <span><?= View::e((string) $event['category']) ?></span>
            </div>
        <?php endif; ?>

        <div class="card-body d-flex flex-column">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="badge text-bg-primary-subtle text-primary-emphasis"><?= View::e((string) $event['category']) ?></span>
                <?php if ($remaining > 0): ?>
                    <span class="badge text-bg-success-subtle text-success-emphasis"><?= $remaining ?> / <?= $seatLimit ?> seats left</span>
                <?php else: ?>
                    <span class="badge text-bg-warning-subtle text-warning-emphasis">Full &bull; Waitlist Open</span>
                <?php endif; ?>
            </div>

            <h3 class="h5 fw-bold mb-2"><?= View::e((string) $event['title']) ?></h3>
            <p class="text-muted small mb-1">
                <strong>When:</strong> <?= View::e($eventDateLabel) ?> at <?= View::e($eventTimeLabel) ?>
            </p>
            <p class="text-muted small mb-3">
                <strong>Venue:</strong> <?= View::e((string) $event['venue']) ?>
            </p>

            <div class="mt-auto">
                <a href="<?= View::e(View::url('/event.php?id=' . (int) $event['id'])) ?>" class="btn btn-outline-primary w-100 btn-sm">
                    View Details
                </a>
            </div>
        </div>
    </div>
</div>
