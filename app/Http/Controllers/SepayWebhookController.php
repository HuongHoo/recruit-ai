<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PaymentTransaction;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Receives SePay's "money came into the account" webhook and confirms the matching order automatically.
 *
 * SePay retries a delivery until it gets HTTP 2xx with {"success": true}, so every authenticated call is
 * answered that way, and the transaction id is stored once to make repeated deliveries harmless.
 */
class SepayWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $key = (string) config('services.sepay.webhook_key');
        $header = (string) $request->header('Authorization');

        if ($key === '' || ! str_starts_with($header, 'Apikey ') || ! hash_equals($key, substr($header, 7))) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $data = $request->validate([
            'id' => ['required', 'integer'],
            'gateway' => ['nullable', 'string', 'max:50'],
            'transactionDate' => ['nullable', 'string', 'max:30'],
            'accountNumber' => ['nullable', 'string', 'max:30'],
            'code' => ['nullable', 'string', 'max:100'],
            'content' => ['nullable', 'string', 'max:500'],
            'transferType' => ['required', 'in:in,out'],
            'transferAmount' => ['required', 'integer', 'min:0'],
            'referenceCode' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $transaction = PaymentTransaction::query()->create([
                'provider' => 'sepay',
                'provider_txn_id' => (string) $data['id'],
                'gateway' => $data['gateway'] ?? null,
                'account_number' => $data['accountNumber'] ?? null,
                'transfer_type' => $data['transferType'],
                'amount' => $data['transferAmount'],
                'content' => $data['content'] ?? null,
                'reference_code' => $data['referenceCode'] ?? null,
                'transacted_at' => $this->parseDate($data['transactionDate'] ?? null),
                'result' => 'ignored',
                'payload' => $request->all(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['success' => true]);
        }

        if ($data['transferType'] === 'in') {
            $order = Order::findByTransferContent($data['code'] ?? null) ?? Order::findByTransferContent($data['content'] ?? null);

            $result = match (true) {
                $order === null => 'no_order',
                $order->status !== OrderStatus::Pending => 'already_paid',
                $data['transferAmount'] < $order->total => 'underpaid',
                default => $order->markPaid(null, 'sepay') ? 'matched' : 'already_paid',
            };

            $transaction->forceFill(['order_id' => $order?->id, 'result' => $result])->save();
        }

        return response()->json(['success' => true]);
    }

    private function parseDate(?string $value): ?Carbon
    {
        if ($value === null) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d H:i:s', $value, 'Asia/Ho_Chi_Minh');
        } catch (Throwable) {
            return null;
        }
    }
}
