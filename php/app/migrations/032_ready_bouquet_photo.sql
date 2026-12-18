-- Отдельное фото уже собранного букета. Оно не заменяет референс заказа.

ALTER TABLE orders
  ADD COLUMN plannerReadyPhoto VARCHAR(300) NOT NULL DEFAULT '' AFTER plannerPhoto;

ALTER TABLE planner_orders
  ADD COLUMN readyPhoto VARCHAR(300) NOT NULL DEFAULT '' AFTER photo;
