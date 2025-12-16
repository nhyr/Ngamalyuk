<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Donation;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    /**
     * CREATE TRANSACTION (POSTMAN)
     */
    public function store(Request $request, $donationId)
    {
        $request->validate([
            'nominal' => 'required|numeric|min:10000'
        ]);

        $donation = Donation::findOrFail($donationId);

        $orderId = 'donation-' . Auth::id() . '-' . Str::uuid();

        $params = [
            'transaction_details' => [
                'order_id'     => $orderId,
                'gross_amount' => (int) $request->nominal,
            ],
            'item_details' => [[
                'price'    => (int) $request->nominal,
                'quantity' => 1,
                'name'     => $donation->title,
            ]],
            'customer_details' => [
                'first_name' => Auth::user()->name,
                'email'      => Auth::user()->email,
            ],
            'callbacks' => [
                'finish' => url('/api/payment/finish'),
                'error'  => url('/api/payment/error'),
            ],
        ];

        $serverKey = config('services.midtrans.server_key');
        $auth = base64_encode($serverKey . ':');

        $response = Http::withHeaders([
            'Authorization' => "Basic $auth",
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
        ])->post('https://app.sandbox.midtrans.com/snap/v1/transactions', $params);

        $result = json_decode($response->body());

        if (!isset($result->redirect_url)) {
            return response()->json([
                'message' => 'Midtrans error',
                'error'   => $result,
            ], 400);
        }

        $payment = Payment::create([
            'user_id'       => Auth::id(),
            'donation_id'   => $donation->id,
            'order_id'      => $orderId,
            'nominal'       => $request->nominal,
            'status'        => 'pending',
            'checkout_link'=> $result->redirect_url,
        ]);

        return response()->json([
            'message'       => 'Transaction created',
            'order_id'      => $orderId,
            'payment_url'   => $result->redirect_url,
            'payment'       => $payment,
        ], 201);
    }

    /**
     * MIDTRANS WEBHOOK
     */
    public function webhook(Request $request)
    {
        $payment = Payment::where('order_id', $request->order_id)->first();

        if (!$payment) {
            return response()->json(['message' => 'Order not found'], 404);
        }

        $payment->status = $request->transaction_status;
        $payment->save();

        return response()->json(['message' => 'Webhook processed']);
    }

    /**
     * FINISH CALLBACK
     */
    public function finish(Request $request)
    {
        return response()->json([
            'message' => 'Payment finished',
            'order_id'=> $request->order_id,
            'status'  => $request->transaction_status,
        ]);
    }

    public function history(Request $request)
    {
        $payments = Payment::with([
                'donation:id,title',
            ])
            ->where('user_id', Auth::id())
            ->latest()
            ->get();

        return response()->json([
            'message' => 'Transaction history',
            'total'   => $payments->count(),
            'data'    => $payments,
        ]);
    }

    public function donation()
    {
        return $this->belongsTo(Donation::class);
    }


    /**
     * ERROR CALLBACK
     */
    public function error(Request $request)
    {
        return response()->json([
            'message' => 'Payment failed',
            'order_id'=> $request->order_id,
            'status'  => $request->transaction_status,
        ], 400);
    }
}
