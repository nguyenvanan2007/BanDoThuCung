ALTER TABLE orders
    ADD COLUMN cancellation_rejection_reason VARCHAR(500) NULL AFTER cancellation_reason;
