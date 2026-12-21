CREATE TABLE IF NOT EXISTS `login_throttle` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `throttle_scope` enum('login','reset') COLLATE utf8mb4_unicode_ci NOT NULL,
  `throttle_ip` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `throttle_identifier` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `date_created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_login_throttle_identifier` (`throttle_scope`,`throttle_identifier`,`date_created`),
  KEY `idx_login_throttle_ip` (`throttle_scope`,`throttle_ip`,`date_created`),
  KEY `idx_login_throttle_created` (`date_created`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
