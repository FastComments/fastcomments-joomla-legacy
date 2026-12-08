CREATE TABLE IF NOT EXISTS `#__fastcomments_notified` (
  `comment_id` varchar(64) NOT NULL,
  `created` datetime NOT NULL,
  PRIMARY KEY (`comment_id`),
  KEY `idx_created` (`created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
