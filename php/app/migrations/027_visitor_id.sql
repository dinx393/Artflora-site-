-- Один анонимный посетитель может иметь несколько сессий и вкладок.
-- Это случайный first-party UUID браузера: без имени, телефона, адреса, IP и fingerprinting.
ALTER TABLE visitor_journeys
  ADD COLUMN visitorId CHAR(36) NOT NULL DEFAULT '' AFTER sessionId,
  ADD KEY visitor_journeys_visitor (visitorId, lastAt);
