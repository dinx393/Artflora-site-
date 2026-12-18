-- Магазин отдельно подтверждает, что увидел заказ и может его выполнить.
ALTER TABLE orders
  ADD COLUMN shopAcceptedAt DATETIME NULL AFTER plannerChangedByUserId,
  ADD COLUMN shopAcceptedByUserId INT NULL AFTER shopAcceptedAt;

ALTER TABLE planner_orders
  ADD COLUMN shopAcceptedAt DATETIME NULL AFTER changedByUserId,
  ADD COLUMN shopAcceptedByUserId INT NULL AFTER shopAcceptedAt;

-- Заказы, по которым работа уже началась до появления приёмки, считаем принятыми.
UPDATE orders SET shopAcceptedAt = NOW() WHERE status IN ('ASSEMBLED','PHOTO_SENT','ON_THE_WAY','DONE');
UPDATE planner_orders SET shopAcceptedAt = NOW() WHERE status IN ('ASSEMBLED','PHOTO_SENT','ON_THE_WAY','DONE');
