-- A delegated customer workspace does not represent a customer login.
ALTER TABLE customer_support_grants
    MODIFY COLUMN customer_user_id BIGINT UNSIGNED NULL;
