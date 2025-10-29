# Balance API (Laravel + PostgreSQL + Docker)

## Запуск
cp .env.example .env
# проставьте DB_* как в docker/docker-compose.yml
docker compose -f docker/docker-compose.yml up -d --build
docker compose -f docker/docker-compose.yml exec app composer install
docker compose -f docker/docker-compose.yml exec app php artisan key:generate
docker compose -f docker/docker-compose.yml exec app php artisan migrate

API доступно на http://localhost:80

## Эндпоинты
POST /api/deposit   {user_id, amount, comment?}
POST /api/withdraw  {user_id, amount, comment?}
POST /api/transfer  {from_user_id, to_user_id, amount, comment?}
GET  /api/balance/{user_id}

## Коды ответов
200 OK, 404 Not Found, 409 Conflict (insufficient funds), 422 Validation error

## Детали реализации
- Денежные операции в транзакциях (DB::transaction)
- Блокировки строк баланса (SELECT ... FOR UPDATE)
- Статусы транзакций: deposit, withdraw, transfer_in, transfer_out
- Decimal(20,2), CHECK amount >= 0
- Переводы записываются парой проводок с общим group_id
- Первая запись баланса создаётся на первом депозите
- Тесты в tests/Feature/BalanceApiTest.php
