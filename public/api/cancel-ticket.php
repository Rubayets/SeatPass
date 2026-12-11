<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

use SeatPass\Core\Auth;
use SeatPass\Core\Csrf;
use SeatPass\Core\Database;
use SeatPass\Models\Ticket;
use SeatPass\Services\RegistrationService;

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Method not allowed.']);
    exit;
}

if (!Auth::check()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Please log in to cancel a ticket.']);
    exit;
}

if (!Csrf::verifyRequest()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Invalid security token. Please refresh the page.']);
    exit;
}

$rawBody = file_get_contents('php://input');
$json = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;
$ticketIdRaw = is_array($json) ? ($json['ticket_id'] ?? null) : ($_POST['ticket_id'] ?? null);
$ticketId = filter_var($ticketIdRaw, FILTER_VALIDATE_INT);

if ($ticketId === false || $ticketId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Invalid ticket ID.']);
    exit;
}

try {
    $pdo = Database::getConnection();
    $service = new RegistrationService($pdo, new Ticket($pdo));
    $res = $service->cancel((int) Auth::id(), (int) $ticketId);

    http_response_code($res['http_code']);
    echo json_encode([
        'ok' => $res['ok'],
        'promoted' => $res['promoted'],
        'message' => $res['message'],
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Server error while cancelling ticket.']);
}
