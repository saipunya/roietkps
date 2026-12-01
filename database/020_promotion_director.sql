-- Add the promotion group director role and allow provincial office staff to request it.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE registration_requests
    MODIFY COLUMN requested_role ENUM('central_officer', 'provincial_officer', 'cooperative_user', 'promotion_director') NOT NULL;

START TRANSACTION;

INSERT INTO roles (code, name, description, data_scope, is_active)
VALUES ('promotion_director', 'ผอ. กลุ่มส่งเสริม', 'ติดตามข้อมูลและผลการดำเนินงานในจังหวัดที่รับผิดชอบ', 'province', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.code IN (
    'dashboard.view', 'cooperatives.view', 'loans.view', 'contracts.view',
    'repayments.view', 'debt.view', 'reports.view', 'notifications.view'
)
WHERE r.code = 'promotion_director';

COMMIT;
