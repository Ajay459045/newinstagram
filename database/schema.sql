-- IGDown schema. Import in aaPanel > Database > Import, or: mysql -u USER -p DBNAME < database/schema.sql
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS admin_users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  pass_hash VARCHAR(255) NOT NULL,            -- argon2id/bcrypt hash, never the password
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip_hash CHAR(64) NOT NULL, username VARCHAR(60) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ip (ip_hash, created_at), KEY idx_user (username, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS pages (               -- only edited pages are stored; the rest use built-in defaults
  slug VARCHAR(80) PRIMARY KEY, title VARCHAR(200) NOT NULL DEFAULT '', meta_desc VARCHAR(300) NOT NULL DEFAULT '',
  h1 VARCHAR(200) NOT NULL DEFAULT '', intro VARCHAR(1000) NOT NULL DEFAULT '', body MEDIUMTEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ad_slots (
  slot VARCHAR(40) PRIMARY KEY, label VARCHAR(100) NOT NULL, network VARCHAR(40) NOT NULL DEFAULT '',
  code MEDIUMTEXT NULL, enabled TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS platforms (
  pkey VARCHAR(30) PRIMARY KEY, name VARCHAR(60) NOT NULL, enabled TINYINT(1) NOT NULL DEFAULT 1, sort_order INT NOT NULL DEFAULT 100
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- usage statistics for Admin > Analytics (rows older than 90 days are removed automatically)
CREATE TABLE IF NOT EXISTS events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ts DATETIME NOT NULL,
  platform VARCHAR(30) NOT NULL DEFAULT '',
  ok TINYINT(1) NOT NULL DEFAULT 0,
  err VARCHAR(30) NOT NULL DEFAULT '',
  country CHAR(2) NOT NULL DEFAULT '',
  link VARCHAR(190) NOT NULL DEFAULT '',
  vid CHAR(12) NOT NULL DEFAULT '',
  KEY k_ts (ts),
  KEY k_pf (platform, ts)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS settings (k VARCHAR(60) PRIMARY KEY, v MEDIUMTEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS contact_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, email VARCHAR(150) NOT NULL,
  subject VARCHAR(150) NOT NULL, message TEXT NOT NULL, ip_hash CHAR(64) NOT NULL, is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_read (is_read, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO ad_slots (slot, label) VALUES
 ('head_code','Head code (AdSense auto-ads / site verification, loads on every page)'),
 ('header_below','Below the main downloader box'),('result_below','Under the download results'),
 ('content_mid','Inside long content (middle of page)'),('footer_above','Above the footer');
INSERT IGNORE INTO platforms (pkey, name, sort_order) VALUES
 ('instagram','Instagram',1),('facebook','Facebook',2),('tiktok','TikTok',3),('twitter','X (Twitter)',4),('pinterest','Pinterest',5),
 ('reddit','Reddit',6),('snapchat','Snapchat',7),('threads','Threads',8),('vimeo','Vimeo',9),('dailymotion','Dailymotion',10),
 ('tumblr','Tumblr',11),('linkedin','LinkedIn',12),('twitch','Twitch',13),('telegram','Telegram',14),('likee','Likee',15),
 ('vk','VK',16),('imgur','Imgur',17),('ninegag','9GAG',18),('rumble','Rumble',19),('bluesky','Bluesky',20),
 ('streamable','Streamable',21),('soundcloud','SoundCloud',22),('bilibili','Bilibili',23),('odysee','Odysee',24),
 ('youtube','YouTube (blocked by default)',90),('whatsapp','WhatsApp Status (local saver)',91);
