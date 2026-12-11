<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

use SeatPass\Core\Csrf;
use SeatPass\Core\Database;
use SeatPass\Core\View;
use SeatPass\Models\User;
use SeatPass\Services\AuthService;

function assertTrue(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

// Create an in-memory SQLite database matching the MySQL users schema for logic tests
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec(
    'CREATE TABLE users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        role TEXT NOT NULL DEFAULT "attendee",
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT DEFAULT CURRENT_TIMESTAMP
    )'
);

Database::setConnection($pdo);

$authService = new AuthService(new User($pdo));

// 1. Signup validation & creation
$badSignup = $authService->registerAttendee([
    'name' => 'A',
    'email' => 'not-an-email',
    'password' => 'short',
    'password_confirm' => 'mismatch',
]);
assertTrue(!$badSignup['ok'] && isset($badSignup['errors']['name'], $badSignup['errors']['email'], $badSignup['errors']['password'], $badSignup['errors']['password_confirm']), 'Rejects invalid signup input');

$goodSignup = $authService->registerAttendee([
    'name' => 'Jane Doe',
    'email' => 'Jane@Example.com',
    'password' => 'Secret123',
    'password_confirm' => 'Secret123',
]);
assertTrue($goodSignup['ok'] && $goodSignup['user'] !== null, 'Creates valid attendee account');
assertTrue($goodSignup['user']['email'] === 'jane@example.com', 'Normalizes email to lowercase');
assertTrue($goodSignup['user']['role'] === 'attendee', 'Assigns attendee role by default');
assertTrue(password_verify('Secret123', (string) $goodSignup['user']['password_hash']), 'Hashes password securely');

// 2. Duplicate email check
$dupSignup = $authService->registerAttendee([
    'name' => 'Another Jane',
    'email' => 'jane@example.com',
    'password' => 'Secret123',
    'password_confirm' => 'Secret123',
]);
assertTrue(!$dupSignup['ok'] && isset($dupSignup['errors']['email']), 'Rejects duplicate email registration');

// 3. Login verification
$badLogin = $authService->attemptLogin(['email' => 'jane@example.com', 'password' => 'WrongPass1']);
assertTrue(!$badLogin['ok'], 'Rejects wrong password on login');

$goodLogin = $authService->attemptLogin(['email' => 'jane@example.com', 'password' => 'Secret123']);
assertTrue($goodLogin['ok'] && (int) $goodLogin['user']['id'] === (int) $goodSignup['user']['id'], 'Logs in with valid credentials');

// 4. Profile update & password change
$userId = (int) $goodSignup['user']['id'];
$profileUpdate = $authService->updateProfile($userId, [
    'name' => 'Jane Updated',
    'email' => 'jane.updated@example.com',
]);
assertTrue($profileUpdate['ok'] && $profileUpdate['user']['name'] === 'Jane Updated', 'Updates profile details');

$badPwChange = $authService->changePassword($userId, [
    'current_password' => 'WrongCurrent1',
    'new_password' => 'NewSecret123',
    'new_password_confirm' => 'NewSecret123',
]);
assertTrue(!$badPwChange['ok'] && isset($badPwChange['errors']['current_password']), 'Rejects wrong current password');

$goodPwChange = $authService->changePassword($userId, [
    'current_password' => 'Secret123',
    'new_password' => 'NewSecret123',
    'new_password_confirm' => 'NewSecret123',
]);
assertTrue($goodPwChange['ok'], 'Updates password when current password matches');

$newLogin = $authService->attemptLogin(['email' => 'jane.updated@example.com', 'password' => 'NewSecret123']);
assertTrue($newLogin['ok'], 'Logs in with updated email and new password');

// 5. CSRF token & XSS escaping
$token = Csrf::token();
assertTrue(strlen($token) === 64 && Csrf::validate($token) && !Csrf::validate('invalid'), 'Generates and validates CSRF tokens');
assertTrue(View::e('<script>alert(1)</script>') === '&lt;script&gt;alert(1)&lt;/script&gt;', 'Escapes HTML safely');

echo "All Phase 1 unit/integration checks passed.\n";
