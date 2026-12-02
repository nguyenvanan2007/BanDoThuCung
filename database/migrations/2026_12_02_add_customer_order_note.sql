ALTER TABLE orders
    ADD COLUMN customer_note VARCHAR(1000) NULL AFTER shipping_address;
