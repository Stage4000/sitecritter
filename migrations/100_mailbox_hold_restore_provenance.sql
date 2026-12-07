-- Only newly recorded service holds with known active provenance permit auto-restoration.
-- A legacy suspended mailbox cannot be distinguished from one suspended by its owner.
ALTER TABLE mailboxes
    ADD COLUMN restore_after_service_hold TINYINT(1) NOT NULL DEFAULT 0 AFTER service_hold;
