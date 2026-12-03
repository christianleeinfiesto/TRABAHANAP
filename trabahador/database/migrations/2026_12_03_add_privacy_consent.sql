-- Records when each user agreed to the TrabaHanap Privacy Notice (Data Privacy Act of 2012).
-- Accounts created before this change stay NULL.
ALTER TABLE users
  ADD COLUMN privacy_consent_at DATETIME NULL DEFAULT NULL AFTER created_at;
