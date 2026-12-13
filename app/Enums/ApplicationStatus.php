<?php

namespace App\Enums;

/**
 * Application lifecycle: Submitted → Viewed → Interview → Passed | Rejected.
 * Passed, Rejected and Withdrawn are final; the candidate may withdraw until a decision is made.
 */
enum ApplicationStatus: string
{
    case Submitted = 'submitted';
    case Viewed = 'viewed';
    case Interview = 'interview';
    case Passed = 'passed';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Đã nộp',
            self::Viewed => 'Đã xem',
            self::Interview => 'Mời phỏng vấn',
            self::Passed => 'Đạt',
            self::Rejected => 'Không đạt',
            self::Withdrawn => 'Đã rút hồ sơ',
        };
    }

    /** Full Tailwind class string for a status badge. */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Submitted => 'bg-slate-100 text-slate-700',
            self::Viewed => 'bg-sky-100 text-sky-700',
            self::Interview => 'bg-amber-100 text-amber-700',
            self::Passed => 'bg-emerald-100 text-emerald-700',
            self::Rejected => 'bg-red-100 text-red-700',
            self::Withdrawn => 'bg-zinc-200 text-zinc-600',
        };
    }

    /**
     * Statuses an employer may set manually ("Viewed" is set automatically when the application is opened).
     *
     * @return array<int, self>
     */
    public static function employerSettable(): array
    {
        return [self::Viewed, self::Interview, self::Passed, self::Rejected];
    }

    /**
     * Statuses this one may move to next.
     *
     * @return array<int, self>
     */
    public function nextStatuses(): array
    {
        return match ($this) {
            self::Submitted => [self::Viewed, self::Interview, self::Passed, self::Rejected, self::Withdrawn],
            self::Viewed => [self::Interview, self::Passed, self::Rejected, self::Withdrawn],
            self::Interview => [self::Passed, self::Rejected, self::Withdrawn],
            self::Passed, self::Rejected, self::Withdrawn => [],
        };
    }

    public function canMoveTo(self $status): bool
    {
        return in_array($status, $this->nextStatuses(), true);
    }

    /**
     * A decision has been made (or the candidate left); the application can no longer change.
     */
    public function isFinal(): bool
    {
        return $this->nextStatuses() === [];
    }
}
