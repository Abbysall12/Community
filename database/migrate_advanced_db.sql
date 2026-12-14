-- Advanced Database Objects for Community Resource Sharing
-- Adds: activity_logs table, fn_overdue_days function, 3 views, 3 triggers, 2 stored procedures.

USE community_resource_sharing;

-- 1. Activity Audit Log Table
CREATE TABLE IF NOT EXISTS activity_logs (
  log_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  actor_name VARCHAR(120) NULL,
  actor_role ENUM('member','admin','system') NOT NULL DEFAULT 'system',
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(50) NOT NULL,
  entity_id INT UNSIGNED NULL,
  details VARCHAR(500) NOT NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_activity_created (created_at),
  INDEX idx_activity_user (user_id, created_at),
  INDEX idx_activity_action (action),
  CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 5. SQL Function: Calculate overdue days
DROP FUNCTION IF EXISTS fn_overdue_days;
DELIMITER $$
CREATE FUNCTION fn_overdue_days(
  p_due_date DATE,
  p_return_date DATE,
  p_status VARCHAR(20)
) RETURNS INT
NOT DETERMINISTIC
READS SQL DATA
BEGIN
  IF p_due_date IS NULL THEN
    RETURN 0;
  END IF;

  IF p_status = 'Returned' THEN
    RETURN GREATEST(0, DATEDIFF(COALESCE(p_return_date, p_due_date), p_due_date));
  END IF;

  RETURN GREATEST(0, DATEDIFF(CURDATE(), p_due_date));
END$$
DELIMITER ;

-- 2. SQL Views: Borrowing records, Member information, Overdue items
CREATE OR REPLACE VIEW v_borrowing_records AS
SELECT
  b.borrowing_id,
  b.request_id,
  b.borrow_date,
  b.due_date,
  b.return_date,
  b.status,
  fn_overdue_days(b.due_date, b.return_date, b.status) AS overdue_days,
  r.request_date,
  r.status AS request_status,
  i.item_id,
  i.item_code,
  i.item_name,
  c.category_name,
  i.owner_id,
  ow.name AS owner_name,
  r.borrower_id,
  br.name AS borrower_name,
  br.email AS borrower_email
FROM borrowings b
JOIN borrow_requests r ON r.request_id = b.request_id
JOIN items i ON i.item_id = r.item_id
JOIN categories c ON c.category_id = i.category_id
JOIN users ow ON ow.user_id = i.owner_id
JOIN users br ON br.user_id = r.borrower_id;

CREATE OR REPLACE VIEW v_member_information AS
SELECT
  u.user_id,
  u.name,
  u.email,
  u.address,
  u.is_active,
  u.created_at,
  (SELECT COUNT(*) FROM items i WHERE i.owner_id = u.user_id) AS listed_items,
  (SELECT COUNT(*)
     FROM borrowings b
     JOIN borrow_requests r ON r.request_id = b.request_id
    WHERE r.borrower_id = u.user_id AND b.status IN ('Active','Overdue')) AS active_borrowings,
  (SELECT COUNT(*)
     FROM borrow_requests r
    WHERE r.borrower_id = u.user_id AND r.status = 'Pending') AS pending_requests,
  (SELECT COUNT(*)
     FROM borrowings b
     JOIN borrow_requests r ON r.request_id = b.request_id
    WHERE r.borrower_id = u.user_id AND b.status = 'Overdue') AS overdue_count
FROM users u
WHERE u.role = 'member';

CREATE OR REPLACE VIEW v_overdue_items AS
SELECT
  borrowing_id,
  request_id,
  item_id,
  item_code,
  item_name,
  category_name,
  owner_id,
  owner_name,
  borrower_id,
  borrower_name,
  borrower_email,
  borrow_date,
  due_date,
  overdue_days,
  status
FROM v_borrowing_records
WHERE status = 'Overdue'
   OR (status = 'Active' AND due_date < CURDATE());

-- 4. SQL Triggers: Automate updates when borrowing or return records change
DROP TRIGGER IF EXISTS trg_borrowings_after_insert;
DROP TRIGGER IF EXISTS trg_borrowings_before_update;
DROP TRIGGER IF EXISTS trg_borrowings_after_update;

DELIMITER $$

CREATE TRIGGER trg_borrowings_after_insert
AFTER INSERT ON borrowings
FOR EACH ROW
BEGIN
  UPDATE borrow_requests
     SET status = 'Approved'
   WHERE request_id = NEW.request_id
     AND status = 'Pending';

  UPDATE items i
  JOIN borrow_requests r ON r.item_id = i.item_id
     SET i.availability = 'borrowed'
   WHERE r.request_id = NEW.request_id;

  INSERT INTO activity_logs (user_id, actor_name, actor_role, action, entity_type, entity_id, details)
  VALUES (
    NULL,
    'Database Trigger',
    'system',
    'TRIGGER_LOAN_ACTIVATED',
    'borrowing',
    NEW.borrowing_id,
    CONCAT('Borrowing #', NEW.borrowing_id, ' created (due ', DATE_FORMAT(NEW.due_date, '%Y-%m-%d'), '); item marked borrowed.')
  );
END$$

CREATE TRIGGER trg_borrowings_before_update
BEFORE UPDATE ON borrowings
FOR EACH ROW
BEGIN
  IF NEW.status = 'Returned' AND OLD.status <> 'Returned' THEN
    SET NEW.return_date = COALESCE(NEW.return_date, CURDATE());
  ELSEIF NEW.status = 'Active' AND NEW.due_date < CURDATE() THEN
    SET NEW.status = 'Overdue';
  END IF;
END$$

CREATE TRIGGER trg_borrowings_after_update
AFTER UPDATE ON borrowings
FOR EACH ROW
BEGIN
  IF NEW.status = 'Returned' AND OLD.status <> 'Returned' THEN
    UPDATE items i
    JOIN borrow_requests r ON r.item_id = i.item_id
       SET i.availability = 'available'
     WHERE r.request_id = NEW.request_id;

    INSERT INTO activity_logs (user_id, actor_name, actor_role, action, entity_type, entity_id, details)
    VALUES (
      NULL,
      'Database Trigger',
      'system',
      'TRIGGER_ITEM_RETURNED',
      'borrowing',
      NEW.borrowing_id,
      CONCAT('Borrowing #', NEW.borrowing_id, ' marked Returned; item restored to available.')
    );
  ELSEIF NEW.status = 'Overdue' AND OLD.status = 'Active' THEN
    INSERT INTO activity_logs (user_id, actor_name, actor_role, action, entity_type, entity_id, details)
    VALUES (
      NULL,
      'Database Trigger',
      'system',
      'TRIGGER_LOAN_OVERDUE',
      'borrowing',
      NEW.borrowing_id,
      CONCAT('Borrowing #', NEW.borrowing_id, ' flagged Overdue (due ', DATE_FORMAT(NEW.due_date, '%Y-%m-%d'), ').')
    );
  END IF;
END$$

DELIMITER ;

-- 3. Stored Procedures: Approve borrowing request & confirm return
DROP PROCEDURE IF EXISTS sp_approve_borrow_request;
DROP PROCEDURE IF EXISTS sp_confirm_item_return;

DELIMITER $$

CREATE PROCEDURE sp_approve_borrow_request(
  IN p_request_id INT UNSIGNED,
  IN p_actor_id INT UNSIGNED,
  IN p_due_date DATE
)
SQL SECURITY DEFINER
BEGIN
  DECLARE v_owner_id INT UNSIGNED;
  DECLARE v_borrower_id INT UNSIGNED;
  DECLARE v_item_id INT UNSIGNED;
  DECLARE v_item_name VARCHAR(140);
  DECLARE v_availability VARCHAR(20);
  DECLARE v_req_status VARCHAR(20);
  DECLARE v_actor_name VARCHAR(120);
  DECLARE v_actor_role VARCHAR(20);
  DECLARE v_borrowing_id INT UNSIGNED;

  IF p_due_date IS NULL OR p_due_date < CURDATE() THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Choose a due date today or later.';
  END IF;

  SELECT name, role INTO v_actor_name, v_actor_role
    FROM users
   WHERE user_id = p_actor_id AND is_active = 1
   LIMIT 1;

  IF v_actor_role IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Active user account required.';
  END IF;

  SELECT r.borrower_id, r.item_id, r.status, i.owner_id, i.availability, i.item_name
    INTO v_borrower_id, v_item_id, v_req_status, v_owner_id, v_availability, v_item_name
    FROM borrow_requests r
    JOIN items i ON i.item_id = r.item_id
   WHERE r.request_id = p_request_id
   FOR UPDATE;

  IF v_req_status IS NULL OR v_req_status <> 'Pending' OR (v_actor_role <> 'admin' AND v_owner_id <> p_actor_id) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This request is no longer pending or you cannot manage it.';
  END IF;

  IF v_availability <> 'available' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The item is no longer available.';
  END IF;

  INSERT INTO borrowings (request_id, borrow_date, due_date, status)
  VALUES (p_request_id, CURDATE(), p_due_date, 'Active');

  SET v_borrowing_id = LAST_INSERT_ID();

  INSERT INTO notifications (user_id, message)
  VALUES (v_borrower_id, CONCAT('Your request for “', v_item_name, '” was approved.'));

  INSERT INTO activity_logs (user_id, actor_name, actor_role, action, entity_type, entity_id, details)
  VALUES (
    p_actor_id,
    v_actor_name,
    v_actor_role,
    'BORROW_REQUEST_APPROVED',
    'borrow_request',
    p_request_id,
    CONCAT('Approved request #', p_request_id, ' for “', v_item_name, '” (borrowing #', v_borrowing_id, ', due ', DATE_FORMAT(p_due_date, '%Y-%m-%d'), ').')
  );
END$$

CREATE PROCEDURE sp_confirm_item_return(
  IN p_request_id INT UNSIGNED,
  IN p_actor_id INT UNSIGNED
)
SQL SECURITY DEFINER
BEGIN
  DECLARE v_borrowing_id INT UNSIGNED;
  DECLARE v_owner_id INT UNSIGNED;
  DECLARE v_borrower_id INT UNSIGNED;
  DECLARE v_item_name VARCHAR(140);
  DECLARE v_loan_status VARCHAR(20);
  DECLARE v_actor_name VARCHAR(120);
  DECLARE v_actor_role VARCHAR(20);

  SELECT name, role INTO v_actor_name, v_actor_role
    FROM users
   WHERE user_id = p_actor_id AND is_active = 1
   LIMIT 1;

  IF v_actor_role IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Active user account required.';
  END IF;

  SELECT b.borrowing_id, b.status, r.borrower_id, i.owner_id, i.item_name
    INTO v_borrowing_id, v_loan_status, v_borrower_id, v_owner_id, v_item_name
    FROM borrowings b
    JOIN borrow_requests r ON r.request_id = b.request_id
    JOIN items i ON i.item_id = r.item_id
   WHERE b.request_id = p_request_id
   FOR UPDATE;

  IF v_borrowing_id IS NULL OR v_loan_status = 'Returned' OR (v_actor_role <> 'admin' AND v_owner_id <> p_actor_id) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This return cannot be processed.';
  END IF;

  UPDATE borrowings
     SET status = 'Returned',
         return_date = CURDATE()
   WHERE request_id = p_request_id;

  INSERT INTO notifications (user_id, message)
  VALUES (v_borrower_id, CONCAT('The return of “', v_item_name, '” was confirmed.'));

  INSERT INTO activity_logs (user_id, actor_name, actor_role, action, entity_type, entity_id, details)
  VALUES (
    p_actor_id,
    v_actor_name,
    v_actor_role,
    'ITEM_RETURNED',
    'borrowing',
    v_borrowing_id,
    CONCAT('Confirmed return for “', v_item_name, '” (request #', p_request_id, ').')
  );
END$$

DELIMITER ;
