<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Models\Collaborator;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\Http;


class Pay2sWebhookDepositCollaboratorController extends Controller
{
    public function handle(Request $request)
    {

        // Kiểm tra token trong header
        $token = $request->header('Authorization');
        if (!$token || !preg_match('/Bearer\s+(.+)/', $token, $matches) || $matches[1] !== env('TOKEN_AUTO_DEPOSIT')) {
            return response()->json([
                'message' => 'Authorization token not found or invalid',
                'success' => false,
            ], 401);
        }
        // Lấy dữ liệu giao dịch
        $data = $request->all();

        // Giả sử mã giao dịch nằm trong trường 'content' và có dạng "TOP7DV9N6HM"
        $content = $data['transactions'][0]['content'] ?? '';
        preg_match('/\bTOP[A-Z0-9]{8}\b/', $content, $matches);
        $transactionReference = $matches[0] ?? null;


        if (!$transactionReference) {
            return response()->json([
                'message' => 'Transaction reference not found in content',
                'success' => false,
            ], 400);
        }

        // tìm đến transaction có transaction_reference = $transactionReference
        $transaction = WalletTransaction::where('transaction_reference', $transactionReference)->first();

        if (!$transaction) {
            return response()->json([
                'message' => 'Transaction not found',
                'success' => false,
            ], 404);
        }

        // kiểm tra transaction có status = pending không
        if ($transaction->status !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'Transaction status is not pending',
            ], 400);
        }

        // tìm đến collaborator có id = $transaction->collaborator_id
        $collaborator = Collaborator::where('id', $transaction->collaborator_id)->first();

        if (!$collaborator) {
            return response()->json([
                'success' => false,
            ], 404);
        }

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
            'success' => true,
        ], 200);
    }
}