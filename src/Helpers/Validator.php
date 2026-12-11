<?php

declare(strict_types=1);

namespace SeatPass\Helpers;

/**
 * Central server-side input validation returning friendly field error messages.
 */
final class Validator
{
    private const PASSWORD_MIN_LENGTH = 8;

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validateSignup(array $input): array
    {
        $errors = self::validateNameAndEmail($input);

        $password = (string) ($input['password'] ?? '');
        $confirm = (string) ($input['password_confirm'] ?? '');

        self::appendPasswordRules($errors, 'password', $password, $confirm);

        return $errors;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validateLogin(array $input): array
    {
        $errors = [];
        $email = trim((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        if ($password === '') {
            $errors['password'] = 'Please enter your password.';
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validateProfileUpdate(array $input): array
    {
        return self::validateNameAndEmail($input);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validatePasswordChange(array $input): array
    {
        $errors = [];

        $current = (string) ($input['current_password'] ?? '');
        $newPassword = (string) ($input['new_password'] ?? '');
        $confirm = (string) ($input['new_password_confirm'] ?? '');

        if ($current === '') {
            $errors['current_password'] = 'Please enter your current password.';
        }

        self::appendPasswordRules($errors, 'new_password', $newPassword, $confirm);

        if ($current !== '' && $newPassword !== '' && $current === $newPassword) {
            $errors['new_password'] = 'New password must be different from your current password.';
        }

        return $errors;
    }

    /**
     * Validates event creation and update fields.
     *
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    public static function validateEvent(array $input): array
    {
        $errors = [];

        $title = trim((string) ($input['title'] ?? ''));
        $category = trim((string) ($input['category'] ?? ''));
        $venue = trim((string) ($input['venue'] ?? ''));
        $eventDate = trim((string) ($input['event_date'] ?? ''));
        $eventTime = trim((string) ($input['event_time'] ?? ''));
        $seatLimitRaw = trim((string) ($input['seat_limit'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));

        if (mb_strlen($title) < 3 || mb_strlen($title) > 150) {
            $errors['title'] = 'Event title must be between 3 and 150 characters.';
        }

        if (mb_strlen($category) < 2 || mb_strlen($category) > 60) {
            $errors['category'] = 'Category must be between 2 and 60 characters.';
        }

        if (mb_strlen($venue) < 2 || mb_strlen($venue) > 150) {
            $errors['venue'] = 'Venue must be between 2 and 150 characters.';
        }

        $parsedDate = \DateTimeImmutable::createFromFormat('Y-m-d', $eventDate);
        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $eventDate) {
            $errors['event_date'] = 'Please enter a valid date (YYYY-MM-DD).';
        }

        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $eventTime)) {
            $errors['event_time'] = 'Please enter a valid time (HH:MM).';
        }

        $seatLimit = filter_var($seatLimitRaw, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 100000],
        ]);
        if ($seatLimit === false) {
            $errors['seat_limit'] = 'Seat limit must be a whole number between 1 and 100,000.';
        }

        if (mb_strlen($description) < 10 || mb_strlen($description) > 5000) {
            $errors['description'] = 'Description must be between 10 and 5000 characters.';
        }

        return $errors;
    }

    /**
     * Shared validation for full name and email address.
     *
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    private static function validateNameAndEmail(array $input): array
    {
        $errors = [];
        $name = trim((string) ($input['name'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));

        $nameLen = mb_strlen($name);
        if ($nameLen < 2 || $nameLen > 100) {
            $errors['name'] = 'Name must be between 2 and 100 characters.';
        }

        if ($email === '' || mb_strlen($email) > 191 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        return $errors;
    }

    /**
     * Shared password strength and confirmation checks.
     *
     * @param array<string, string> $errors
     */
    private static function appendPasswordRules(
        array &$errors,
        string $field,
        string $password,
        string $confirm
    ): void {
        if (strlen($password) < self::PASSWORD_MIN_LENGTH) {
            $errors[$field] = 'Password must be at least ' . self::PASSWORD_MIN_LENGTH . ' characters long.';
        } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            $errors[$field] = 'Password must include at least one letter and one number.';
        }

        if ($confirm === '' || $password !== $confirm) {
            $errors[$field . '_confirm'] = 'Password confirmation does not match.';
        }
    }
}
