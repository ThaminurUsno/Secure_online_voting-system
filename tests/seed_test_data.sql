-- =====================================================================
-- tests/seed_test_data.sql
-- CSE 327 QA SEED DATASET - Secure Online Voting System (Parliament 2026)
--
-- PREREQUISITE: import the project schema first (it resets the database):
--     1) phpMyAdmin > Import > sql/cse327_voting.sql        (full schema + demo data)
--     2) Import THIS file (tests/seed_test_data.sql)         (QA accounts + fixtures)
--
-- This seed is ADDITIVE. It never drops or rewrites project tables, so it is
-- safe for evaluation runs. To start over, re-import sql/cse327_voting.sql.
--
-- Passwords (bcrypt, cost 10):
--     QaVoter@2026  -> all qa.voter*@example.com accounts
--     QaMod@2026    -> both qa.moderator accounts
--     Demo@1234     -> untouched demo accounts from the base import
-- Super Admin is NOT a database role in this system (by design, see
-- config/config.php: ADMIN_USERNAME / ADMIN_PASSWORD). Default QA login:
--     admin / Admin@123  (or set your own hash via generate_hash.php)
-- Optional stronger admin hash for config/config.local.php (QaAdmin@2026):
--     define('ADMIN_PASSWORD', '$2y$12$o1NHIFcXmyouedTxeYn3tOYrjRbm34P7UeFnxCi5JfZtWYRqa81eK');
--
-- Tally fixtures produced by this seed (on top of the demo data):
--     Dhaka-1      : Jamal Biswas (AL) wins, 3 votes; QA Green-1 has 1
--     Dhaka-10     : QA Candidate Green-10 wins 2-1-1
--     Chattogram-9 : deliberate TIE 2-2 (shows the "Tied" flag)
-- =====================================================================

USE `cse327_voting`;

-- ---------------------------------------------------------------------
-- 1. Constituency (Chattogram-9 does not exist in the base data)
-- ---------------------------------------------------------------------
INSERT INTO `areas` (`area_id`,`name`,`division`) VALUES
(46,'Chattogram-9','Chattogram');

-- ---------------------------------------------------------------------
-- 2. Political parties (3 QA parties on top of the 6 base parties)
-- ---------------------------------------------------------------------
INSERT INTO `parties` (`party_id`,`name`,`abbreviation`,`color`,`description`) VALUES
(7,'QA Green Party','QGP','#0E7C4A','QA fixture only: governing-side stand-in.'),
(8,'QA Blue Party','QBP','#1D5C96','QA fixture only: opposition stand-in.'),
(9,'QA People Front','QFR','#7A3E9D','QA fixture only: minor party.');

-- ---------------------------------------------------------------------
-- 3. Candidates mapped to the three QA constituencies
--    Dhaka-1 = area 1, Dhaka-10 = area 10, Chattogram-9 = area 46
-- ---------------------------------------------------------------------
INSERT INTO `candidates` (`candidate_id`,`name`,`party_id`,`area_id`,`bio`,`photo_url`,`added_at`) VALUES
(30,'QA Candidate Green-1', 7, 1, 'QA fixture: contests Dhaka-1.', NULL,'2026-12-13 09:00:00'),
(31,'QA Candidate Blue-1',  8, 1, 'QA fixture: contests Dhaka-1.', NULL,'2026-12-10 09:00:00'),
(32,'QA Candidate Green-10',7,10, 'QA fixture: contests Dhaka-10.',NULL,'2026-12-10 09:00:00'),
(33,'QA Candidate Blue-10', 8,10, 'QA fixture: contests Dhaka-10.',NULL,'2026-12-10 09:00:00'),
(34,'QA Independent-10',    6,10, 'QA fixture: independent in Dhaka-10.',NULL,'2026-12-10 09:00:00'),
(35,'QA Candidate Green-9', 7,46, 'QA fixture: contests Chattogram-9.',NULL,'2026-12-10 09:00:00'),
(36,'QA Candidate Blue-9',  8,46, 'QA fixture: contests Chattogram-9.',NULL,'2026-12-10 09:00:00');

