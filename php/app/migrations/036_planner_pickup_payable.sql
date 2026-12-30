-- Сумма после скидки до вычета предоплаты. У прежних заказов скидка неизвестна.
ALTER TABLE planner_orders ADD COLUMN pickupPayableKop INT NULL AFTER totalKop;
