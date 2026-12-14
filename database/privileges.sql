-- Database Privilege Separation (GRANT and REVOKE)
-- Demonstrates least-privilege separation between the web application account (crs_app)
-- and the database administrator account (crs_admin).

CREATE USER IF NOT EXISTS 'crs_app'@'localhost' IDENTIFIED BY 'CrsApp!2026#Secure';
CREATE USER IF NOT EXISTS 'crs_app'@'127.0.0.1' IDENTIFIED BY 'CrsApp!2026#Secure';

CREATE USER IF NOT EXISTS 'crs_admin'@'localhost' IDENTIFIED BY 'CrsAdmin!2026#Vault';
CREATE USER IF NOT EXISTS 'crs_admin'@'127.0.0.1' IDENTIFIED BY 'CrsAdmin!2026#Vault';

-- Reset existing privileges cleanly before applying least-privilege rules
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'crs_app'@'localhost';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'crs_app'@'127.0.0.1';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'crs_admin'@'localhost';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'crs_admin'@'127.0.0.1';

-- 1. Application Account (crs_app): operational CRUD + append-only audit logs + views + routine execution
GRANT SELECT, INSERT, UPDATE, DELETE ON community_resource_sharing.users TO 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON community_resource_sharing.categories TO 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON community_resource_sharing.items TO 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON community_resource_sharing.borrow_requests TO 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON community_resource_sharing.borrowings TO 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON community_resource_sharing.notifications TO 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON community_resource_sharing.notification_events TO 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';

-- Grant CRUD then explicitly REVOKE UPDATE and DELETE on activity_logs so the audit trail is append-only
GRANT SELECT, INSERT, UPDATE, DELETE ON community_resource_sharing.activity_logs TO 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';
REVOKE UPDATE, DELETE ON community_resource_sharing.activity_logs FROM 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';

-- Read-only access to reporting views
GRANT SELECT ON community_resource_sharing.v_borrowing_records TO 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';
GRANT SELECT ON community_resource_sharing.v_member_information TO 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';
GRANT SELECT ON community_resource_sharing.v_overdue_items TO 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';

-- Execute access for stored procedures and helper function
GRANT EXECUTE ON PROCEDURE community_resource_sharing.sp_approve_borrow_request TO 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE community_resource_sharing.sp_confirm_item_return TO 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';
GRANT EXECUTE ON FUNCTION community_resource_sharing.fn_overdue_days TO 'crs_app'@'localhost', 'crs_app'@'127.0.0.1';

-- 2. Administrative Account (crs_admin): full schema control scoped to community_resource_sharing, without GRANT OPTION
GRANT ALL PRIVILEGES ON community_resource_sharing.* TO 'crs_admin'@'localhost', 'crs_admin'@'127.0.0.1' WITH GRANT OPTION;
REVOKE GRANT OPTION ON community_resource_sharing.* FROM 'crs_admin'@'localhost', 'crs_admin'@'127.0.0.1';

FLUSH PRIVILEGES;
