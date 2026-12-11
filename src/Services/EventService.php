<?php

declare(strict_types=1);

namespace SeatPass\Services;

use SeatPass\Helpers\BannerUpload;
use SeatPass\Helpers\Validator;
use SeatPass\Models\Event;

/**
 * Handles event creation, editing, closing/reopening, and banner uploads with ownership checks.
 */
final class EventService
{
    public function __construct(
        private readonly Event $events,
        private readonly BannerUpload $bannerUpload
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $bannerFile
     * @return array{ok: bool, errors: array<string, string>, event_id: ?int}
     */
    public function createEvent(
        int $organiserId,
        array $input,
        ?array $bannerFile = null,
        bool $requireUploadedFile = true
    ): array {
        $errors = Validator::validateEvent($input);
        $bannerPath = null;

        if ($errors === []) {
            $upload = $this->bannerUpload->handle($bannerFile, $requireUploadedFile);
            if (!$upload['ok']) {
                $errors['banner'] = (string) $upload['error'];
            } else {
                $bannerPath = $upload['filename'];
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors, 'event_id' => null];
        }

        $eventId = $this->events->create([
            'organiser_id' => $organiserId,
            'title' => $input['title'],
            'category' => $input['category'],
            'venue' => $input['venue'],
            'event_date' => $input['event_date'],
            'event_time' => $input['event_time'],
            'seat_limit' => (int) $input['seat_limit'],
            'description' => $input['description'],
            'banner_path' => $bannerPath,
            'status' => 'open',
        ]);

        return ['ok' => true, 'errors' => [], 'event_id' => $eventId];
    }

    /**
     * @param array<string, mixed> $currentUser
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $bannerFile
     * @return array{ok: bool, errors: array<string, string>}
     */
    public function updateEvent(
        int $eventId,
        array $currentUser,
        array $input,
        ?array $bannerFile = null,
        bool $removeBanner = false,
        bool $requireUploadedFile = true
    ): array {
        $existing = $this->events->findById($eventId);
        if ($existing === null) {
            return ['ok' => false, 'errors' => ['general' => 'Event not found.']];
        }

        if (!$this->canManage($existing, $currentUser)) {
            return ['ok' => false, 'errors' => ['general' => 'You do not have permission to edit this event.']];
        }

        $errors = Validator::validateEvent($input);
        $confirmedCount = (int) $existing['confirmed_count'];
        if (!isset($errors['seat_limit']) && (int) $input['seat_limit'] < $confirmedCount) {
            $errors['seat_limit'] = "Seat limit cannot be less than currently confirmed tickets ({$confirmedCount}).";
        }

        $newBanner = $existing['banner_path'];
        $uploadedNew = false;

        if ($errors === []) {
            $upload = $this->bannerUpload->handle($bannerFile, $requireUploadedFile);
            if (!$upload['ok']) {
                $errors['banner'] = (string) $upload['error'];
            } elseif ($upload['filename'] !== null) {
                $newBanner = $upload['filename'];
                $uploadedNew = true;
            } elseif ($removeBanner) {
                $newBanner = null;
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $this->events->update($eventId, [
            'title' => $input['title'],
            'category' => $input['category'],
            'venue' => $input['venue'],
            'event_date' => $input['event_date'],
            'event_time' => $input['event_time'],
            'seat_limit' => (int) $input['seat_limit'],
            'description' => $input['description'],
            'banner_path' => $newBanner,
        ]);

        if (($uploadedNew || $removeBanner) && !empty($existing['banner_path'])) {
            $this->bannerUpload->delete((string) $existing['banner_path']);
        }

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @param array<string, mixed> $currentUser
     * @return array{ok: bool, error: ?string}
     */
    public function setEventStatus(int $eventId, array $currentUser, string $status): array
    {
        if (!in_array($status, ['open', 'closed'], true)) {
            return ['ok' => false, 'error' => 'Invalid event status.'];
        }

        $existing = $this->events->findById($eventId);
        if ($existing === null) {
            return ['ok' => false, 'error' => 'Event not found.'];
        }

        if (!$this->canManage($existing, $currentUser)) {
            return ['ok' => false, 'error' => 'You do not have permission to update this event.'];
        }

        $this->events->setStatus($eventId, $status);
        return ['ok' => true, 'error' => null];
    }

    /**
     * @param array<string, mixed> $event
     * @param array<string, mixed> $user
     */
    private function canManage(array $event, array $user): bool
    {
        if (($user['role'] ?? '') === 'admin') {
            return true;
        }
        return ($user['role'] ?? '') === 'organiser' && (int) $event['organiser_id'] === (int) $user['id'];
    }
}
