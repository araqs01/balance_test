<?php


namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DepositRequest;
use App\Http\Requests\WithdrawRequest;
use App\Http\Requests\TransferRequest;
use App\Services\BalanceService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BalanceController extends Controller
{
    public function __construct(private readonly BalanceService $service) {}

    public function deposit(DepositRequest $request): JsonResponse
    {
        try {
            $balance = $this->service->deposit(
                $request->integer('user_id'),
                number_format($request->input('amount'), 2, '.', ''),
                $request->input('comment')
            );

            return response()->json([
                'user_id' => $request->integer('user_id'),
                'balance' => $balance,
            ], 200);

        } catch (HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        }
    }

    public function withdraw(WithdrawRequest $request): JsonResponse
    {
        try {
            $balance = $this->service->withdraw(
                $request->integer('user_id'),
                number_format($request->input('amount'), 2, '.', ''),
                $request->input('comment')
            );

            return response()->json([
                'user_id' => $request->integer('user_id'),
                'balance' => $balance,
            ], 200);

        } catch (HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        }
    }

    public function transfer(TransferRequest $request): JsonResponse
    {
        try {
            $result = $this->service->transfer(
                $request->integer('from_user_id'),
                $request->integer('to_user_id'),
                number_format($request->input('amount'), 2, '.', ''),
                $request->input('comment')
            );

            return response()->json([
                'from_user_id' => $request->integer('from_user_id'),
                'to_user_id'   => $request->integer('to_user_id'),
                'amount'       => number_format($request->input('amount'), 2, '.', ''),
                'from_balance' => $result['from_balance'],
                'to_balance'   => $result['to_balance'],
                'group_id'     => $result['group_id'],
            ], 200);

        } catch (HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        }
    }

    public function balance(int $userId): JsonResponse
    {
        try {
            $balance = $this->service->getBalance($userId);

            return response()->json([
                'user_id' => $userId,
                'balance' => $balance,
            ], 200);

        } catch (HttpException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatusCode());
        }
    }
}
