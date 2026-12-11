<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use SeatPass\Core\Auth;
use SeatPass\Core\Csrf;
use SeatPass\Core\Database;
use SeatPass\Models\Checkin;
use SeatPass\Services\CheckinService;

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
    exit;
}

$currentUser = Auth::user();
if ($currentUser === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Please log in to check in attendees.']);
    exit;
}

if (!Auth::isOrganiserOrAdmin()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Access denied.']);
    exit;
}

if (!Csrf::verifyRequest()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Invalid security token. Please refresh the page.']);
    exit;
}

$rawBody = file_get_contents('php://input');
$json = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;
$payload = is_array($json) ? $json : $_POST;

$ticketId = filter_var($payload['ticket_id'] ?? null, FILTER_VALIDATE_INT);
$eventId = filter_var($payload['event_id'] ?? null, FILTER_VALIDATE_INT);
$ticketCode = isset($payload['ticket_code']) ? trim((string) $payload['ticket_code']) : null;

try {
    $pdo = Database::getConnection();
    $service = new CheckinService(new Checkin($pdo));
    $res = $service->checkIn(
        $currentUser,
        $ticketId !== false && $ticketId > 0 ? (int) $ticketId : null,
        $ticketCode,
        $eventId !== false && $eventId > 0 ? (int) $eventId : null
    );

    http_response_code($res['http_code']);
    echo json_encode([
        'ok' => $res['ok'],
        'already_checked_in' => $res['already_checked_in'],
        'ticket_id' => $res['ticket_id'],
        'ticket_code' => $res['ticket_code'],
        'attendee_name' => $res['attendee_name'],
        'checked_in_at' => $res['checked_in_at'],
        'checked_in_count' => $res['checked_in_count'],
        'message' => $res['message'],
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Server error while checking in attendee.']);
}
