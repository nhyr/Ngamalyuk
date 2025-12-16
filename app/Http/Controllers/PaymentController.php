<?php

namespace App\Http\Controllers;

use App\Models\Donation;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    public function store(Request $request, Donation $donation)
    {
        $request->validate(['nominal' => 'required|numeric|min:10000']);

        $params = [
            'transaction_details' => [
                'order_id' => 'donation-' . explode('@', Auth::user()->email)[0] . '-' . Str::uuid(),
                'gross_amount' => (int) $request->nominal, // ✅ FIX
            ],
            'item_details' => [[
                'price' => (int) $request->nominal, // ✅ FIX
                'quantity' => 1,
                'name' => $donation->title
            ]],
            'customer_details' => [
                'first_name' => Auth::user()->name,
                'email' => Auth::user()->email
            ],
            'enabled_payments' => [
                'credit_card', 'bri_va', 'bni_va', 'bca_va',
                'gopay', 'indomaret', 'danamon_online',
                'akulaku', 'shopeepay', 'kredivo', 'uob_ezpay', 'other_qris'
            ],
            // 🔥 TAMBAHKAN INI
         'callbacks' => [
        'finish'   => url('/payment/finish'),
        'unfinish' => url('/payment/unfinish'),
        'error'    => url('/payment/error'),
    ],

        ];

        $serverKey = config('services.midtrans.server_key');
        $auth = base64_encode($serverKey . ':');

        $response = Http::withHeaders([
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Authorization' => "Basic $auth"
        ])->post('https://app.sandbox.midtrans.com/snap/v1/transactions', $params);

       $responseDecoded = json_decode($response->body());

if (!isset($responseDecoded->redirect_url)) {
    return back()->withErrors([
        'midtrans' => $responseDecoded->error_messages ?? 'Gagal membuat transaksi Midtrans'
    ]);
}

Payment::create([
    'user_id' => Auth::user()->id,
    'donation_id' => $donation->id,
    'order_id' => $params['transaction_details']['order_id'],
    'status' => 'pending',
    'nominal' => $request->nominal,
    'checkout_link' => $responseDecoded->redirect_url,
]);

return redirect($responseDecoded->redirect_url);
}

    public function webhook(Request $request)
    {
        // ✅ DIRAPIKAN (tanpa ubah logika)
        $serverKey = config('services.midtrans.server_key');
        $auth = base64_encode($serverKey . ':');

        $response = Http::withHeaders([
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Authorization' => "Basic $auth",
        ])->get("https://api.sandbox.midtrans.com/v2/$request->order_id/status");

        $response = json_decode($response->body());
        $payment = Payment::where('order_id', $request->order_id)->firstOrFail();

        if (in_array($payment->status, ['capture', 'settlement'])) {
            return response()->json(['message' => 'already processed']);
        }

        $payment->status = $response->transaction_status ?? 'unknown';
        $payment->save();

        return response()->json(['message' => 'success']);
    }

    public function finishTransaction(Request $request)
    {
    $orderId = $request->query('order_id');

    $payment = Payment::where('order_id', $orderId)->first();

    return view('transactions.finish', [
        'order_id' => $orderId,
        'status'   => $payment?->status ?? $request->query('transaction_status'),
    ]);
    }

    public function unfinishTransaction(Request $request)
    {
    return view('transactions.unfinish', [
        'order_id' => $request->query('order_id'),
        'status'   => $request->query('transaction_status'),
    ]);
    }

    public function errorTransaction(Request $request)
    {
    return view('transactions.error', [
        'order_id' => $request->query('order_id'),
        'status'   => $request->query('transaction_status'),
    ]);
    }

}
