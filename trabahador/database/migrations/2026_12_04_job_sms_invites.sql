-- Job invites sent to workers by SMS, and the SMS replies received through textbee.
-- A worker answers an invite by texting "YES <job no.>" (apply) or "NO <job no.>" (decline).

CREATE TABLE IF NOT EXISTS `job_invites` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `job_id` int(11) NOT NULL,
  `worker_id` int(11) NOT NULL,
  `status` enum('sent','accepted','declined') NOT NULL DEFAULT 'sent',
  `sms_sent` tinyint(1) NOT NULL DEFAULT 0,
  `responded_via` enum('sms','app') DEFAULT NULL,
  `responded_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `job_worker` (`job_id`, `worker_id`),
  KEY `worker_status` (`worker_id`, `status`),
  CONSTRAINT `job_invites_job_fk` FOREIGN KEY (`job_id`) REFERENCES `job_requests` (`id`) ON DELETE CASCADE,
  CONSTRAINT `job_invites_worker_fk` FOREIGN KEY (`worker_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Every received SMS is stored once (sms_id is textbee's id), so a reply is never handled twice.
CREATE TABLE IF NOT EXISTS `sms_inbox` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sms_id` varchar(64) NOT NULL,
  `sender` varchar(20) NOT NULL,
  `message` varchar(500) NOT NULL,
  `received_at` datetime DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `result` varchar(255) DEFAULT NULL,
  `processed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `sms_id` (`sms_id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
