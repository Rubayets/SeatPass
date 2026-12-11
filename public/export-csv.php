<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Auth;
use SeatPass\Core\Database;
use SeatPass\Core\View;
use SeatPass\Helpers\CsvHelper;
use SeatPass\Models\Checkin;
use SeatPass\Models\Event;

Auth::requireRole('organiser', 'admin');

$eventId = filter_var($_GET['event_id'] ?? null, FILTER_VALIDATE_INT);
if ($eventId === false || $eventId <= 0) {
    View::abort(404, 'Event Not Found', 'The requested event for CSV export was not found.');
}

$pdo = Database::getConnection();
$eventModel = new Event($pdo);
$event = $eventModel->findById((int) $eventId);

if ($event === null) {
    View::abort(404, 'Event Not Found', 'The requested event for CSV export does not exist.');
}

Auth::requireOwnershipOrAdmin((int) $event['organiser_id']);

$checkinModel = new Checkin($pdo);
$roster = $checkinModel->getConfirmedRosterForEvent((int) $eventId);
$rows = CsvHelper::buildRosterRows($roster);

$filename = 'seatpass-event-' . (int) $eventId . '-roster.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');

$out = fopen('php://output', 'wb');
if ($out !== false) {
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
}
exit;
