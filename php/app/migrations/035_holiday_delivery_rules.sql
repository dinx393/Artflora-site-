-- Условия доставки на праздники: бесплатная доставка в пределах МКАД от 170 BYN.
UPDATE settings
SET value = JSON_SET(value, '$.freeFromKop', 17000)
WHERE `key` = 'delivery' AND JSON_VALID(value) AND JSON_EXTRACT(value, '$.freeFromKop') = 20000;