-- ---------------------------------------------------------------------
-- 4. Accounts: 2 moderators + 6 voters (verified / unverified / banned)
--    IDs resolve to 68-75 on a fresh base import.
-- ---------------------------------------------------------------------
INSERT INTO `users`
(`full_name`,`national_id`,`area_id`,`email`,`password_hash`,`role`,`verification_status`,`is_banned`,`ban_reason`,`registered_at`) VALUES
('QA Moderator One',  '99000000000000011', 1, 'qa.moderator1@example.com','$2y$10$EF6bg.3EQproOGjCH4yP5uLc3pOV1VecRpL5nd2et94O88oIDyoli','moderator','verified',0,NULL,'2026-12-10 08:00:00'),
('QA Moderator Two',  '99000000000000002', 1,'qa.moderator2@example.com','$2y$10$EF6bg.3EQproOGjCH4yP5uLc3pOV1VecRpL5nd2et94O88oIDyoli','moderator','verified',0,NULL,'2026-12-10 09:00:00'),
('QA Voter One',      '10101010101010101', 1,'qa.voter1@example.com','$2y$10$yErtUxk3c3ACnYxrWDu6nOrV0ZIJ3NWOPMvLUY6lA3l9ddmX42uWa','voter','verified',0,NULL,'2026-12-11 10:00:00'),
('QA Voter Two',      '20202020202020202', 1,'qa.voter2@example.com','$2y$10$yErtUxk3c3ACnYxrWDu6nOrV0ZIJ3NWOPMvLUY6lA3l9ddmX42uWa','voter','verified',0,NULL,'2026-12-11 10:05:00'),
('QA Voter Three',    '30303030303030303',10,'qa.voter3@example.com','$2y$10$yErtUxk3c3ACnYxrWDu6nOrV0ZIJ3NWOPMvLUY6lA3l9ddmX42uWa','voter','verified',0,NULL,'2026-12-11 11:00:00'),
('QA Voter Four',     '40404040404040404', 1,'qa.voter4@example.com','$2y$10$yErtUxk3c3ACnYxrWDu6nOrV0ZIJ3NWOPMvLUY6lA3l9ddmX42uWa','voter','unverified',0,NULL,'2026-12-11 12:00:00'),
('QA Voter Five',     '50505050505050505',46,'qa.voter5@example.com','$2y$10$yErtUxk3c3ACnYxrWDu6nOrV0ZIJ3NWOPMvLUY6lA3l9ddmX42uWa','voter','verified',0,NULL,'2026-12-11 13:00:00'),
('QA Voter Six',      '60606060606060606',10,'qa.voter6@example.com','$2y$10$yErtUxk3c3ACnYxrWDu6nOrV0ZIJ3NWOPMvLUY6lA3l9ddmX42uWa','voter','verified',1,'Unusual sign-in activity','2026-12-11 14:00:00'),
('QA Voter Seven',    '70707070707070707',10,'qa.voter7@example.com','$2y$10$yErtUxk3c3ACnYxrWDu6nOrV0ZIJ3NWOPMvLUY6lA3l9ddmX42uWa','voter','verified',0,NULL,'2026-12-12 08:00:00'),
('Dummy Voter',       '77777777777777777', 1,'dummy.voter@example.com','$2y$10$KJhIbdcKCa2WsqPB0qiETe6wNRoGOBekeH173.jsTyLShFrisyrWG','voter','verified',0,NULL,'2026-12-12 10:00:00');

SET @mod1   := (SELECT user_id FROM users WHERE email='qa.moderator1@example.com');
SET @voter1 := (SELECT user_id FROM users WHERE email='qa.voter1@example.com');
SET @voter2 := (SELECT user_id FROM users WHERE email='qa.voter2@example.com');
SET @voter3 := (SELECT user_id FROM users WHERE email='qa.voter3@example.com');
SET @voter4 := (SELECT user_id FROM users WHERE email='qa.voter4@example.com');
SET @voter5 := (SELECT user_id FROM users WHERE email='qa.voter5@example.com');
SET @voter6 := (SELECT user_id FROM users WHERE email='qa.voter6@example.com');
SET @voter7 := (SELECT user_id FROM users WHERE email='qa.voter7@example.com');

-- ---------------------------------------------------------------------
-- 5. Election lifecycle: testing starts at `active`
-- ---------------------------------------------------------------------
UPDATE `election_state` SET `status`='active', `updated_at`='2026-12-13 08:00:00' WHERE `id`=1;

-- ---------------------------------------------------------------------
-- 6. Participation (votes) + ballot box (ballots) — kept in the same
--    shape the base data uses: the two tables are intentionally decoupled.
--    voter2/voter3/voter5 are pre-voted; everyone else must be votable.
--    Extra QA ballots create deterministic tallies:
--      Dhaka-10     : Green-10 (c32) wins 2 - 1 - 1
--      Chattogram-9 : deliberate TIE 2-2 (c35 vs c36)
-- ---------------------------------------------------------------------
INSERT INTO `votes` (`user_id`,`area_id`,`receipt_code`,`voted_at`) VALUES
(@voter2, 1, 'BD26-QAAA-0001','2026-12-12 09:15:00'),
(@voter3,10, 'BD26-QAAA-0002','2026-12-12 09:40:00'),
(@voter5,46, 'BD26-QAAA-0003','2026-12-12 15:30:00');

