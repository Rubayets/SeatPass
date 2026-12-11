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
