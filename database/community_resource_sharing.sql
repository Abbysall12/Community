CREATE DATABASE IF NOT EXISTS community_resource_sharing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE community_resource_sharing;

CREATE TABLE IF NOT EXISTS users (
  user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('member','admin') NOT NULL DEFAULT 'member',
  address VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_users_role_active (role,is_active)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categories (
  category_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_name VARCHAR(80) NOT NULL UNIQUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS items (
  item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_code VARCHAR(48) NULL UNIQUE,
  owner_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  item_name VARCHAR(140) NOT NULL,
  description TEXT NOT NULL,
  location VARCHAR(255) NOT NULL,
  image_path VARCHAR(255) NULL,
  availability ENUM('available','unavailable','borrowed') NOT NULL DEFAULT 'available',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_items_catalog (availability,category_id),
  INDEX idx_items_name (item_name),
  INDEX idx_items_location (location),
  CONSTRAINT fk_items_owner FOREIGN KEY (owner_id) REFERENCES users(user_id) ON DELETE CASCADE,
  CONSTRAINT fk_items_category FOREIGN KEY (category_id) REFERENCES categories(category_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS borrow_requests (
  request_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id INT UNSIGNED NOT NULL,
  borrower_id INT UNSIGNED NOT NULL,
  request_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status ENUM('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  INDEX idx_requests_item_status (item_id,status),
  INDEX idx_requests_borrower (borrower_id,request_date),
  CONSTRAINT fk_requests_item FOREIGN KEY (item_id) REFERENCES items(item_id) ON DELETE RESTRICT,
  CONSTRAINT fk_requests_borrower FOREIGN KEY (borrower_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS borrowings (
  borrowing_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id INT UNSIGNED NOT NULL UNIQUE,
  borrow_date DATE NOT NULL,
  due_date DATE NOT NULL,
  return_date DATE NULL,
  status ENUM('Active','Overdue','Returned') NOT NULL DEFAULT 'Active',
  INDEX idx_borrowings_status_due (status,due_date),
  CONSTRAINT fk_borrowings_request FOREIGN KEY (request_id) REFERENCES borrow_requests(request_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
  notification_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  message VARCHAR(500) NOT NULL,
  date_created TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  INDEX idx_notifications_user_read (user_id,is_read,date_created),
  CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notification_events (
  event_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  borrowing_id INT UNSIGNED NOT NULL,
  event_type ENUM('due_soon','overdue') NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_borrowing_event (borrowing_id,event_type),
  CONSTRAINT fk_event_borrowing FOREIGN KEY (borrowing_id) REFERENCES borrowings(borrowing_id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO categories (category_name) VALUES ('Tools'),('Books'),('Kitchen'),('Sports'),('Electronics'),('Home & Garden'),('Other');
