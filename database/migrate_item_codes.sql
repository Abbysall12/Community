-- Run once for databases created before item codes were added.
ALTER TABLE items ADD COLUMN item_code VARCHAR(48) NULL;
CREATE UNIQUE INDEX uq_items_item_code ON items(item_code);
UPDATE items
SET item_code = CONCAT('ITEM-', LPAD(item_id, 3, '0'))
WHERE item_code IS NULL;
