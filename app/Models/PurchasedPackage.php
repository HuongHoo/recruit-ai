<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One promotion package unit. Usable once its order is paid; attaching it to a job starts the countdown.
 *
 * @property Carbon|null $activated_at
 * @property Carbon|null $expires_at
 */
class PurchasedPackage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'days' => 'integer',
            'price' => 'integer',
            'activated_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<JobPost, $this>
     */
    public function jobPost(): BelongsTo
    {
        return $this->belongsTo(JobPost::class);
    }

    /** Paid and not yet attached to a job. */
    #[Scope]
    protected function unused(Builder $query): void
    {
        $query->whereNull('activated_at')->whereRelation('order', 'status', OrderStatus::Paid);
    }

    #[Scope]
    protected function running(Builder $query): void
    {
        $query->whereNotNull('activated_at')->where('expires_at', '>', now());
    }

    public function name(): string
    {
        return config("recruitment.packages.{$this->tier}.name", $this->tier);
    }

    /**
     * Attaches the package to a job. A job already promoted keeps the better tier and gets the days added.
     */
    public function activateOn(JobPost $job): void
    {
        DB::transaction(function () use ($job) {
            $lockedPkg = self::query()->with('order')->whereKey($this->id)->lockForUpdate()->firstOrFail();
            abort_if($lockedPkg->activated_at !== null || $lockedPkg->order->status !== OrderStatus::Paid, 422);

            $lockedJob = JobPost::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            if (! $lockedJob->isVisible()) {
                throw ValidationException::withMessages(['job_post_id' => 'Chỉ gắn gói cho tin đang hiển thị.']);
            }

            $priority = (int) config("recruitment.packages.{$lockedPkg->tier}.priority");
            if ($lockedJob->promoted_until?->isFuture() && $lockedJob->promotion_priority > $priority) {
                throw ValidationException::withMessages(['job_post_id' => 'Tin đang chạy gói cấp cao hơn. Hãy đợi gói hiện tại hết hạn hoặc dùng gói cùng/cao cấp hơn.']);
            }

            $start = $lockedJob->promoted_until?->isFuture() ? $lockedJob->promoted_until : now();
            $expires = $start->copy()->addDays($lockedPkg->days);

            $lockedPkg->forceFill(['job_post_id' => $lockedJob->id, 'activated_at' => now(), 'expires_at' => $expires])->save();

            $lockedJob->forceFill([
                'promotion_tier' => $lockedPkg->tier,
                'promotion_priority' => $priority,
                'promoted_until' => $expires,
            ])->save();

            $this->refresh();
            $job->refresh();
        });
    }
}
