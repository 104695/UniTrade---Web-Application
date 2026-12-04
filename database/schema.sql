-- Select a database in phpMyAdmin before importing this file.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(254) NOT NULL UNIQUE,
    matric_no VARCHAR(20) NULL UNIQUE,
    phone_number VARCHAR(20) NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(10) NOT NULL DEFAULT 'STUDENT',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (role IN ('STUDENT', 'ADMIN')),
    CHECK (TRIM(full_name) <> ''),
    CHECK (role = 'ADMIN' OR (
        matric_no IS NOT NULL AND TRIM(matric_no) <> '' AND
        phone_number IS NOT NULL AND TRIM(phone_number) <> ''
    ))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS listings (
    listing_id INT AUTO_INCREMENT PRIMARY KEY,
    seller_id INT NOT NULL,
    category ENUM('Book', 'Electronics', 'Clothing', 'Furniture', 'Others') NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    shipping_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    delivery_options ENUM('MEETUP', 'SHIPPING', 'BOTH') NOT NULL DEFAULT 'BOTH',
    item_condition VARCHAR(20) NOT NULL,
    photo_path VARCHAR(255) NOT NULL,
    approval_status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    rejection_reason VARCHAR(255) NULL,
    withdrawn_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX (seller_id, created_at, listing_id),
    INDEX (reviewed_by),
    INDEX (approval_status, withdrawn_at, created_at, listing_id),
    INDEX (category, approval_status, withdrawn_at, price, listing_id),
    FOREIGN KEY (seller_id) REFERENCES users(user_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    FOREIGN KEY (reviewed_by) REFERENCES users(user_id),
    CHECK (TRIM(title) <> '' AND TRIM(description) <> '' AND TRIM(photo_path) <> ''),
    CHECK (price > 0 AND shipping_fee >= 0),
    CHECK (item_condition IN ('NEW', 'LIKE_NEW', 'GOOD', 'FAIR')),
    CHECK (
        (approval_status = 'PENDING' AND reviewed_by IS NULL AND reviewed_at IS NULL AND rejection_reason IS NULL)
        OR (approval_status = 'APPROVED' AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL AND rejection_reason IS NULL)
        OR (approval_status = 'REJECTED' AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL
            AND rejection_reason IS NOT NULL AND TRIM(rejection_reason) <> '')
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS cart (
    cart_id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    listing_id INT NOT NULL,
    added_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (student_id, listing_id),
    FOREIGN KEY (student_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE RESTRICT,
    FOREIGN KEY (listing_id) REFERENCES listings(listing_id) ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS orders (
    order_id INT AUTO_INCREMENT PRIMARY KEY,
    listing_id INT NOT NULL,
    buyer_id INT NOT NULL,
    delivery_method ENUM('MEETUP', 'SHIPPING') NOT NULL,
    agreed_price DECIMAL(10,2) NOT NULL,
    shipping_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    recipient_name VARCHAR(100) NULL,
    recipient_phone VARCHAR(20) NULL,
    shipping_address TEXT NULL,
    order_status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    shipped_at DATETIME NULL,
    completed_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    INDEX (listing_id, order_status),
    INDEX (buyer_id, created_at, order_id),
    FOREIGN KEY (listing_id) REFERENCES listings(listing_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    FOREIGN KEY (buyer_id) REFERENCES users(user_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CHECK (agreed_price > 0 AND shipping_fee >= 0),
    CHECK (
        (delivery_method = 'MEETUP' AND shipping_fee = 0.00
            AND recipient_name IS NULL AND recipient_phone IS NULL AND shipping_address IS NULL)
        OR (delivery_method = 'SHIPPING'
            AND recipient_name IS NOT NULL AND TRIM(recipient_name) <> ''
            AND recipient_phone IS NOT NULL AND TRIM(recipient_phone) <> ''
            AND shipping_address IS NOT NULL AND TRIM(shipping_address) <> '')
    ),
    CHECK (
        (order_status = 'PENDING' AND shipped_at IS NULL AND completed_at IS NULL AND cancelled_at IS NULL)
        OR (order_status = 'SHIPPED' AND delivery_method = 'SHIPPING'
            AND shipped_at IS NOT NULL AND completed_at IS NULL AND cancelled_at IS NULL)
        OR (order_status = 'COMPLETED' AND completed_at IS NOT NULL AND cancelled_at IS NULL
            AND ((delivery_method = 'SHIPPING' AND shipped_at IS NOT NULL)
                OR (delivery_method = 'MEETUP' AND shipped_at IS NULL)))
        OR (order_status = 'CANCELLED' AND shipped_at IS NULL AND completed_at IS NULL AND cancelled_at IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS payments (
    payment_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL UNIQUE,
    payment_method VARCHAR(20) NULL,
    payment_status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processed_at DATETIME NULL,
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CHECK (
        (payment_status = 'PENDING' AND (payment_method IS NULL OR payment_method = 'CASH')
            AND processed_at IS NULL)
        OR (payment_status = 'PAID' AND payment_method IS NOT NULL
            AND payment_method IN ('CASH', 'MOCK_CARD', 'MOCK_BANK') AND processed_at IS NOT NULL)
        OR (payment_status = 'FAILED' AND payment_method IS NOT NULL
            AND payment_method IN ('MOCK_CARD', 'MOCK_BANK') AND processed_at IS NOT NULL)
        OR (payment_status = 'CANCELLED' AND (payment_method IS NULL OR payment_method = 'CASH')
            AND processed_at IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Import into the database already used by UniTrade.
CREATE TABLE IF NOT EXISTS archived_listing_reviews (
    archived_review_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    listing_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    seller_name VARCHAR(100) NOT NULL,
    reviewer_name VARCHAR(100) NULL,
    approval_status VARCHAR(20) NOT NULL,
    reviewed_at DATETIME NOT NULL,
    rejection_reason VARCHAR(255) NULL
) 	ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- The current review stays on the listing until its decision fields change.
CREATE TRIGGER IF NOT EXISTS archive_listing_review_on_update
AFTER UPDATE ON listings FOR EACH ROW
INSERT INTO archived_listing_reviews (
    listing_id, title, seller_name, reviewer_name, approval_status, reviewed_at, rejection_reason
)
SELECT OLD.listing_id, OLD.title, seller.full_name, reviewer.full_name,
       OLD.approval_status, OLD.reviewed_at, OLD.rejection_reason
FROM users AS seller
LEFT JOIN users AS reviewer ON reviewer.user_id = OLD.reviewed_by
WHERE seller.user_id = OLD.seller_id
  AND OLD.approval_status IN ('APPROVED', 'REJECTED')
  AND OLD.reviewed_at IS NOT NULL
  AND NOT (
      OLD.approval_status <=> NEW.approval_status
      AND OLD.reviewed_by <=> NEW.reviewed_by
      AND OLD.reviewed_at <=> NEW.reviewed_at
      AND OLD.rejection_reason <=> NEW.rejection_reason
  );

CREATE TRIGGER IF NOT EXISTS archive_listing_review_on_delete
AFTER DELETE ON listings FOR EACH ROW
INSERT INTO archived_listing_reviews (
    listing_id, title, seller_name, reviewer_name, approval_status, reviewed_at, rejection_reason
)
SELECT OLD.listing_id, OLD.title, seller.full_name, reviewer.full_name,
       OLD.approval_status, OLD.reviewed_at, OLD.rejection_reason
FROM users AS seller
LEFT JOIN users AS reviewer ON reviewer.user_id = OLD.reviewed_by
WHERE seller.user_id = OLD.seller_id
  AND OLD.approval_status IN ('APPROVED', 'REJECTED')
  AND OLD.reviewed_at IS NOT NULL;

CREATE OR REPLACE VIEW listing_review_history AS
    SELECT NULL AS archived_review_id, l.listing_id, l.title, seller.full_name AS seller_name,
           reviewer.full_name AS reviewer_name, l.approval_status, l.reviewed_at, l.rejection_reason
    FROM listings AS l
    JOIN users AS seller ON seller.user_id = l.seller_id
    LEFT JOIN users AS reviewer ON reviewer.user_id = l.reviewed_by
    WHERE l.approval_status IN ('APPROVED', 'REJECTED') AND l.reviewed_at IS NOT NULL
    UNION ALL
    SELECT archived_review_id, listing_id, title, seller_name, reviewer_name,
           approval_status, reviewed_at, rejection_reason
    FROM archived_listing_reviews;

CREATE TABLE IF NOT EXISTS admin_listing_removals (
    listing_id INT NOT NULL PRIMARY KEY,
    removed_by INT NULL,
    removed_at DATETIME NOT NULL,
    removal_reason VARCHAR(255) NOT NULL,
    FOREIGN KEY (listing_id) REFERENCES listings(listing_id) ON DELETE RESTRICT,
    FOREIGN KEY (removed_by) REFERENCES users(user_id) ON DELETE SET NULL
) 	ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
