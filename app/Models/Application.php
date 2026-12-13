<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Enums\InterviewStatus;
use Database\Factories\ApplicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A candidate's application to a job post with one chosen CV.
 */
#[Fillable(['cover_letter'])]
class Application extends Model
{
    /** @use HasFactory<ApplicationFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'submitted',
    ];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'status_changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<JobPost, $this>
     */
    public function jobPost(): BelongsTo
    {
        return $this->belongsTo(JobPost::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Cv, $this>
     */
    public function cv(): BelongsTo
    {
        return $this->belongsTo(Cv::class);
    }

    /**
     * @return HasMany<Interview, $this>
     */
    public function interviews(): HasMany
    {
        return $this->hasMany(Interview::class)->orderBy('scheduled_at');
    }

    /**
     * Changes the status and reports whether it actually changed.
     * A move the lifecycle does not allow (e.g. out of a final status) is ignored.
     */
    public function moveTo(ApplicationStatus $status): bool
    {
        if (! $this->status->canMoveTo($status)) {
            return false;
        }

        $this->forceFill(['status' => $status, 'status_changed_at' => now()])->save();

        return true;
    }

    /**
     * The candidate pulls out: the application is closed and upcoming interviews are cancelled.
     */
    public function withdraw(): bool
    {
        if (! $this->moveTo(ApplicationStatus::Withdrawn)) {
            return false;
        }

        $this->interviews()
            ->where('status', InterviewStatus::Scheduled)
            ->update(['status' => InterviewStatus::Cancelled]);

        return true;
    }
}
