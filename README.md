# Sharewell — Community Resource Borrowing and Sharing System

A PHP, MySQL, and Bootstrap 5 application for lending and borrowing resources in a school, neighborhood, or barangay community.

## Run in XAMPP

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Import `database/community_resource_sharing.sql` in phpMyAdmin. This creates the `community_resource_sharing` database and its six core tables.
3. Check `config/database.php`. The defaults match a fresh XAMPP install (`127.0.0.1`, user `root`, blank password).
4. Open [http://localhost/community_resource_sharing/](http://localhost/community_resource_sharing/).

## Create the first administrator

Open [http://localhost/community_resource_sharing/setup_admin.php](http://localhost/community_resource_sharing/setup_admin.php) after importing the database. The setup page is available only while the database has no administrator. Create the admin with a unique email and a long password. Once an administrator exists, the setup page locks itself. Remove `setup_admin.php` after setup as an extra precaution.

Public registration always creates a member account; it cannot create administrators.

## Main functions

- Member registration, login, profile updates, and role checks
- Resource listings with image upload, ownership checks, search, category, availability, and location filters
- Unique item codes based on the item name and listing sequence (for example, `SHOVEL-001`)
- Member borrowing requests, owner/admin decisions, due dates, return confirmation, and item availability updates
- In-app notifications and unread counts
- Admin member, item, category, request, active loan, overdue, history, and report pages
- Prepared PDO statements, password hashing, CSRF checks, escaped output, and transaction-based approvals/returns

Uploaded images are stored under `uploads/`. PHP must have PDO MySQL and Fileinfo enabled. Bootstrap and the typefaces load from CDNs.

If you already imported an older version of the database, run `database/migrate_item_codes.sql` once in phpMyAdmin to add the item-code column and backfill existing listings.

## Notes

Overdue status is refreshed from due dates on each application request. Due-soon/overdue notifications are generated once per borrowing record and event. An item may have only one approved borrowing record at a time; pending requests remain in history when another request is approved. Category deletion is blocked by the database while items still use the category.
