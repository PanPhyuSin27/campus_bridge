<?php

namespace App\Services\Mentor;

use App\Models\Availability;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;

class AvailabilityWindow
{
    public const TIMEZONE = 'Asia/Yangon';

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE);
    }

    public static function isUsable(
        Availability $availability,
        ?CarbonImmutable $now = null
    ): bool {
        $now = ($now ?? self::now())->setTimezone(self::TIMEZONE);
        $end = self::completeSlotEnd($availability);

        return $end !== null && $end > $now->format('Y-m-d H:i:s');
    }

    public static function hasUsableSlot(
        iterable $availabilities,
        ?CarbonImmutable $now = null
    ): bool {
        foreach ($availabilities as $availability) {
            if ($availability instanceof Availability && self::isUsable($availability, $now)) {
                return true;
            }
        }

        return false;
    }

    public static function hasCompleteSlot(iterable $availabilities): bool
    {
        foreach ($availabilities as $availability) {
            if ($availability instanceof Availability && self::completeSlotEnd($availability) !== null) {
                return true;
            }
        }

        return false;
    }

    public static function latestEndAt(iterable $availabilities): ?CarbonImmutable
    {
        $latest = null;

        foreach ($availabilities as $availability) {
            if ($availability instanceof Availability) {
                $latest = max($latest, self::completeSlotEnd($availability));
            }
        }

        return $latest === null ? null : CarbonImmutable::parse($latest, self::TIMEZONE);
    }

    private static function completeSlotEnd(Availability $availability): ?string
    {
        $startDate = self::dateValue($availability->start_date);
        $endDate = self::dateValue($availability->end_date);
        $startTime = self::timeValue($availability->start_time);
        $endTime = self::timeValue($availability->end_time);

        if (
            $startDate === null
            || $endDate === null
            || $startTime === null
            || $endTime === null
            || $startDate > $endDate
            || $startTime >= $endTime
        ) {
            return null;
        }

        return $endDate.' '.$endTime;
    }

    /**
     * Two availability windows overlap only when both their date ranges and
     * their daily time ranges intersect. Adjacent ranges are not overlaps.
     */
    public static function slotsOverlap(Availability $left, Availability $right): bool
    {
        $leftStartDate = self::dateValue($left->start_date);
        $leftEndDate = self::dateValue($left->end_date);
        $leftStartTime = self::timeValue($left->start_time);
        $leftEndTime = self::timeValue($left->end_time);

        $rightStartDate = self::dateValue($right->start_date);
        $rightEndDate = self::dateValue($right->end_date);
        $rightStartTime = self::timeValue($right->start_time);
        $rightEndTime = self::timeValue($right->end_time);

        if (
            $leftStartDate === null
            || $leftEndDate === null
            || $leftStartTime === null
            || $leftEndTime === null
            || $rightStartDate === null
            || $rightEndDate === null
            || $rightStartTime === null
            || $rightEndTime === null
        ) {
            return false;
        }

        return $leftStartDate <= $rightEndDate
            && $rightStartDate <= $leftEndDate
            && $leftStartTime < $rightEndTime
            && $rightStartTime < $leftEndTime;
    }

    /**
     * Check a concrete booking interval against a daily availability window.
     * The window is expanded per day so bookings that cross midnight are
     * compared correctly against each day's time range.
     */
    public static function bookingOverlapsSlot(
        CarbonImmutable $bookingStart,
        int $durationMinutes,
        Availability $slot
    ): bool {
        if ($durationMinutes <= 0) {
            return false;
        }

        $slotStartDate = self::dateValue($slot->start_date);
        $slotEndDate = self::dateValue($slot->end_date);
        $slotStartTime = self::timeValue($slot->start_time);
        $slotEndTime = self::timeValue($slot->end_time);

        if (
            $slotStartDate === null
            || $slotEndDate === null
            || $slotStartTime === null
            || $slotEndTime === null
        ) {
            return false;
        }

        $bookingStart = $bookingStart->setTimezone(self::TIMEZONE);
        $bookingEnd = $bookingStart->addMinutes($durationMinutes);

        $firstDate = max($slotStartDate, $bookingStart->toDateString());
        $lastDate = min($slotEndDate, $bookingEnd->toDateString());

        if ($firstDate > $lastDate) {
            return false;
        }

        $cursor = CarbonImmutable::parse($firstDate, self::TIMEZONE)->startOfDay();
        $last = CarbonImmutable::parse($lastDate, self::TIMEZONE)->startOfDay();

        while ($cursor <= $last) {
            $windowStart = CarbonImmutable::parse(
                $cursor->toDateString().' '.$slotStartTime,
                self::TIMEZONE
            );
            $windowEnd = CarbonImmutable::parse(
                $cursor->toDateString().' '.$slotEndTime,
                self::TIMEZONE
            );

            if ($bookingStart < $windowEnd && $bookingEnd > $windowStart) {
                return true;
            }

            $cursor = $cursor->addDay();
        }

        return false;
    }

    public static function constrainUsable(
        Builder $query,
        ?CarbonImmutable $now = null
    ): Builder {
        $now = ($now ?? self::now())->setTimezone(self::TIMEZONE);
        $model = $query->getModel();

        return $query
            ->whereNotNull($model->qualifyColumn('start_date'))
            ->whereNotNull($model->qualifyColumn('end_date'))
            ->whereNotNull($model->qualifyColumn('start_time'))
            ->whereNotNull($model->qualifyColumn('end_time'))
            ->whereColumn(
                $model->qualifyColumn('start_date'),
                '<=',
                $model->qualifyColumn('end_date')
            )
            ->whereColumn(
                $model->qualifyColumn('start_time'),
                '<',
                $model->qualifyColumn('end_time')
            )
            ->where(function (Builder $dateQuery) use ($model, $now): void {
                $endDate = $model->qualifyColumn('end_date');

                $dateQuery
                    ->where($endDate, '>', $now->toDateString())
                    ->orWhere(function (Builder $todayQuery) use ($endDate, $model, $now): void {
                        $todayQuery
                            ->where($endDate, '=', $now->toDateString())
                            ->where(
                                $model->qualifyColumn('end_time'),
                                '>',
                                $now->format('H:i:s')
                            );
                    });
            });
    }

    public static function dateValue(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (! is_string($value)) {
            return null;
        }

        $date = substr(trim($value), 0, 10);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return checkdate($month, $day, $year) ? $date : null;
    }

    public static function timeValue(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('H:i:s');
        }

        if (! is_string($value)) {
            return null;
        }

        $time = trim($value);
        if (! preg_match('/^(\d{2}):(\d{2})(?::(\d{2}))?$/', $time, $matches)) {
            return null;
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];
        $second = isset($matches[3]) ? (int) $matches[3] : 0;

        if ($hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        return sprintf('%02d:%02d:%02d', $hour, $minute, $second);
    }
}
