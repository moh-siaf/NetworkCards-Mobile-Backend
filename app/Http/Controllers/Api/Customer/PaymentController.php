<?php

namespace App\Http\Controllers\Api\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payment\StorePaymentRequest;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function store(StorePaymentRequest $request, int $order, PaymentService $payments): JsonResponse
    {
        $payment = $payments->initiate(
            (int) $request->user()->id,
            $order,
            $request->string('provider')->toString(),
            (string) $request->header('Idempotency-Key'),
        );

        return response()->json(['data' => $payment], 201);
    }

    public function payWithWallet(Request $request, int $order, PaymentService $payments): JsonResponse
    {
        $payment = $payments->payWithWallet(
            (int) $request->user()->id,
            $order,
            (string) $request->header('Idempotency-Key'),
        );

        return response()->json(['data' => $payment, 'order' => $payment->order()->with('items')->first()]);
    }

    public function mockResult(Request $request, int $order, int $payment, PaymentService $payments): JsonResponse
    {
        abort_unless(config('payment.mock_enabled') && app()->environment(['local', 'testing']), 404);
        $data = $request->validate(['result' => ['required', Rule::in(['success', 'failed', 'cancelled'])]]);
        $record = $payments->completeMock((int) $request->user()->id, $order, $payment, $data['result']);
        return response()->json(['data' => $record, 'order' => $record->order()->with('items')->first()]);
    }

    public function webhook(Request $request, string $provider, PaymentService $payments): JsonResponse
    {
        $payments->handleWebhook($provider, $request->getContent(), (string) $request->header('X-Webhook-Signature'));
        return response()->json(['received' => true]);
    }
}
