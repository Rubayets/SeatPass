<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Database;
use SeatPass\Helpers\CsvHelper;
use SeatPass\Models\Checkin;
use SeatPass\Services\CheckinService;

function assertPhase4(bool $condition, string $label): void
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

$pdo->exec("INSERT INTO users (id, name, email, password_hash, role) VALUES (1, 'Org One', 'org1@t.local', 'x', 'organiser')");
$pdo->exec("INSERT INTO users (id, name, email, password_hash, role) VALUES (2, 'Org Two', 'org2@t.local', 'x', 'organiser')");
$pdo->exec("INSERT INTO users (id, name, email, password_hash, role) VALUES (3, 'Admin', 'admin@t.local', 'x', 'admin')");
$pdo->exec("INSERT INTO users (id, name, email, password_hash, role) VALUES (4, 'Alice Guest', 'alice@t.local', 'x', 'attendee')");
$pdo->exec("INSERT INTO users (id, name, email, password_hash, role) VALUES (5, '=Bob Formula', 'bob@t.local', 'x', 'attendee')");

$pdo->exec("INSERT INTO events (id, organiser_id, title, category, venue, event_date, event_time, seat_limit, description, status) VALUES (1, 1, 'Org1 Event', 'Workshop', 'Hall A', '2099-07-01', '14:00:00', 10, 'Event 1 desc', 'open')");
$pdo->exec("INSERT INTO events (id, organiser_id, title, category, venue, event_date, event_time, seat_limit, description, status) VALUES (2, 2, 'Org2 Event', 'Tech Talk', 'Hall B', '2099-07-02', '16:00:00', 5, 'Event 2 desc', 'closed')");

$pdo->exec("INSERT INTO tickets (id, event_id, user_id, ticket_code, status, confirmed_at) VALUES (1, 1, 4, 'SP-ALICE001', 'confirmed', '2026-12-10 10:00:00')");
$pdo->exec("INSERT INTO tickets (id, event_id, user_id, ticket_code, status, confirmed_at) VALUES (2, 1, 5, NULL, 'waitlisted', NULL)");
$pdo->exec("INSERT INTO tickets (id, event_id, user_id, ticket_code, status, confirmed_at) VALUES (3, 2, 4, 'SP-ORG20001', 'confirmed', '2026-12-10 11:00:00')");

Database::setConnection($pdo);

$checkinModel = new Checkin($pdo);
$checkinService = new CheckinService($checkinModel);

$org1 = ['id' => 1, 'role' => 'organiser'];
$org2 = ['id' => 2, 'role' => 'organiser'];
$admin = ['id' => 3, 'role' => 'admin'];
$attendee = ['id' => 4, 'role' => 'attendee'];

$t1 = new DateTimeImmutable('2026-12-11 14:05:00');
$t2 = new DateTimeImmutable('2026-12-11 14:15:00');

// 1. Role & ownership enforcement
$attendeeTry = $checkinService->checkIn($attendee, 1, null, 1, $t1);
assertPhase4(!$attendeeTry['ok'] && $attendeeTry['http_code'] === 403, 'Blocks attendees from checking in tickets');

$otherOrgTry = $checkinService->checkIn($org2, 1, null, 1, $t1);
assertPhase4(!$otherOrgTry['ok'] && $otherOrgTry['http_code'] === 403, 'Blocks organiser from checking in unowned event');

// 2. Non-confirmed ticket check-in rejected
$waitlistTry = $checkinService->checkIn($org1, 2, null, 1, $t1);
assertPhase4(!$waitlistTry['ok'] && $waitlistTry['http_code'] === 400, 'Rejects check-in for waitlisted tickets');

// 3. Valid check-in by ticket code (case-insensitive)
$okCheckin = $checkinService->checkIn($org1, null, 'sp-alice001', 1, $t1);
assertPhase4($okCheckin['ok'] && $okCheckin['checked_in_count'] === 1 && $okCheckin['checked_in_at'] === '2026-12-11 14:05:00', 'Checks in confirmed ticket once by code');

// 4. Duplicate check-in preserves original timestamp and prevents double counting
$dupCheckin = $checkinService->checkIn($org1, 1, null, 1, $t2);
assertPhase4(!$dupCheckin['ok'] && $dupCheckin['already_checked_in'] && $dupCheckin['http_code'] === 409, 'Flags duplicate check-in with HTTP 409');
assertPhase4($dupCheckin['checked_in_at'] === '2026-12-11 14:05:00' && $dupCheckin['checked_in_count'] === 1, 'Displays original check-in time and avoids double counting');

// 5. Admin can check in any organiser's event
$adminCheckin = $checkinService->checkIn($admin, 3, null, 2, $t2);
assertPhase4($adminCheckin['ok'] && $adminCheckin['checked_in_count'] === 1, 'Allows admin to check in any event');

// 6. Roster search & waitlist roster
$searchAlice = $checkinModel->getConfirmedRosterForEvent(1, 'Alice');
assertPhase4(count($searchAlice) === 1 && $searchAlice[0]['ticket_code'] === 'SP-ALICE001', 'Searches confirmed roster by attendee name');
$waitRoster = $checkinModel->getWaitlistRosterForEvent(1);
assertPhase4(count($waitRoster) === 1 && $waitRoster[0]['attendee_name'] === '=Bob Formula', 'Retrieves waitlist roster in FIFO order');

// 7. Dashboard summary totals (organiser vs admin)
$org1Dash = $checkinModel->getDashboardSummary(1);
assertPhase4(
    $org1Dash['totals']['total_events'] === 1
    && $org1Dash['totals']['confirmed_tickets'] === 1
    && $org1Dash['totals']['waitlisted_attendees'] === 1
    && $org1Dash['totals']['total_checkins'] === 1,
    'Computes organiser-scoped dashboard totals accurately'
);

$adminDash = $checkinModel->getDashboardSummary(null);
assertPhase4(
    $adminDash['totals']['total_events'] === 2
    && $adminDash['totals']['open_events'] === 1
    && $adminDash['totals']['confirmed_tickets'] === 2
    && $adminDash['totals']['waitlisted_attendees'] === 1
    && $adminDash['totals']['total_checkins'] === 2,
    'Computes platform-wide admin dashboard totals accurately'
);

// 8. CSV formula injection sanitization & roster row export
assertPhase4(CsvHelper::safeCell('=SUM(A1:A2)') === "'=SUM(A1:A2)", 'Sanitizes CSV formula prefixes');
$csvRows = CsvHelper::buildRosterRows($searchAlice);
assertPhase4(count($csvRows) === 2 && $csvRows[0][0] === 'Ticket Code' && $csvRows[1][5] === 'Checked In', 'Builds CSV roster rows with check-in status');

echo "All Phase 4 unit/integration checks passed.\n";
