<?php

declare(strict_types=1);

namespace SeatPass\Services;

use SeatPass\Helpers\Validator;
use SeatPass\Models\User;

/**
 * Coordinates user registration, login verification, profile updates, and password changes.
 */
final class AuthService
{
    public function __construct(private readonly User $users)
    {
    }

    /**
     * Registers a new attendee account with a hashed password.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors: array<string, string>, user: array<string, mixed>|null}
     */
    public function registerAttendee(array $input): array
    {
        $errors = Validator::validateSignup($input);
        $email = mb_strtolower(trim((string) ($input['email'] ?? '')));

        if (!isset($errors['email']) && $this->users->emailExists($email)) {
            $errors['email'] = 'An account with this email already exists.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors, 'user' => null];
        }

        $hash = password_hash((string) $input['password'], PASSWORD_DEFAULT);
        $userId = $this->users->create((string) $input['name'], $email, $hash, 'attendee');

        return [
            'ok' => true,
            'errors' => [],
            'user' => $this->users->findById($userId),
        ];
    }

    /**
     * Verifies login credentials using password_verify().
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors: array<string, string>, user: array<string, mixed>|null}
     */
    public function attemptLogin(array $input): array
    {
        $errors = Validator::validateLogin($input);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors, 'user' => null];
        }

        $user = $this->users->findByEmail((string) $input['email']);
        $password = (string) ($input['password'] ?? '');

        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            return [
                'ok' => false,
                'errors' => ['general' => 'Invalid email or password.'],
                'user' => null,
            ];
        }

        // Rehash transparently if PHP upgrades the default algorithm cost later.
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $this->users->updatePassword((int) $user['id'], $newHash);
        }

        return ['ok' => true, 'errors' => [], 'user' => $user];
    }

    /**
     * Updates an existing user's name and email after uniqueness check.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors: array<string, string>, user: array<string, mixed>|null}
     */
    public function updateProfile(int $userId, array $input): array
    {
        $errors = Validator::validateProfileUpdate($input);
        $email = mb_strtolower(trim((string) ($input['email'] ?? '')));

        if (!isset($errors['email']) && $this->users->emailExists($email, $userId)) {
            $errors['email'] = 'That email is already used by another account.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors, 'user' => null];
        }

        $this->users->updateProfile($userId, (string) $input['name'], $email);

        return [
            'ok' => true,
            'errors' => [],
            'user' => $this->users->findById($userId),
        ];
    }

    /**
     * Verifies the current password and updates to a new hashed password.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function changePassword(int $userId, array $input): array
    {
        $errors = Validator::validatePasswordChange($input);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $user = $this->users->findById($userId);
        if ($user === null || !password_verify((string) $input['current_password'], (string) $user['password_hash'])) {
            return [
                'ok' => false,
                'errors' => ['current_password' => 'Current password is incorrect.'],
            ];
        }

        $newHash = password_hash((string) $input['new_password'], PASSWORD_DEFAULT);
        $this->users->updatePassword($userId, $newHash);

        return ['ok' => true, 'errors' => []];
    }
}
