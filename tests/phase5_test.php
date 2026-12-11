<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Database;
use SeatPass\Helpers\BannerUpload;
use SeatPass\Models\Checkin;
use SeatPass\Models\Event;
use SeatPass\Models\Ticket;
use SeatPass\Models\User;
use SeatPass\Services\AuthService;
use SeatPass\Services\CheckinService;
use SeatPass\Services\EventService;
use SeatPass\Services\RegistrationService;

function assertPhase5(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, role TEXT NOT NULL DEFAULT "attendee", created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec('CREATE TABLE events (id INTEGER PRIMARY KEY AUTOINCREMENT, organiser_id INTEGER NOT NULL, title TEXT NOT NULL, category TEXT NOT NULL, venue TEXT NOT NULL, event_date TEXT NOT NULL, event_time TEXT NOT NULL, seat_limit INTEGER NOT NULL, description TEXT NOT NULL, banner_path TEXT NULL, status TEXT NOT NULL DEFAULT "open", created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec('CREATE TABLE tickets (id INTEGER PRIMARY KEY AUTOINCREMENT, event_id INTEGER NOT NULL, user_id INTEGER NOT NULL, ticket_code TEXT NULL UNIQUE, status TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, confirmed_at TEXT NULL, cancelled_at TEXT NULL)');
$pdo->exec('CREATE TABLE checkins (id INTEGER PRIMARY KEY AUTOINCREMENT, ticket_id INTEGER NOT NULL UNIQUE, checked_in_by INTEGER NOT NULL, checked_in_at TEXT DEFAULT CURRENT_TIMESTAMP)');

Database::setConnection($pdo);

$userModel = new User($pdo);
$authService = new AuthService($userModel);
$eventModel = new Event($pdo);
$ticketModel = new Ticket($pdo);
$checkinModel = new Checkin($pdo);

$tempUploadDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'seatpass_p5_' . uniqid();
$uploadHelper = new BannerUpload([
    'upload_dir' => $tempUploadDir,
    'max_banner_bytes' => 2 * 1024 * 1024,
    'allowed_banner_mimes' => ['image/jpeg' => 'jpg', 'image/png' => 'png'],
]);

$eventService = new EventService($eventModel, $uploadHelper);
$regService = new RegistrationService($pdo, $ticketModel);
$checkinService = new CheckinService($checkinModel);

// Create organiser + 4 attendees
$orgId = $userModel->create('Organiser', 'org@p5.local', password_hash('Password123!', PASSWORD_DEFAULT), 'organiser');
$u1 = $authService->registerAttendee(['name' => 'Att 1', 'email' => 'a1@p5.local', 'password' => 'Password123', 'password_confirm' => 'Password123'])['user'];
$u2 = $authService->registerAttendee(['name' => 'Att 2', 'email' => 'a2@p5.local', 'password' => 'Password123', 'password_confirm' => 'Password123'])['user'];
$u3 = $authService->registerAttendee(['name' => 'Att 3', 'email' => 'a3@p5.local', 'password' => 'Password123', 'password_confirm' => 'Password123'])['user'];
$u4 = $authService->registerAttendee(['name' => 'Att 4', 'email' => 'a4@p5.local', 'password' => 'Password123', 'password_confirm' => 'Password123'])['user'];

// Edge Case 1: 3 MB PDF disguised as .jpg rejected, valid PNG accepted & replaced cleanly
$fakePdf3Mb = tempnam(sys_get_temp_dir(), 'sp_pdf_');
file_put_contents($fakePdf3Mb, '%PDF-1.5 ' . str_repeat('0', 3 * 1024 * 1024));
$pdfRes = $eventService->createEvent($orgId, [
    'title' => 'Edge Case Event',
    'category' => 'Workshop',
    'venue' => 'Room 202',
    'event_date' => '2099-08-10',
    'event_time' => '15:00',
    'seat_limit' => '2',
    'description' => 'Testing full end-to-end event lifecycle and edge cases.',
], [
    'name' => 'malicious.jpg',
    'type' => 'image/jpeg',
    'tmp_name' => $fakePdf3Mb,
    'error' => UPLOAD_ERR_OK,
    'size' => filesize($fakePdf3Mb),
], false);
unlink($fakePdf3Mb);
assertPhase5(!$pdfRes['ok'] && isset($pdfRes['errors']['banner']), 'Rejects 3 MB PDF renamed to .jpg');

$png1 = tempnam(sys_get_temp_dir(), 'sp_png1_');
file_put_contents($png1, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
$createOk = $eventService->createEvent($orgId, [
    'title' => 'Edge Case Event',
    'category' => 'Workshop',
    'venue' => 'Room 202',
    'event_date' => '2099-08-10',
    'event_time' => '15:00',
    'seat_limit' => '2',
    'description' => 'Testing full end-to-end event lifecycle and edge cases.',
], [
    'name' => 'cover.png',
    'type' => 'image/png',
    'tmp_name' => $png1,
    'error' => UPLOAD_ERR_OK,
    'size' => filesize($png1),
], false);
unlink($png1);
assertPhase5($createOk['ok'] && $createOk['event_id'] !== null, 'Creates event with valid PNG banner');

$eventId = (int) $createOk['event_id'];
$createdEvent = $eventModel->findById($eventId);
$firstBanner = (string) $createdEvent['banner_path'];
assertPhase5(is_file($tempUploadDir . DIRECTORY_SEPARATOR . $firstBanner), 'Stores uploaded banner on disk');

// Remove banner on update cleans up file
$removeRes = $eventService->updateEvent($eventId, ['id' => $orgId, 'role' => 'organiser'], [
    'title' => 'Edge Case Event',
    'category' => 'Workshop',
    'venue' => 'Room 202',
    'event_date' => '2099-08-10',
    'event_time' => '15:00',
    'seat_limit' => '2',
    'description' => 'Testing full end-to-end event lifecycle and edge cases.',
], null, true, false);
assertPhase5($removeRes['ok'] && !is_file($tempUploadDir . DIRECTORY_SEPARATOR . $firstBanner), 'Removes old banner file from disk when requested');
@rmdir($tempUploadDir);

// Edge Case 2: Seat limit 2 -> 2 confirmed, 2 waitlisted, chained FIFO promotion
$now = new DateTimeImmutable('2026-12-11 10:00:00');
$reg1 = $regService->register((int) $u1['id'], $eventId, $now);
$reg2 = $regService->register((int) $u2['id'], $eventId, $now->modify('+1 minute'));
$reg3 = $regService->register((int) $u3['id'], $eventId, $now->modify('+2 minutes'));
$reg4 = $regService->register((int) $u4['id'], $eventId, $now->modify('+3 minutes'));
assertPhase5($reg1['status'] === 'confirmed' && $reg2['status'] === 'confirmed', 'Fills exact seat limit (2)');
assertPhase5($reg3['status'] === 'waitlisted' && $reg4['status'] === 'waitlisted', 'Places 3rd and 4th registrants on waitlist');

// Seat limit cannot be reduced below 2 confirmed tickets
$shrinkFail = $eventService->updateEvent($eventId, ['id' => $orgId, 'role' => 'organiser'], [
    'title' => 'Edge Case Event',
    'category' => 'Workshop',
    'venue' => 'Room 202',
    'event_date' => '2099-08-10',
    'event_time' => '15:00',
    'seat_limit' => '1',
    'description' => 'Testing full end-to-end event lifecycle and edge cases.',
]);
assertPhase5(!$shrinkFail['ok'] && isset($shrinkFail['errors']['seat_limit']), 'Prevents reducing seat limit below confirmed count');

// Cancel u1 -> promotes u3; cancel u3 -> promotes u4
$t1Id = (int) $ticketModel->listByUser((int) $u1['id'])[0]['id'];
$c1 = $regService->cancel((int) $u1['id'], $t1Id, $now->modify('+4 minutes'));
assertPhase5($c1['ok'] && $c1['promoted'] === true, 'Promotes 1st waitlisted attendee on confirmed cancel');

$u3Ticket = $ticketModel->listByUser((int) $u3['id'])[0];
assertPhase5($u3Ticket['status'] === 'confirmed' && str_starts_with((string) $u3Ticket['ticket_code'], 'SP-'), 'Issues ticket code to promoted attendee u3');

$c3 = $regService->cancel((int) $u3['id'], (int) $u3Ticket['id'], $now->modify('+5 minutes'));
assertPhase5($c3['ok'] && $c3['promoted'] === true, 'Chains FIFO promotion to next waitlisted attendee u4');

$u4Ticket = $ticketModel->listByUser((int) $u4['id'])[0];
assertPhase5($u4Ticket['status'] === 'confirmed' && $ticketModel->countConfirmedForEvent($eventId) === 2, 'Maintains exact confirmed count (2) after chained promotions');

// Edge Case 3: Cancelled ticket cannot be checked in; promoted ticket checks in once, duplicate returns 409
$orgUser = ['id' => $orgId, 'role' => 'organiser'];
$cancelledCheckin = $checkinService->checkIn($orgUser, $t1Id, null, $eventId, $now->modify('+10 minutes'));
assertPhase5(!$cancelledCheckin['ok'] && $cancelledCheckin['http_code'] === 400, 'Blocks check-in for cancelled ticket');

$promotedCheckin = $checkinService->checkIn($orgUser, null, (string) $u4Ticket['ticket_code'], $eventId, $now->modify('+11 minutes'));
assertPhase5($promotedCheckin['ok'] && $promotedCheckin['checked_in_count'] === 1, 'Checks in promoted attendee ticket successfully');

$dupCheckin = $checkinService->checkIn($orgUser, (int) $u4Ticket['id'], null, $eventId, $now->modify('+20 minutes'));
assertPhase5(!$dupCheckin['ok'] && $dupCheckin['http_code'] === 409 && $dupCheckin['checked_in_count'] === 1, 'Prevents double counting on duplicate check-in');

// Edge Case 4: Closing event blocks new registrations
$eventService->setEventStatus($eventId, $orgUser, 'closed');
$closedReg = $regService->register((int) $u1['id'], $eventId, $now->modify('+25 minutes'));
assertPhase5(!$closedReg['ok'] && $closedReg['http_code'] === 400, 'Blocks registration on closed event');

echo "All Phase 5 end-to-end edge-case checks passed.\n";