INSERT INTO `ballots` (`ballot_uid`,`candidate_id`,`area_id`) VALUES
(MD5('qa-ballot-1'), 30,  1),   -- voter2's ballot (Dhaka-1)
(MD5('qa-ballot-2'), 32, 10),   -- voter3's ballot (Dhaka-10)
(MD5('qa-ballot-3'), 32, 10),
(MD5('qa-ballot-4'), 33, 10),
(MD5('qa-ballot-5'), 34, 10),
(MD5('qa-ballot-6'), 35, 46),
(MD5('qa-ballot-7'), 35, 46),
(MD5('qa-ballot-8'), 36, 46),
(MD5('qa-ballot-9'), 36, 46);

-- ---------------------------------------------------------------------
-- 7. Behavioural metadata for the anomaly model (hashes are opaque keys;
--    the QA "shared network" pattern puts voter4 and voter5 together)
-- ---------------------------------------------------------------------
INSERT INTO `activity_events` (`user_id`,`event_type`,`ip_hash`,`ua_hash`,`area_id`,`created_at`) VALUES
(@voter1,'register', SHA2('qa-ip-single-1',256), SHA2('qa-ua-1',256), 1, '2026-12-11 10:00:00'),
(@voter1,'otp_sent', SHA2('qa-ip-single-1',256), SHA2('qa-ua-1',256), NULL,'2026-12-11 10:02:00'),
(@voter1,'otp_ok',   SHA2('qa-ip-single-1',256), SHA2('qa-ua-1',256), NULL,'2026-12-11 10:05:00'),
(@voter1,'login_ok', SHA2('qa-ip-single-1',256), SHA2('qa-ua-1',256), NULL,'2026-12-11 10:06:00'),
(@voter2,'register', SHA2('qa-ip-single-1',256), SHA2('qa-ua-1',256), 1,   '2026-12-11 10:10:00'),
(@voter2,'vote',     SHA2('qa-ip-single-1',256), SHA2('qa-ua-1',256), NULL,'2026-12-12 14:28:00'),
(@voter3,'register', SHA2('qa-ip-single-2',256), SHA2('qa-ua-2',256), 10,  '2026-12-11 11:00:00'),
(@voter3,'vote',     SHA2('qa-ip-single-2',256), SHA2('qa-ua-2',256), NULL,'2026-12-12 15:40:00'),
(@voter4,'register', SHA2('qa-ip-shared-net',256), SHA2('qa-ua-1',256), 1,  '2026-12-12 09:00:00'),
(@voter4,'otp_sent', SHA2('qa-ip-shared-net',256), SHA2('qa-ua-2',256), NULL,'2026-12-12 09:02:00'),
(@voter4,'otp_fail', SHA2('qa-ip-shared-net',256), SHA2('qa-ua-2',256), NULL,'2026-12-12 09:03:00'),
(@voter4,'otp_ok',   SHA2('qa-ip-shared-net',256), SHA2('qa-ua-2',256), NULL,'2026-12-12 09:10:00'),
(@voter5,'register', SHA2('qa-ip-shared-net',256), SHA2('qa-ua-2',256),46,  '2026-12-11 13:00:00'),
(@voter5,'vote',     SHA2('qa-ip-shared-net',256), SHA2('qa-ua-2',256), NULL,'2026-12-12 15:30:00'),
(@voter6,'register', SHA2('qa-ip-burst',256), SHA2('qa-ua-3',256), 10,  '2026-12-11 14:00:00'),
(@voter6,'otp_fail', SHA2('qa-ip-burst',256), SHA2('qa-ua-3',256), NULL,'2026-12-11 14:05:00'),
(@voter6,'otp_fail', SHA2('qa-ip-burst',256), SHA2('qa-ua-3',256), NULL,'2026-12-11 14:06:00'),
(@voter6,'login_fail', SHA2('qa-ip-burst',256), SHA2('qa-ua-3',256), NULL,'2026-12-11 14:10:00'),
(@voter6,'login_fail', SHA2('qa-ip-burst',256), SHA2('qa-ua-3',256), NULL,'2026-12-11 14:11:00'),
(@voter6,'login_fail', SHA2('qa-ip-burst',256), SHA2('qa-ua-3',256), NULL,'2026-12-11 14:12:00'),
(@voter7,'register', SHA2('qa-ip-single-2',256), SHA2('qa-ua-2',256), 10, '2026-12-12 08:00:00'),
(@voter7,'otp_sent', SHA2('qa-ip-single-2',256), SHA2('qa-ua-2',256), NULL,'2026-12-12 08:02:00'),
(@voter7,'otp_ok',   SHA2('qa-ip-single-2',256), SHA2('qa-ua-2',256), NULL,'2026-12-12 08:05:00'),
(@voter7,'login_ok', SHA2('qa-ip-single-2',256), SHA2('qa-ua-2',256), NULL,'2026-12-12 08:06:00');

