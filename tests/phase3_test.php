<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Database;
use SeatPass\Models\Ticket;
use SeatPass\Services\RegistrationService;

function assertPhase3(bool $condition, string $label): void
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

$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, role TEXT NOT NULL)');
$pdo->exec('CREATE TABLE events (id INTEGER PRIMARY KEY AUTOINCREMENT, organiser_id INTEGER NOT NULL, title TEXT NOT NULL, category TEXT NOT NULL, venue TEXT NOT NULL, event_date TEXT NOT NULL, event_time TEXT NOT NULL, seat_limit INTEGER NOT NULL, description TEXT NOT NULL, banner_path TEXT NULL, status TEXT NOT NULL DEFAULT "open")');
$pdo->exec('CREATE TABLE tickets (id INTEGER PRIMARY KEY AUTOINCREMENT, event_id INTEGER NOT NULL, user_id INTEGER NOT NULL, ticket_code TEXT NULL UNIQUE, status TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, confirmed_at TEXT NULL, cancelled_at TEXT NULL)');
$pdo->exec('CREATE TABLE checkins (id INTEGER PRIMARY KEY AUTOINCREMENT, ticket_id INTEGER NOT NULL UNIQUE, checked_in_by INTEGER NOT NULL, checked_in_at TEXT DEFAULT CURRENT_TIMESTAMP)');

$pdo->exec("INSERT INTO users (id, name, email, password_hash, role) VALUES (1, 'Org', 'org@t.local', 'x', 'organiser')");
$pdo->exec("INSERT INTO users (id, name, email, password_hash, role) VALUES (2, 'U1', 'u1@t.local', 'x', 'attendee')");
$pdo->exec("INSERT INTO users (id, name, email, password_hash, role) VALUES (3, 'U2', 'u2@t.local', 'x', 'attendee')");
$pdo->exec("INSERT INTO users (id, name, email, password_hash, role) VALUES (4, 'U3', 'u3@t.local', 'x', 'attendee')");

// Event 1: 1 seat, future date
$pdo->exec("INSERT INTO events (id, organiser_id, title, category, venue, event_date, event_time, seat_limit, description, status) VALUES (1, 1, 'Small Workshop', 'Workshop', 'Lab 1', '2099-06-15', '14:00:00', 1, 'One seat test event', 'open')");
// Event 2: past event
$pdo->exec("INSERT INTO events (id, organiser_id, title, category, venue, event_date, event_time, seat_limit, description, status) VALUES (2, 1, 'Started Event', 'Workshop', 'Lab 2', '2020-01-01', '10:00:00', 5, 'Already started event', 'open')");

Database::setConnection($pdo);

$ticketModel = new Ticket($pdo);
$regService = new RegistrationService($pdo, $ticketModel);
$now = new DateTimeImmutable('2026-12-11 12:00:00');

// 1. First attendee gets confirmed seat + SP- code
$r1 = $regService->register(2, 1, $now);
assertPhase3($r1['ok'] && $r1['status'] === 'confirmed' && str_starts_with((string) $r1['ticket_code'], 'SP-'), 'Issues confirmed ticket with SP- code when seats remain');

// 2. Duplicate registration by same user is blocked
$dup = $regService->register(2, 1, $now);
assertPhase3(!$dup['ok'] && $dup['http_code'] === 409, 'Prevents same user holding more than one active ticket/waitlist spot');

// 3. Second & third attendees are waitlisted in FIFO order
$r2 = $regService->register(3, 1, $now->modify('+1 minute'));
$r3 = $regService->register(4, 1, $now->modify('+2 minutes'));
assertPhase3($r2['ok'] && $r2['status'] === 'waitlisted' && $r2['ticket_code'] === null, 'Places 2nd user on waitlist when event is full');
assertPhase3($r3['ok'] && $r3['status'] === 'waitlisted', 'Places 3rd user on waitlist');

$u2List = $ticketModel->listByUser(3);
$u3List = $ticketModel->listByUser(4);
assertPhase3((int) $u2List[0]['waitlist_position'] === 1 && (int) $u3List[0]['waitlist_position'] === 2, 'Calculates FIFO waitlist positions accurately');

// 4. Ownership check on cancel
$u1TicketId = (int) $ticketModel->listByUser(2)[0]['id'];
$unauthCancel = $regService->cancel(3, $u1TicketId, $now);
assertPhase3(!$unauthCancel['ok'] && $unauthCancel['http_code'] === 403, 'Blocks cancelling another user\'s ticket');

// 5. Confirmed cancellation promotes earliest waitlisted user (User 2)
$cancelOk = $regService->cancel(2, $u1TicketId, $now->modify('+3 minutes'));
assertPhase3($cancelOk['ok'] && $cancelOk['promoted'] === true, 'Cancels confirmed ticket and triggers waitlist promotion');

$u2After = $ticketModel->listByUser(3)[0];
$u3After = $ticketModel->listByUser(4)[0];
assertPhase3($u2After['status'] === 'confirmed' && str_starts_with((string) $u2After['ticket_code'], 'SP-'), 'Promotes earliest waitlisted user to confirmed with generated ticket code');
assertPhase3($u3After['status'] === 'waitlisted' && (int) $u3After['waitlist_position'] === 1, 'Advances remaining waitlisted user to position #1');

// 6. Previously cancelled user can re-register (lands on waitlist)
$reReg = $regService->register(2, 1, $now->modify('+4 minutes'));
assertPhase3($reReg['ok'] && $reReg['status'] === 'waitlisted', 'Allows previously cancelled user to re-register');

// 7. Cannot cancel after event has started
$pdo->exec("INSERT INTO tickets (id, event_id, user_id, ticket_code, status) VALUES (99, 2, 2, 'SP-PAST1234', 'confirmed')");
$pastCancel = $regService->cancel(2, 99, $now);
assertPhase3(!$pastCancel['ok'] && $pastCancel['http_code'] === 400, 'Blocks cancellation after event start time');

echo "All Phase 3 unit/integration checks passed.\n";
