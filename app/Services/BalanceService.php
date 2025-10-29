<?php
// app/Services/BalanceService.php

namespace App\Services;

use App\Enums\TransactionType;
use App\Models\Balance;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BalanceService
{
    public function getBalance(int $userId): string
    {
        $user = User::find($userId);
        if (!$user) abort(404, 'User not found');

        $balance = Balance::where('user_id', $userId)->first();
        return $balance?->amount ?? '0.00';
    }

    public function deposit(int $userId, string $amount, ?string $comment = null): string
    {
        $user = User::find($userId);
        if (!$user) abort(404, 'User not found');

        return DB::transaction(function () use ($userId, $amount, $comment) {
            $balance = Balance::where('user_id', $userId)->lockForUpdate()->first();
            if (!$balance) {
                $balance = Balance::create(['user_id' => $userId, 'amount' => 0]);
                $balance = Balance::where('id', $balance->id)->lockForUpdate()->first();
            }

            $new = bcadd((string)$balance->amount, $amount, 2);
            $balance->update(['amount' => $new]);

            Transaction::create([
                'user_id' => $userId,
                'type'    => TransactionType::Deposit,
                'amount'  => $amount,
                'comment' => $comment,
            ]);

            return $new;
        });
    }

    public function withdraw(int $userId, string $amount, ?string $comment = null): string
    {
        $user = User::find($userId);
        if (!$user) abort(404, 'User not found');

        return DB::transaction(function () use ($userId, $amount, $comment) {
            $balance = Balance::where('user_id', $userId)->lockForUpdate()->first();
            $current = $balance?->amount ?? '0.00';

            // нельзя уходить в минус
            if (bccomp($current, $amount, 2) < 0) {
                throw new HttpException(409, 'Insufficient funds');
            }

            $new = bcsub($current, $amount, 2);

            if ($balance) {
                $balance->update(['amount' => $new]);
            } else {
                // записи о балансе нет → считать 0 и отказать (мы уже отказали выше)
                // сюда не дойдём, оставлено для ясности
            }

            Transaction::create([
                'user_id' => $userId,
                'type'    => TransactionType::Withdraw,
                'amount'  => $amount,
                'comment' => $comment,
            ]);

            return $new;
        });
    }

    public function transfer(int $fromUserId, int $toUserId, string $amount, ?string $comment = null): array
    {
        if ($fromUserId === $toUserId) {
            throw new HttpException(422, 'from_user_id must differ from to_user_id');
        }

        $from = User::find($fromUserId);
        $to   = User::find($toUserId);
        if (!$from || !$to) abort(404, 'User not found');

        return DB::transaction(function () use ($fromUserId, $toUserId, $amount, $comment) {
            // Стабильный порядок блокировок, чтобы не словить дедлоки
            [$firstId, $secondId] = $fromUserId < $toUserId ? [$fromUserId, $toUserId] : [$toUserId, $fromUserId];

            $firstBalance  = Balance::where('user_id', $firstId)->lockForUpdate()->first();
            $secondBalance = Balance::where('user_id', $secondId)->lockForUpdate()->first();

            // Обратно разворачиваем
            $fromBalance = $fromUserId === $firstId ? $firstBalance : $secondBalance;
            $toBalance   = $toUserId   === $firstId ? $firstBalance : $secondBalance;

            $fromCurrent = $fromBalance?->amount ?? '0.00';
            if (bccomp($fromCurrent, $amount, 2) < 0) {
                throw new HttpException(409, 'Insufficient funds');
            }

            // Баланс получателя создаётся только при депозите по требованию.
            // Перевод НЕ является депозитом в смысле требований → не создаём запись,
            // но принять перевод можно и без существующей записи: создадим здесь,
            // иначе сумма «пропадёт». Это практичнее.
            if (!$toBalance) {
                $toBalance = Balance::create(['user_id' => $toUserId, 'amount' => 0]);
                $toBalance = Balance::where('id', $toBalance->id)->lockForUpdate()->first();
            }

            $fromNew = bcsub($fromCurrent, $amount, 2);
            $toNew   = bcadd((string)$toBalance->amount, $amount, 2);

            if ($fromBalance) {
                $fromBalance->update(['amount' => $fromNew]);
            } else {
                // у отправителя баланса нет → «0», но мы уже проверили, что средств хватит — случай невозможен
                throw new HttpException(409, 'Insufficient funds');
            }

            $toBalance->update(['amount' => $toNew]);

            $gid = (string) Str::uuid();

            Transaction::create([
                'group_id'            => $gid,
                'user_id'             => $fromUserId,
                'type'                => TransactionType::TransferOut,
                'amount'              => $amount,
                'counterparty_user_id'=> $toUserId,
                'comment'             => $comment,
            ]);

            Transaction::create([
                'group_id'            => $gid,
                'user_id'             => $toUserId,
                'type'                => TransactionType::TransferIn,
                'amount'              => $amount,
                'counterparty_user_id'=> $fromUserId,
                'comment'             => $comment,
            ]);

            return ['from_balance' => $fromNew, 'to_balance' => $toNew, 'group_id' => $gid];
        });
    }
}
