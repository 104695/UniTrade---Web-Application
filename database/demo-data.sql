-- Local demonstration only. Import after selecting the same database as schema.sql.
SET NAMES utf8mb4;
START TRANSACTION;

INSERT INTO users (full_name, email, matric_no, phone_number, password_hash, role)
VALUES
    ('Demo Student', 'student@example.test', 'DEMO001', '0100000000', '$2y$12$SjlFUHfnx2FJgWPCsuTHpuulvlNYMS8ZU/dgb/8BoYsOWJU4JILtG', 'STUDENT'),
    ('Demo Seller', 'seller@example.test', 'DEMO002', '0100000001', '$2y$12$SjlFUHfnx2FJgWPCsuTHpuulvlNYMS8ZU/dgb/8BoYsOWJU4JILtG', 'STUDENT'),
    ('Demo Admin', 'admin@example.test', NULL, NULL, '$2y$12$ai/Awqy8mL1qNlsZ1/Zh8uUU/c1R88gmwYbG4o8CEulHhAICDtAza', 'ADMIN')
ON DUPLICATE KEY UPDATE user_id = user_id;

SET @seller = (SELECT user_id FROM users WHERE email = 'seller@example.test' AND role = 'STUDENT');
SET @reviewer = (SELECT user_id FROM users WHERE email = 'admin@example.test' AND role = 'ADMIN');

INSERT INTO listings (seller_id, category, title, description, price, shipping_fee, item_condition,
                      photo_path, approval_status, reviewed_by, reviewed_at)
SELECT @seller, seed.category, seed.title, 'Sample item for the UniTrade local demo.',
       seed.price, seed.shipping_fee, 'GOOD', seed.photo_path, 'APPROVED', @reviewer, CURRENT_TIMESTAMP
FROM (
    SELECT 'Book' AS category, 'Demo Web Programming Textbook' AS title,
           25.00 AS price, 5.00 AS shipping_fee, 'uploads/sample1.png' AS photo_path
    UNION ALL SELECT 'Electronics', 'Demo Desk Fan', 45.00, 10.00, 'uploads/sample2.png'
    UNION ALL SELECT 'Others', 'Demo Rice Cooker', 25.00, 8.00, 'uploads/sample3.png'
    UNION ALL SELECT 'Furniture', 'Demo Study Table', 60.00, 0.00, 'uploads/sample4.png'
    UNION ALL SELECT 'Clothing', 'Demo Campus Hoodie', 30.00, 6.00, 'uploads/sample5.png'
) AS seed
LEFT JOIN listings AS existing ON existing.seller_id = @seller AND existing.photo_path = seed.photo_path
WHERE @seller IS NOT NULL AND @reviewer IS NOT NULL AND existing.listing_id IS NULL;

COMMIT;