-- ---------------------------------------------------------------------
-- 8. Risk scores (advisory output of AI Feature 1)
-- ---------------------------------------------------------------------
INSERT INTO `risk_scores` (`user_id`,`score`,`level`,`reasons`,`features`,`engine`,`review_status`,`reviewed_by`,`reviewed_at`,`review_note`,`scored_at`) VALUES
(@voter4, 15.0, 'low',
 '["1 incorrect verification code attempts"]',
 '{"regs_same_ip_24h":2,"regs_same_ip_area_24h":0,"otp_requests":1,"otp_failures":1,"failed_logins":0,"login_count_24h":1,"distinct_ips":1,"distinct_user_agents":1,"minutes_reg_to_vote":null}',
 'rules-fallback','open',NULL,NULL,NULL,'2026-12-12 16:00:00'),
(@voter6, 68.5, 'high',
 '["3 incorrect verification code attempts","3 failed sign-in attempts"]',
 '{"regs_same_ip_24h":1,"regs_same_ip_area_24h":0,"otp_requests":1,"otp_failures":2,"failed_logins":3,"login_count_24h":2,"distinct_ips":1,"distinct_user_agents":1,"minutes_reg_to_vote":null}',
 'iforest-1.0','actioned',@mod1,'2026-12-12 18:00:00','Banned: Unusual sign-in activity','2026-12-12 16:05:00');

-- ---------------------------------------------------------------------
-- 9. Ban appeals: 1 PENDING (voter6, drives the moderator E2E test)
--    plus 1 decided sample (rejected) so the Appeals history is populated.
-- ---------------------------------------------------------------------
INSERT INTO `unban_requests`
(`user_id`,`message`,`status`,`requested_at`,`reviewed_at`,`reviewed_by`,`moderator_note`,`final_label`,`ai_label`,`ai_confidence`,`ai_priority`,`ai_summary`,`ai_keywords`,`ai_engine`) VALUES
(@voter6,
 'My account was banned last week. I share a hostel wifi with four roommates, so the same network address was used by many of us. My verification code failed because I typed the OTP twice, but I am the only person on this account. Please review my login history, it clearly shows one device only.',
 'pending','2026-12-12 18:30:00',NULL,NULL,NULL,NULL,
 'shared_network',0.620,'normal',
 'My account was banned last week. I share a hostel wifi with four roommates, so the same network address was used by many of us. My verification code failed because I typed the OTP twice.',
 'hostel, wifi, network, roommate','tfidf-logreg-1.0'),
((SELECT user_id FROM users WHERE email='rokeya.akter96@example.com'),
 'I only opened extra accounts to test the website for a friend. I did not vote twice and I understand this broke the rules. I accept the outcome either way.',
 'rejected','2026-12-12 19:00:00','2026-12-13 08:30:00',@mod1,
 'Appeal does not explain the behaviour acceptably.','suspicious_intent',
 'suspicious_intent',0.580,'high',
 'I only opened extra accounts to test the website for a friend. I did not vote twice and I understand this broke the rules.',
 'accounts, testing, extra','tfidf-logreg-1.0');

SET @pending_appeal := (SELECT request_id FROM unban_requests WHERE user_id=@voter6 AND status='pending' ORDER BY request_id DESC LIMIT 1);

-- ---------------------------------------------------------------------
-- 10. Append-only audit trail entries (hash-chained, same SHA-256 format
--     as AuditLogger::hashRow:  prev|role|actor|action|desc|timestamp )
--     Appended to the existing chain so "Verify integrity" stays green.
-- ---------------------------------------------------------------------
SET @prev := (SELECT entry_hash FROM audit_logs ORDER BY log_id DESC LIMIT 1);
SET @prev := IFNULL(@prev, '0000000000000000000000000000000000000000000000000000000000000000');

