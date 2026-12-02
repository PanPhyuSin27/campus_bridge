<?php

namespace App\Services\Mentor;

use App\Models\MentorPost;

/**
 * Builds and compares the learner-visible arrangement of a mentor post.
 *
 * The arrangement is a normalised array so that functionally identical inputs
 * compare equal regardless of ordering, formatting or padding. Only fields a
 * learner actually relies upon when attending a session are included.
 *
 * Deliberately excluded:
 * - title and description (cosmetic),
 * - max_participants (capacity is governed by its own rules),
 * - status (its own lifecycle),
 * - the meeting_url itself. A keyed fingerprint is stored instead so a changed
 *   join link still triggers reconfirmation while no credential ever reaches a
 *   snapshot or an API payload.
 */
class MentorPostArrangement
{
    /**
     * Fields whose change requires the learner to reconfirm.
     *
     * @var array<int, string>
     */
    public const MEANINGFUL_FIELDS = [
        'availability',
        'teaching_mode',
        'meeting_platform',
        'meeting_arrangements_changed',
        'campus_location_id',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function snapshot(MentorPost $post): array
    {
        $slots = $post->availabilities
            ->map(fn ($slot): array => [
                'start_date' => AvailabilityWindow::dateValue($slot->start_date),
                'end_date' => AvailabilityWindow::dateValue($slot->end_date),
                'start_time' => AvailabilityWindow::timeValue($slot->start_time),
                'end_time' => AvailabilityWindow::timeValue($slot->end_time),
            ])
            ->all();

        return [
            'availability' => self::normalizeSlots($slots),
            'teaching_mode' => $post->teaching_mode,
            'meeting_platform' => $post->meeting_platform,
            'meeting_url_fingerprint' => self::meetingUrlFingerprint($post->meeting_url),
            'campus_location_id' => $post->campus_location_id === null
                ? null
                : (int) $post->campus_location_id,
        ];
    }

    /**
     * The safe, learner-facing view used by API responses and dialogs. It never
     * contains the private meeting URL.
     *
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>|null  $previous
     * @return array<string, mixed>
     */
    public static function describe(array $snapshot, ?array $previous = null): array
    {
        $platformChanged = $previous !== null
            && ($previous['meeting_platform'] ?? null) !== ($snapshot['meeting_platform'] ?? null);
        $linkChanged = $previous !== null
            && ($previous['meeting_url_fingerprint'] ?? null) !== ($snapshot['meeting_url_fingerprint'] ?? null);

        return [
            'availability' => is_array($snapshot['availability'] ?? null)
                ? $snapshot['availability']
                : [],
            'teaching_mode' => $snapshot['teaching_mode'] ?? null,
            'meeting_platform' => $snapshot['meeting_platform'] ?? null,
            'campus_location_id' => $snapshot['campus_location_id'] ?? null,
            // Boolean only. The actual link (or its fingerprint) is never exposed.
            'meeting_arrangements_changed' => $platformChanged || $linkChanged,
        ];
    }

    /**
     * Compares two arrangement snapshots. Returns the meaningful field names that
     * differ, in a stable order. An empty array means the change is cosmetic.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<int, string>
     */
    public static function changedFields(array $before, array $after): array
    {
        $changed = [];

        if (($before['availability'] ?? []) !== ($after['availability'] ?? [])) {
            $changed[] = 'availability';
        }

        foreach (['teaching_mode', 'meeting_platform', 'campus_location_id'] as $field) {
            if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                $changed[] = $field;
            }
        }

        if (
            ($before['meeting_url_fingerprint'] ?? null)
            !== ($after['meeting_url_fingerprint'] ?? null)
        ) {
            $changed[] = 'meeting_arrangements_changed';
        }

        return $changed;
    }

    /**
     * A keyed, non-reversible marker for the private join link. Equality is all
     * the domain needs; the URL itself is never persisted in a snapshot.
     */
    private static function meetingUrlFingerprint(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $key = (string) config('app.key');

        return $key === ''
            ? hash('sha256', $url)
            : hash_hmac('sha256', $url, $key);
    }

    /**
     * Normalises a slot list so ordering and formatting never fabricate a change.
     *
     * @param  array<int, array<string, mixed>>  $slots
     * @return array<int, array<string, mixed>>
     */
    public static function normalizeSlots(array $slots): array
    {
        $normalized = array_map(fn (array $slot): array => [
            'start_date' => $slot['start_date'] ?? null,
            'end_date' => $slot['end_date'] ?? null,
            'start_time' => $slot['start_time'] ?? null,
            'end_time' => $slot['end_time'] ?? null,
        ], $slots);

        usort($normalized, fn (array $left, array $right): int => [
            $left['start_date'], $left['start_time'], $left['end_date'], $left['end_time'],
        ] <=> [
            $right['start_date'], $right['start_time'], $right['end_date'], $right['end_time'],
        ]);

        // Collapse exact duplicates: the same window listed twice is not a change.
        return array_values(array_unique($normalized, SORT_REGULAR));
    }
}
