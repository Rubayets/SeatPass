<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Database;
use SeatPass\Helpers\BannerUpload;
use SeatPass\Models\Event;
use SeatPass\Services\EventService;

function assertPhase2(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

// In-memory SQLite setup matching users, events, and tickets tables
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, role TEXT NOT NULL)');
$pdo->exec('CREATE TABLE events (id INTEGER PRIMARY KEY AUTOINCREMENT, organiser_id INTEGER NOT NULL, title TEXT NOT NULL, category TEXT NOT NULL, venue TEXT NOT NULL, event_date TEXT NOT NULL, event_time TEXT NOT NULL, seat_limit INTEGER NOT NULL, description TEXT NOT NULL, banner_path TEXT NULL, status TEXT NOT NULL DEFAULT "open", created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec('CREATE TABLE tickets (id INTEGER PRIMARY KEY AUTOINCREMENT, event_id INTEGER NOT NULL, user_id INTEGER NOT NULL, ticket_code TEXT NULL, status TEXT NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');

$pdo->exec("INSERT INTO users (id, name, email, password_hash, role) VALUES (1, 'Org One', 'org1@test.local', 'x', 'organiser')");
$pdo->exec("INSERT INTO users (id, name, email, password_hash, role) VALUES (2, 'Org Two', 'org2@test.local', 'x', 'organiser')");
$pdo->exec("INSERT INTO users (id, name, email, password_hash, role) VALUES (3, 'Admin', 'admin@test.local', 'x', 'admin')");

Database::setConnection($pdo);

// Test BannerUpload in a temp directory
$tempUploadDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'seatpass_test_uploads_' . uniqid();
$uploadHelper = new BannerUpload([
    'upload_dir' => $tempUploadDir,
    'max_banner_bytes' => 2 * 1024 * 1024,
    'allowed_banner_mimes' => ['image/jpeg' => 'jpg', 'image/png' => 'png'],
]);

// 1. Reject fake JPG (plain text bytes)
$fakeImg = tempnam(sys_get_temp_dir(), 'sp_fake_');
file_put_contents($fakeImg, 'not a real image');
$fakeResult = $uploadHelper->handle([
    'name' => 'malicious.jpg',
    'type' => 'image/jpeg',
    'tmp_name' => $fakeImg,
    'error' => UPLOAD_ERR_OK,
    'size' => filesize($fakeImg),
], false);
unlink($fakeImg);
assertPhase2(!$fakeResult['ok'], 'Rejects non-image file disguised with .jpg extension');

// 2. Reject oversized file (> 2 MB)
$bigFile = tempnam(sys_get_temp_dir(), 'sp_big_');
file_put_contents($bigFile, str_repeat('A', (2 * 1024 * 1024) + 10));
$bigResult = $uploadHelper->handle([
    'name' => 'huge.png',
    'type' => 'image/png',
    'tmp_name' => $bigFile,
    'error' => UPLOAD_ERR_OK,
    'size' => filesize($bigFile),
], false);
unlink($bigFile);
assertPhase2(!$bigResult['ok'], 'Rejects banner larger than 2 MB');

// 3. Accept valid minimal 1x1 PNG
$validPng = tempnam(sys_get_temp_dir(), 'sp_png_');
file_put_contents($validPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
$validResult = $uploadHelper->handle([
    'name' => 'banner.png',
    'type' => 'image/png',
    'tmp_name' => $validPng,
    'error' => UPLOAD_ERR_OK,
    'size' => filesize($validPng),
], false);
unlink($validPng);
assertPhase2($validResult['ok'] && str_ends_with((string) $validResult['filename'], '.png'), 'Accepts valid PNG banner and generates random filename');
$uploadHelper->delete($validResult['filename']);
@rmdir($tempUploadDir);

// 4. EventService creation, ownership, pagination, search & filters
$eventModel = new Event($pdo);
$eventService = new EventService($eventModel, $uploadHelper);

$org1 = ['id' => 1, 'role' => 'organiser'];
$org2 = ['id' => 2, 'role' => 'organiser'];
$admin = ['id' => 3, 'role' => 'admin'];

for ($i = 1; $i <= 12; $i++) {
    $res = $eventService->createEvent(1, [
        'title' => $i === 1 ? 'PHP Security Clinic' : "Community Meetup #{$i}",
        'category' => $i <= 4 ? 'Workshop' : 'Club Meetup',
        'venue' => 'Room 101',
        'event_date' => '2099-05-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
        'event_time' => '15:00',
        'seat_limit' => $i === 1 ? 1 : 25,
        'description' => 'Detailed description for community event number ' . $i,
    ]);
    assertPhase2($res['ok'], "Creates event #{$i}");
}

// Fill event #1 to test availability filter & seat_limit guard
$pdo->exec("INSERT INTO tickets (event_id, user_id, ticket_code, status) VALUES (1, 2, 'SP-TEST1', 'confirmed')");

$page1 = $eventModel->listPublicUpcoming([], 1, 10, '2026-01-01', '00:00:00');
$page2 = $eventModel->listPublicUpcoming([], 2, 10, '2026-01-01', '00:00:00');
assertPhase2(count($page1['items']) === 10 && $page1['total'] === 12 && $page1['total_pages'] === 2, 'Paginates 10 events on page 1');
assertPhase2(count($page2['items']) === 2, 'Paginates remaining 2 events on page 2');

$searchRes = $eventModel->listPublicUpcoming(['q' => 'Security'], 1, 10, '2026-01-01', '00:00:00');
assertPhase2($searchRes['total'] === 1 && $searchRes['items'][0]['title'] === 'PHP Security Clinic', 'Filters events by title search');

$waitlistOnly = $eventModel->listPublicUpcoming(['availability' => 'waitlist'], 1, 10, '2026-01-01', '00:00:00');
assertPhase2($waitlistOnly['total'] === 1 && (int) $waitlistOnly['items'][0]['id'] === 1, 'Filters full waitlist-only events');

$availableOnly = $eventModel->listPublicUpcoming(['availability' => 'available'], 1, 10, '2026-01-01', '00:00:00');
assertPhase2($availableOnly['total'] === 11, 'Filters events with available seats');

// Ownership & status checks
$unauthEdit = $eventService->updateEvent(1, $org2, [
    'title' => 'Hijacked Title',
    'category' => 'Workshop',
    'venue' => 'Room 101',
    'event_date' => '2099-05-01',
    'event_time' => '15:00',
    'seat_limit' => '10',
    'description' => 'Should be blocked by ownership check.',
]);
assertPhase2(!$unauthEdit['ok'], 'Blocks another organiser from editing unowned event');

$adminClose = $eventService->setEventStatus(1, $admin, 'closed');
assertPhase2($adminClose['ok'], 'Allows admin to close any event');

$afterClose = $eventModel->listPublicUpcoming(['q' => 'Security'], 1, 10, '2026-01-01', '00:00:00');
assertPhase2($afterClose['total'] === 0, 'Hides closed events from public upcoming list');

echo "All Phase 2 unit/integration checks passed.\n";
