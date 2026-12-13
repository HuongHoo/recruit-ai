<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Notifications\OrderPaid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A package purchase paid by bank transfer, confirmed by an admin or automatically by the SePay webhook.
 *
 * @property OrderStatus $status
 * @property Carbon|null $paid_at
 * @property string|null $paid_via
 */
class Order extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'total' => 'integer',
            'status' => OrderStatus::class,
            'paid_at' => 'datetime',
        ];
    }

    /**
     * Creates a pending order with one purchased package per unit.
     * A line may name the job to promote; that package is then activated on it as soon as the order is paid.
     *
     * @param  array<int, array{tier: string, days: int, quantity: int, job_post_id?: int|null}>  $items
     */
    public static function place(User $user, array $items): self
    {
        return DB::transaction(function () use ($user, $items) {
            do {
                $code = 'DH'.now()->format('ymd').Str::upper(Str::random(6));
            } while (self::query()->where('code', $code)->exists());

            $order = self::query()->create([
                'user_id' => $user->id,
                'code' => $code,
                'total' => collect($items)->sum(fn ($i) => self::price($i['tier'], $i['days']) * $i['quantity']),
            ]);

            foreach ($items as $item) {
                for ($n = 0; $n < $item['quantity']; $n++) {
                    $order->packages()->create([
                        'user_id' => $user->id,
                        'tier' => $item['tier'],
                        'days' => $item['days'],
                        'price' => self::price($item['tier'], $item['days']),
                        'job_post_id' => $item['job_post_id'] ?? null,
                    ]);
                }
            }

            return $order;
        });
    }

    public static function price(string $tier, int $days): int
    {
        return (int) config("recruitment.packages.{$tier}.prices.{$days}");
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<PurchasedPackage, $this>
     */
    public function packages(): HasMany
    {
        return $this->hasMany(PurchasedPackage::class);
    }

    /**
     * Marks a pending order paid, promotes the jobs chosen at checkout and tells the employer.
     * Returns false when the order was no longer pending (already paid or cancelled), so it is safe to call twice.
     *
     * @param  'admin'|'sepay'  $via
     */
    public function markPaid(?User $admin, string $via = 'admin'): bool
    {
        $result = DB::transaction(function () use ($admin, $via) {
            $locked = self::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== OrderStatus::Pending) {
                return null;
            }

            $locked->forceFill(['status' => OrderStatus::Paid, 'paid_at' => now(), 'paid_via' => $via, 'confirmed_by' => $admin?->id])->save();

            return $locked->activateReservedPackages();
        });

        $this->refresh();
        if ($result === null) {
            return false;
        }

        $this->user->notify(new OrderPaid($this, $result['promoted'], $result['skipped']));

        return true;
    }

    /**
     * Activates every package that was bought for a specific job. A package whose job can no longer
     * take it (hidden, closed, or running a higher tier) goes back to "unused" for the employer to place.
     *
     * @return array{promoted: array<int, string>, skipped: array<int, string>}
     */
    private function activateReservedPackages(): array
    {
        $promoted = [];
        $skipped = [];

        foreach ($this->packages()->whereNull('activated_at')->whereNotNull('job_post_id')->with('jobPost')->get() as $package) {
            $job = $package->jobPost;

            try {
                if ($job === null) {
                    throw ValidationException::withMessages(['job_post_id' => 'missing']);
                }
                $package->activateOn($job);
                $promoted[$job->id] = $job->title;
            } catch (ValidationException) {
                $package->forceFill(['job_post_id' => null])->save();
                $skipped[] = $job?->title ?? 'Tin đã bị xóa';
            }
        }

        return ['promoted' => array_values($promoted), 'skipped' => $skipped];
    }

    /**
     * Finds the order whose code appears in a bank transfer note (codes look like DH251213AB12CD).
     */
    public static function findByTransferContent(?string $content): ?self
    {
        if ($content === null || ! preg_match('/DH\d{6}[A-Z0-9]{6}/i', $content, $match)) {
            return null;
        }

        return self::query()->where('code', strtoupper($match[0]))->first();
    }

    /**
     * QR image in the VietQR (NAPAS 247) standard, which every Vietnamese banking app (PVcomBank included)
     * scans to fill in the receiving account, the amount and the transfer note.
     */
    public function qrUrl(): string
    {
        $bank = config('recruitment.payment');

        return 'https://img.vietqr.io/image/'.rawurlencode($bank['bank_id']).'-'.rawurlencode($bank['account_no']).'-compact2.png?'
            .http_build_query(['amount' => $this->total, 'addInfo' => $this->code, 'accountName' => $bank['account_name']]);
    }
}
