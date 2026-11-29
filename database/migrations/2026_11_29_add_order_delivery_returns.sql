ALTER TABLE orders
    MODIFY COLUMN status ENUM(
        'pending', 'confirmed', 'shipping', 'delivered',
        'completed', 'returning', 'returned', 'cancelled'
    ) NOT NULL DEFAULT 'pending',
    ADD COLUMN completed_at DATETIME NULL AFTER updated_at,
    ADD KEY idx_orders_completed_at_status (completed_at, status);

ALTER TABLE order_status_history
    MODIFY COLUMN status ENUM(
        'pending', 'confirmed', 'shipping', 'delivered',
        'completed', 'returning', 'returned', 'cancelled'
    ) NOT NULL;

INSERT INTO order_status_history (order_id, status, changed_by_user_id)
SELECT id, 'delivered', NULL FROM orders WHERE status = 'completed';

UPDATE orders
SET status = 'delivered', completed_at = NULL
WHERE status = 'completed';

ALTER TABLE inventory_movements
    MODIFY COLUMN movement_type ENUM(
        'restock', 'adjustment', 'order', 'cancellation', 'return'
    ) NOT NULL;

CREATE TABLE IF NOT EXISTS order_return_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    requested_by_user_id BIGINT UNSIGNED NOT NULL,
    reason VARCHAR(500) NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    status ENUM('pending', 'approved', 'rejected', 'received') NOT NULL DEFAULT 'pending',
    rejection_reason VARCHAR(500) NULL,
    reviewed_by_user_id BIGINT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    received_by_user_id BIGINT UNSIGNED NULL,
    received_at DATETIME NULL,
    received_note VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_return_requests_order_status (order_id, status),
    KEY idx_return_requests_status_created (status, created_at),
    CONSTRAINT fk_return_requests_order
        FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
    CONSTRAINT fk_return_requests_requester
        FOREIGN KEY (requested_by_user_id) REFERENCES users (id),
    CONSTRAINT fk_return_requests_reviewer
        FOREIGN KEY (reviewed_by_user_id) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_return_requests_receiver
        FOREIGN KEY (received_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
