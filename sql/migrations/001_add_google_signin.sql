-- Run once on an existing cse327_voting database.
-- A fresh import of sql/cse327_voting.sql already includes these fields.
ALTER TABLE `users`
  ADD COLUMN `google_id` varchar(64) DEFAULT NULL AFTER `password_hash`,
  ADD UNIQUE KEY `uq_user_google` (`google_id`);
