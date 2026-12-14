# Sharewell — Community Resource Borrowing and Sharing System

A PHP, MySQL, and Bootstrap 5 application for lending and borrowing resources in a school, neighborhood, or barangay community.

## Run in XAMPP

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Import `database/community_resource_sharing.sql` in phpMyAdmin (or run `database/migrate_advanced_db.sql` to upgrade an existing database with `activity_logs`, SQL views, `fn_overdue_days()`, triggers, and stored procedures).
3. Run `database/privileges.sql` to configure least-privilege database roles (`crs_app` and `crs_admin`), or update `config/database.php`.
4. Open [http://localhost/community_resource_sharing/](http://localhost/community_resource_sharing/).

## Main functions

- Member registration, login, profile updates, and role checks
- Resource listings with image upload, ownership checks, search, category, availability, and location filters
- Unique item codes based on the item name and listing sequence (for example, `SHOVEL-001`)
- Stored-procedure-backed borrowing approvals (`sp_approve_borrow_request`) and return confirmations (`sp_confirm_item_return`), automated by triggers on `borrowings`
- SQL views (`v_borrowing_records`, `v_member_information`, `v_overdue_items`) and overdue-day calculation function (`fn_overdue_days`)
- Append-only `activity_logs` audit trail for resident, administrator, and trigger events
- In-app notifications and unread counts
- Admin member, item, category, request, active loan, overdue, history, audit log, report, and downloadable PDF / Excel (`.xlsx`) exports
- Prepared PDO statements, password hashing, CSRF checks, escaped output, least-privilege DB grants, and transaction-based approvals/returns

Uploaded images are stored under `uploads/`. PHP must have PDO MySQL and Fileinfo enabled. Bootstrap and the typefaces load from CDNs.

If you already imported an older version of the database, run `database/migrate_item_codes.sql` once in phpMyAdmin to add the item-code column and backfill existing listings.

## Notes

Overdue status is refreshed from due dates on each application request. Due-soon/overdue notifications are generated once per borrowing record and event. An item may have only one approved borrowing record at a time; pending requests remain in history when another request is approved. Category deletion is blocked by the database while items still use the category.
