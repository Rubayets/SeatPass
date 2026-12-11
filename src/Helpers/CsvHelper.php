<?php

declare(strict_types=1);

namespace SeatPass\Helpers;

/**
 * Formats and escapes CSV export cells safely.
 */
final class CsvHelper
{
    /**
     * Neutralizes leading formula characters (=, +, -, @, tab, CR) for spreadsheet safety.
     */
    public static function safeCell(?string $value): string
    {
        $str = (string) $value;
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * Formats an event roster into CSV rows.
     *
     * @param array<int, array<string, mixed>> $roster
     * @return array<int, array<int, string>>
     */
    public static function buildRosterRows(array $roster): array
    {
        $rows = [[
            'Ticket Code',
            'Attendee Name',
            'Email',
            'Ticket Status',
            'Confirmed At',
            'Check-In Status',
            'Checked In At',
        ]];

        foreach ($roster as $item) {
            $checkedInAt = $item['checked_in_at'] ?? null;
            $rows[] = [
                self::safeCell((string) ($item['ticket_code'] ?? '')),
                self::safeCell((string) ($item['attendee_name'] ?? '')),
                self::safeCell((string) ($item['attendee_email'] ?? '')),
                self::safeCell(ucfirst((string) ($item['ticket_status'] ?? ''))),
                self::safeCell((string) ($item['confirmed_at'] ?? '')),
                $checkedInAt ? 'Checked In' : 'Not Checked In',
                self::safeCell((string) ($checkedInAt ?? '')),
            ];
        }

        return $rows;
    }
}
