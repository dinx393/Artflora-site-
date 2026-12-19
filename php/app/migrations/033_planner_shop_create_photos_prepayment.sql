-- Магазины создают собственные заказы, у заказа может быть несколько референсов
-- и отдельная сумма предоплаты.
ALTER TABLE orders
  ADD COLUMN plannerPhotos MEDIUMTEXT NULL AFTER plannerPhoto,
  ADD COLUMN prepaymentKop INT NULL AFTER paid;

ALTER TABLE planner_orders
  ADD COLUMN photos MEDIUMTEXT NULL AFTER photo,
  ADD COLUMN prepaymentKop INT NULL AFTER paid,
  ADD COLUMN deliveryKop INT NULL AFTER prepaymentKop;

UPDATE orders
SET plannerPhotos = JSON_ARRAY(plannerPhoto)
WHERE plannerPhoto <> '' AND (plannerPhotos IS NULL OR plannerPhotos = '');

UPDATE planner_orders
SET photos = JSON_ARRAY(photo)
WHERE photo <> '' AND (photos IS NULL OR photos = '');
