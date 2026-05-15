<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Models\Collaborator;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\Http;


class SePayWebhookDepositCollaboratorController extends Controller
{
    public function handle(Request $request)
    {

        // Lấy dữ liệu giao dịch
        $data = $request->all();

        $transactionReference = $data['code'];

        // tìm đến transaction có transaction_reference = $transactionReference
        $transaction = WalletTransaction::where('transaction_reference', $transactionReference)->first();


        // tìm đến collaborator có id = $transaction->collaborator_id
        $collaborator = Collaborator::where('id', $transaction->collaborator_id)->first();




        // cộng tiền vào collaborator
        $collaborator->wallet_balance += $transaction->amount;
        $collaborator->save();


        // cập nhật trạng thái transaction thành completed
        $transaction->status = 'completed';
        $transaction->save();

        Http::post(env('SOCKET_SEND_APPROVAL_DEPOSIT'), [
            'collaborator_id' => $collaborator->id,
            'status' => "00",
            'data' => $transaction->toArray(),
        ]);


        return response()->json([
            'message' => 'Transaction completed',
        ], 200);



        if (!$transaction) {
            return response()->json([
                'message' => 'Transaction not found',
            ], 404);
        }
    }
}
