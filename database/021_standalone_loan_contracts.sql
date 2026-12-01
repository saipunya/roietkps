-- Allow provincial staff to register contracts without a loan application.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE loan_contracts MODIFY COLUMN loan_application_id BIGINT UNSIGNED NULL;

CREATE TABLE loan_contract_documents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    contract_id BIGINT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    stored_name VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    mime_type VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL,
    file_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    uploaded_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_contract_document_content (contract_id, file_hash),
    UNIQUE KEY uq_contract_document_name (stored_name),
    CONSTRAINT fk_contract_document_contract FOREIGN KEY (contract_id) REFERENCES loan_contracts (id) ON DELETE CASCADE,
    CONSTRAINT fk_contract_document_uploader FOREIGN KEY (uploaded_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE permissions SET name = 'จัดทำสัญญาเงินกู้' WHERE code = 'contracts.create';