SET @ts := '2026-12-11 10:00:00';
SET @h := SHA2(CONCAT_WS('|', @prev, 'system', '', 'VOTER_REGISTERED', 'New voter registered: QA Voter One (Dhaka-1)', @ts), 256);
INSERT INTO audit_logs (actor_role,actor_id,action_type,description,timestamp,prev_hash,entry_hash)
VALUES ('system',NULL,'VOTER_REGISTERED','New voter registered: QA Voter One (Dhaka-1)',@ts,@prev,@h);
SET @prev := @h;

SET @ts := '2026-12-11 10:05:00';
SET @h := SHA2(CONCAT_WS('|', @prev, 'system', '', 'EMAIL_VERIFIED', 'Voter verified their email', @ts), 256);
INSERT INTO audit_logs (actor_role,actor_id,action_type,description,timestamp,prev_hash,entry_hash)
VALUES ('system',NULL,'EMAIL_VERIFIED','Voter verified their email',@ts,@prev,@h);
SET @prev := @h;

SET @ts := '2026-12-12 14:28:00';
SET @h := SHA2(CONCAT_WS('|', @prev, 'voter', CAST(@voter2 AS CHAR), 'VOTE_CAST', 'A verified voter cast a ballot in Dhaka-1', @ts), 256);
INSERT INTO audit_logs (actor_role,actor_id,action_type,description,timestamp,prev_hash,entry_hash)
VALUES ('voter',@voter2,'VOTE_CAST','A verified voter cast a ballot in Dhaka-1',@ts,@prev,@h);
SET @prev := @h;

SET @ts := '2026-12-12 17:30:00';
SET @h := SHA2(CONCAT_WS('|', @prev, 'moderator', CAST(@mod1 AS CHAR), 'VOTER_BANNED', 'Moderator banned voter: QA Voter Six (reason: Unusual sign-in activity)', @ts), 256);
INSERT INTO audit_logs (actor_role,actor_id,action_type,description,timestamp,prev_hash,entry_hash)
VALUES ('moderator',@mod1,'VOTER_BANNED','Moderator banned voter: QA Voter Six (reason: Unusual sign-in activity)',@ts,@prev,@h);
SET @prev := @h;

SET @ts := '2026-12-12 18:30:00';
SET @h := SHA2(CONCAT_WS('|', @prev, 'voter', CAST(@voter6 AS CHAR), 'UNBAN_REQUESTED', 'Banned voter submitted an unban request', @ts), 256);
INSERT INTO audit_logs (actor_role,actor_id,action_type,description,timestamp,prev_hash,entry_hash)
VALUES ('voter',@voter6,'UNBAN_REQUESTED','Banned voter submitted an unban request',@ts,@prev,@h);
SET @prev := @h;

SET @ts := '2026-12-13 08:30:00';
SET @h := SHA2(CONCAT_WS('|', @prev, 'moderator', CAST(@mod1 AS CHAR), 'UNBAN_REJECTED', CONCAT('Moderator rejected appeal #', (SELECT request_id FROM unban_requests WHERE status='rejected' ORDER BY request_id DESC LIMIT 1), ' (AI suggested ''suspicious_intent'', moderator recorded ''suspicious_intent'')'), @ts), 256);
INSERT INTO audit_logs (actor_role,actor_id,action_type,description,timestamp,prev_hash,entry_hash)
VALUES ('moderator',@mod1,'UNBAN_REJECTED',CONCAT('Moderator rejected appeal #', (SELECT request_id FROM unban_requests WHERE status='rejected' ORDER BY request_id DESC LIMIT 1), ' (AI suggested ''suspicious_intent'', moderator recorded ''suspicious_intent'')'),@ts,@prev,@h);
SET @prev := @h;

-- ---------------------------------------------------------------------
-- Sanity checks (run automatically when this file is sourced)
-- ---------------------------------------------------------------------
SELECT 'QA seed summary' AS check_name,
       (SELECT COUNT(*) FROM areas WHERE area_id IN (1,10,46))        AS qa_areas,
       (SELECT COUNT(*) FROM parties  WHERE party_id >= 7)            AS qa_parties,
       (SELECT COUNT(*) FROM candidates WHERE candidate_id >= 30)     AS qa_candidates,
       (SELECT COUNT(*) FROM users    WHERE email LIKE 'qa.%')        AS qa_users,
       (SELECT COUNT(*) FROM votes    WHERE receipt_code LIKE 'BD26-QA%') AS qa_votes,
       (SELECT COUNT(*) FROM ballots  WHERE ballot_uid LIKE MD5('qa-%'))  AS qa_ballots,
       (SELECT COUNT(*) FROM unban_requests WHERE status='pending')   AS pending_appeals;
