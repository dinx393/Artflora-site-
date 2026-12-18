-- Ранее статус «Передан магазину» и назначение филиала сохранялись отдельно.
-- Уже принятые заказы с выбранным реальным филиалом должны сразу появиться в планировщике.
UPDATE orders
SET plannerShopAssigned = 1
WHERE status <> 'NEW'
  AND plannerShopAssigned = 0
  AND shop IN ('uruchye', 'malinovka');
