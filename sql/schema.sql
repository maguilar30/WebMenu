-- WebMenu schema and local demo data.
-- Re-importing this file drops the webmenu tables and loads the demo again.

CREATE DATABASE IF NOT EXISTS webmenu CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE webmenu;

SET NAMES utf8mb4;

DROP TABLE IF EXISTS advertisements;
DROP TABLE IF EXISTS suggestion_usage;
DROP TABLE IF EXISTS plan_limits;
DROP TABLE IF EXISTS dish_reviews;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS password_resets;
DROP TABLE IF EXISTS change_log;
DROP TABLE IF EXISTS dishes;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS restaurant_customers;
DROP TABLE IF EXISTS sent_emails;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS restaurants;

CREATE TABLE restaurants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  slug VARCHAR(80) NOT NULL,
  tagline VARCHAR(200) NULL,
  tagline_es VARCHAR(200) NULL,
  description TEXT NULL,
  description_es TEXT NULL,
  logo_path VARCHAR(255) NULL,
  phone VARCHAR(40) NULL,
  public_email VARCHAR(190) NULL,
  address VARCHAR(255) NULL,
  website VARCHAR(255) NULL,
  social_facebook VARCHAR(255) NULL,
  social_instagram VARCHAR(255) NULL,
  social_tiktok VARCHAR(255) NULL,
  social_waze VARCHAR(255) NULL,
  social_whatsapp VARCHAR(255) NULL,
  social_ubereats VARCHAR(255) NULL,
  currency_symbol VARCHAR(8) NOT NULL DEFAULT '₡',
  primary_color CHAR(7) NOT NULL DEFAULT '#9a3412',
  show_unavailable TINYINT(1) NOT NULL DEFAULT 1,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  plan ENUM('free', 'basic', 'advanced', 'premium') NOT NULL DEFAULT 'free',
  category_limit_mode ENUM('plan', 'custom', 'unlimited') NOT NULL DEFAULT 'plan',
  category_limit INT UNSIGNED NULL,
  dish_limit_mode ENUM('plan', 'custom', 'unlimited') NOT NULL DEFAULT 'plan',
  dish_limit INT UNSIGNED NULL,
  suggestion_limit INT UNSIGNED NULL,
  import_enabled TINYINT(1) NOT NULL DEFAULT 0,
  plan_starts_on DATE NOT NULL,
  plan_ends_on DATE NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_restaurants_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  restaurant_id INT UNSIGNED NULL,
  role ENUM('system_admin', 'restaurant_admin', 'user') NOT NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_restaurant (restaurant_id),
  KEY idx_users_role (role),
  CONSTRAINT fk_users_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
  CONSTRAINT chk_user_role CHECK (
    (role = 'system_admin' AND restaurant_id IS NULL)
    OR (role = 'restaurant_admin' AND restaurant_id IS NOT NULL)
    OR (role = 'user' AND restaurant_id IS NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE restaurants
  ADD COLUMN updated_by INT UNSIGNED NULL AFTER updated_at,
  ADD CONSTRAINT fk_restaurants_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL;

CREATE TABLE restaurant_customers (
  restaurant_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (restaurant_id, user_id),
  KEY idx_restaurant_customers_user (user_id),
  CONSTRAINT fk_restaurant_customers_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
  CONSTRAINT fk_restaurant_customers_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reviews (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  restaurant_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  body TEXT NULL,
  is_anonymous TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_reviews_restaurant (restaurant_id, created_at),
  CONSTRAINT fk_reviews_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reset_token (token_hash),
  KEY idx_reset_user (user_id),
  CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE plan_limits (
  plan ENUM('free', 'basic', 'advanced', 'premium') PRIMARY KEY,
  max_categories INT UNSIGNED NULL,
  max_dishes INT UNSIGNED NULL,
  max_suggestions INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO plan_limits (plan, max_categories, max_dishes, max_suggestions) VALUES
  ('free', 1, 5, 30),
  ('basic', 3, 15, 30),
  ('advanced', 5, NULL, 30),
  ('premium', NULL, NULL, 30);

CREATE TABLE suggestion_usage (
  restaurant_id INT UNSIGNED NOT NULL,
  used_on DATE NOT NULL,
  request_count INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (restaurant_id, used_on),
  CONSTRAINT fk_suggestion_usage_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  setting_key VARCHAR(40) PRIMARY KEY,
  setting_value VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  restaurant_id INT UNSIGNED NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(40) NULL,
  message TEXT NOT NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reply_message TEXT NULL,
  replied_at DATETIME NULL,
  replied_by INT UNSIGNED NULL,
  KEY idx_comments_created (created_at),
  KEY idx_comments_replied (replied_at),
  KEY idx_comments_restaurant (restaurant_id, created_at),
  CONSTRAINT fk_comments_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
  CONSTRAINT fk_comments_replied_by FOREIGN KEY (replied_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sent_emails (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sent_by INT UNSIGNED NULL,
  from_email VARCHAR(190) NOT NULL,
  from_name VARCHAR(120) NOT NULL,
  to_email VARCHAR(190) NOT NULL,
  bcc_recipients MEDIUMTEXT NOT NULL,
  subject VARCHAR(190) NOT NULL,
  body_text MEDIUMTEXT NOT NULL,
  body_html MEDIUMTEXT NOT NULL,
  status VARCHAR(20) NOT NULL,
  recipient_count INT UNSIGNED NOT NULL,
  sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sent_emails_sent (sent_at),
  CONSTRAINT fk_sent_emails_user FOREIGN KEY (sent_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_login_email_time (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  restaurant_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  name_es VARCHAR(120) NULL,
  description VARCHAR(255) NULL,
  description_es VARCHAR(255) NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  updated_by INT UNSIGNED NULL,
  KEY idx_categories_restaurant (restaurant_id, sort_order),
  CONSTRAINT fk_categories_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
  CONSTRAINT fk_categories_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dishes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  restaurant_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  name_es VARCHAR(160) NULL,
  description TEXT NULL,
  description_es TEXT NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  image_path VARCHAR(255) NULL,
  is_available TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  updated_by INT UNSIGNED NULL,
  KEY idx_dishes_restaurant (restaurant_id, category_id, sort_order),
  CONSTRAINT fk_dishes_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
  CONSTRAINT fk_dishes_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE CASCADE,
  CONSTRAINT fk_dishes_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT chk_dish_price CHECK (price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE change_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  restaurant_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  user_name VARCHAR(120) NOT NULL,
  area ENUM('restaurant', 'branding', 'category', 'dish') NOT NULL,
  action ENUM('created', 'updated', 'deleted', 'toggled', 'moved') NOT NULL,
  subject VARCHAR(160) NOT NULL,
  change_text VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_change_log_restaurant (restaurant_id, id),
  CONSTRAINT fk_change_log_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
  CONSTRAINT fk_change_log_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dish_reviews (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  restaurant_id INT UNSIGNED NOT NULL,
  dish_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  body TEXT NULL,
  is_anonymous TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_dish_reviews_dish (dish_id, created_at),
  CONSTRAINT fk_dish_reviews_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
  CONSTRAINT fk_dish_reviews_dish FOREIGN KEY (dish_id) REFERENCES dishes (id) ON DELETE CASCADE,
  CONSTRAINT fk_dish_reviews_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT chk_dish_review_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO restaurants
  (name, slug, tagline, tagline_es, description, description_es, phone, address, website, currency_symbol, primary_color, show_unavailable, is_published, is_active, plan_starts_on, plan_ends_on)
VALUES
  ('Harbor & Rye', 'harbor-and-rye', 'Wood fire, cold sea, warm bread', 'Fuego de leña, mar frío, pan caliente',
   'A neighborhood dining room for grilled fish, oysters, and long dinners.',
   'Un comedor de barrio para pescado a la parrilla, ostras y cenas largas.',
   '(415) 555-0148', '18 Wharf Lane, San Francisco', 'https://example.com',
   '$', '#1f4e5f', 1, 1, 1, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 1 YEAR));
SET @harbor := LAST_INSERT_ID();

INSERT INTO restaurants
  (name, slug, tagline, tagline_es, description, description_es, phone, address, currency_symbol, primary_color, show_unavailable, is_published, is_active, plan_starts_on, plan_ends_on)
VALUES
  ('Mesa Verde', 'mesa-verde', 'Fire, herbs, and late lunches', 'Fuego, hierbas y almuerzos tardíos',
   'Wood-grilled plates, salsas, and aguas frescas from a small open kitchen.',
   'Platos a la leña, salsas y aguas frescas de una cocina abierta pequeña.',
   '(505) 555-0194', '42 Canyon Road, Santa Fe',
   '$', '#7a3b24', 1, 1, 1, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 1 YEAR));
SET @mesa := LAST_INSERT_ID();

INSERT INTO users (restaurant_id, role, name, email, password_hash) VALUES
  (NULL, 'system_admin', 'System Admin', 'admin@webmenu.test', '$2y$10$LoUfFDZl.f0B0DbGgrAdXO8mJJUJKsdzHxLw19xNFtehow.wGF34e'),
  (@harbor, 'restaurant_admin', 'Harbor Owner', 'owner@harbor.test', '$2y$10$HYwUcIPnAgPoZ6ZKPL893exTjeK73sIGO09K7aF50XLrRreBtBPpa'),
  (@mesa, 'restaurant_admin', 'Mesa Owner', 'owner@mesa.test', '$2y$10$EIHohjRxCITEBePRBckt3eBtV0X3c/aAclbPtqgBfiKAQCIYBHW0i'),
  (NULL, 'user', 'Sample Member', 'member@webmenu.test', '$2y$10$3imUWAkmum6P79N39xdOI.Pp7qdALNDsf.sOmkiaDzqlPHqDySGxS');

INSERT INTO categories (restaurant_id, name, name_es, description, description_es, sort_order) VALUES
  (@harbor, 'Starters', 'Entradas', 'Small plates while the fire gets going', 'Platillos pequeños mientras se enciende el fuego', 1);
SET @h_starters := LAST_INSERT_ID();
INSERT INTO categories (restaurant_id, name, name_es, description, description_es, sort_order) VALUES
  (@harbor, 'From the fire', 'De la parrilla', NULL, NULL, 2);
SET @h_fire := LAST_INSERT_ID();
INSERT INTO categories (restaurant_id, name, name_es, description, description_es, sort_order) VALUES
  (@harbor, 'Mains', 'Platos fuertes', NULL, NULL, 3);
SET @h_mains := LAST_INSERT_ID();
INSERT INTO categories (restaurant_id, name, name_es, description, description_es, sort_order) VALUES
  (@harbor, 'Dessert', 'Postre', NULL, NULL, 4);
SET @h_dessert := LAST_INSERT_ID();

INSERT INTO dishes (restaurant_id, category_id, name, name_es, description, description_es, price, is_available, sort_order) VALUES
  (@harbor, @h_starters, 'Oysters, chili and lime', 'Ostras, chile y limón', 'Half dozen, served on ice.', 'Media docena, servidas en hielo.', 18.00, 1, 1),
  (@harbor, @h_starters, 'Rye sourdough and cultured butter', 'Pan de centeno y mantequilla', 'Baked this morning.', 'Horneado esta mañana.', 8.00, 1, 2),
  (@harbor, @h_fire, 'Charred broccoli, almond, lemon', 'Brócoli a la parrilla, almendra y limón', 'With chili oil.', 'Con aceite de chile.', 14.00, 1, 1),
  (@harbor, @h_fire, 'Clams, white wine, herbs', 'Almejas, vino blanco y hierbas', 'Grilled in the shell.', 'A la parrilla en su concha.', 22.00, 0, 2),
  (@harbor, @h_mains, 'Market fish, brown butter, capers', 'Pescado del día, mantequilla y alcaparras', 'The catch changes daily.', 'La pesca cambia cada día.', 32.00, 1, 1),
  (@harbor, @h_mains, 'Dry-aged steak and pepper sauce', 'Corte madurado y salsa de pimienta', 'Served with greens.', 'Servido con hojas verdes.', 44.00, 1, 2),
  (@harbor, @h_dessert, 'Olive oil cake and citrus', 'Bizcocho de aceite y cítricos', 'Warm, with creme fraiche.', 'Tibio, con crema.', 11.00, 1, 1);

INSERT INTO categories (restaurant_id, name, name_es, description, description_es, sort_order) VALUES
  (@mesa, 'Antojitos', 'Antojitos', 'To share at the start', 'Para compartir al inicio', 1);
SET @m_anto := LAST_INSERT_ID();
INSERT INTO categories (restaurant_id, name, name_es, description, description_es, sort_order) VALUES
  (@mesa, 'Plates', 'Platos', NULL, NULL, 2);
SET @m_plates := LAST_INSERT_ID();
INSERT INTO categories (restaurant_id, name, name_es, description, description_es, sort_order) VALUES
  (@mesa, 'Coolers', 'Bebidas', NULL, NULL, 3);
SET @m_drinks := LAST_INSERT_ID();

INSERT INTO dishes (restaurant_id, category_id, name, name_es, description, description_es, price, is_available, sort_order) VALUES
  (@mesa, @m_anto, 'Guacamole, sesame, radish', 'Guacamole, ajonjolí y rábano', 'With warm tortillas.', 'Con tortillas calientes.', 12.00, 1, 1),
  (@mesa, @m_anto, 'Queso fundido', 'Queso fundido', 'Roasted chile and mushrooms.', 'Chile asado y hongos.', 13.00, 0, 2),
  (@mesa, @m_plates, 'Carne asada and salsa verde', 'Carne asada y salsa verde', 'Grilled over wood.', 'Asada a la leña.', 24.00, 1, 1),
  (@mesa, @m_plates, 'Mushroom tlayuda', 'Tlayuda de hongos', 'Black beans, cabbage, and herbs.', 'Frijoles negros, repollo y hierbas.', 19.00, 1, 2),
  (@mesa, @m_drinks, 'Hibiscus cooler', 'Agua de jamaica', 'Lime and a pinch of salt.', 'Limón y una pizca de sal.', 5.00, 1, 1);

CREATE TABLE advertisements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(160) NOT NULL,
  description TEXT NULL,
  price DECIMAL(10,2) NULL,
  image_path VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_ads_active (is_active, sort_order),
  CONSTRAINT chk_ad_price CHECK (price IS NULL OR price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
