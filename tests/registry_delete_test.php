<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$dsn = getenv('TEST_DB_DSN');
if (!$dsn || strpos($dsn, 'mysql:') !== 0) {
    throw new RuntimeException('Set TEST_DB_DSN to an imported, disposable MySQL/MariaDB database.');
}
$db = new PDO($dsn, getenv('TEST_DB_USER') ?: 'root', getenv('TEST_DB_PASSWORD') ?: '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
if (strpos((string) $db->query('SELECT DATABASE()')->fetchColumn(), 'roietkps_test_') !== 0) {
    throw new RuntimeException('Refusing to write to a database without the roietkps_test_ prefix.');
}

require_once __DIR__ . '/../includes/accounts.php';
require_once __DIR__ . '/../includes/registry-delete.php';

function registry_delete_check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = bin2hex(random_bytes(5));
$loanStorage = sys_get_temp_dir() . '/roietkps-registry-loans-' . $suffix;
$organizationStorage = sys_get_temp_dir() . '/roietkps-registry-org-' . $suffix;
mkdir($loanStorage, 0700);
mkdir($organizationStorage, 0700);
putenv('LOAN_DOCUMENT_STORAGE_PATH=' . $loanStorage);
putenv('ORGANIZATION_DOCUMENT_STORAGE_PATH=' . $organizationStorage);

$insert = function (string $sql, array $values) use ($db): int {
    $db->prepare($sql)->execute($values);
    return (int) $db->lastInsertId();
};
$count = function (string $sql, array $values) use ($db): int {
    $query = $db->prepare($sql);
    $query->execute($values);
    return (int) $query->fetchColumn();
};

try {
    $provinceId = (int) $db->query("SELECT id FROM provinces WHERE code = '45'")->fetchColumn();
    $code = 'REGISTRY-DELETE-' . $suffix;
    $organization = 'INSERT INTO cooperatives (code, name, province_id) VALUES (?, ?, ?)';
    $organizationId = $insert($organization, [$code, 'หน่วยงานทดสอบลบ', $provinceId]);
    $otherId = $insert($organization, ['REGISTRY-KEEP-' . $suffix, 'หน่วยงานทดสอบคงไว้', $provinceId]);
    $adminId = $insert("INSERT INTO users (username, full_name, password_hash, role_id, data_scope, status, must_change_password)
        SELECT ?, 'ผู้ดูแลทดสอบ', 'fixture', id, 'none', 'active', 0 FROM roles WHERE code = 'system_admin'", ['registry-admin-' . $suffix]);
    $memberSql = "INSERT INTO users (username, full_name, password_hash, role_id, data_scope, province_id, cooperative_id, status, must_change_password)
        SELECT ?, 'สมาชิกทดสอบ', 'fixture', id, 'cooperative', ?, ?, 'active', 0 FROM roles WHERE code = 'cooperative_user'";
    $memberId = $insert($memberSql, ['registry-member-' . $suffix, $provinceId, $organizationId]);
    $historicalMemberId = $insert($memberSql, ['registry-history-' . $suffix, $provinceId, $organizationId]);
    $otherMemberId = $insert($memberSql, ['registry-other-' . $suffix, $provinceId, $otherId]);
    $actor = ['id' => $adminId, 'role_code' => 'system_admin', 'permissions' => ['users.manage', 'cooperatives.manage']];

    $loanSql = "INSERT INTO loan_applications (application_no, cooperative_id, created_by, purpose, requested_amount, proposed_interest_rate, term_months, repayment_due_date, status)
        VALUES (?, ?, ?, 'ทดสอบ', 1000, 3, 12, CURRENT_DATE(), 'approved')";
    $loanId = $insert($loanSql, ['REGISTRY-LOAN-' . $suffix, $organizationId, $memberId]);
    $otherLoanId = $insert($loanSql, ['REGISTRY-OTHER-LOAN-' . $suffix, $otherId, $otherMemberId]);
    $insert("INSERT INTO loan_guarantors (loan_application_id, full_name) VALUES (?, 'ผู้ค้ำทดสอบ')", [$loanId]);
    $contractSql = "INSERT INTO loan_contracts (loan_application_id, cooperative_id, principal_amount, interest_rate, term_months, outstanding_principal, status, created_by)
        VALUES (?, ?, 1000, 3, 12, 1000, 'active', ?)";
    $linkedContractId = $insert($contractSql, [$loanId, $organizationId, $adminId]);
    $directContractId = $insert($contractSql, [null, $organizationId, $adminId]);
    foreach ([$linkedContractId, $directContractId] as $contractId) {
        $scheduleId = $insert('INSERT INTO repayment_schedules (contract_id, installment_no, due_date, principal_due) VALUES (?, 1, CURRENT_DATE(), 100)', [$contractId]);
        $insert('INSERT INTO repayments (contract_id, schedule_id, receipt_no, paid_at, principal_amount, recorded_by) VALUES (?, ?, ?, UTC_TIMESTAMP(), 100, ?)',
            [$contractId, $scheduleId, 'REG-RC-' . $suffix . '-' . $contractId, $adminId]);
        $insert("INSERT INTO contract_follow_ups (contract_id, schedule_id, followed_up_at, channel, outcome, note, created_by)
            VALUES (?, ?, UTC_TIMESTAMP(), 'phone', 'contacted', 'ทดสอบ', ?)", [$contractId, $scheduleId, $adminId]);
    }
    $loanFile = 'loan-' . $suffix . '.pdf';
    $contractFile = 'contract-' . $suffix . '.pdf';
    $organizationFile = 'organization-' . $suffix . '.pdf';
    $insert("INSERT INTO loan_documents (loan_application_id, document_type, title, original_name, stored_name, mime_type, file_size, file_hash, uploaded_by)
        VALUES (?, 'application_form', 'ทดสอบ', 'loan.pdf', ?, 'application/pdf', 4, ?, ?)", [$loanId, $loanFile, hash('sha256', $loanFile), $memberId]);
    $insert("INSERT INTO loan_contract_documents (contract_id, original_name, stored_name, mime_type, file_size, file_hash, uploaded_by)
        VALUES (?, 'contract.pdf', ?, 'application/pdf', 4, ?, ?)", [$directContractId, $contractFile, hash('sha256', $contractFile), $adminId]);
    $documentId = $insert("INSERT INTO organization_documents (cooperative_id, document_type, title, original_name, stored_name, mime_type, file_size, file_hash, uploaded_by)
        VALUES (?, 'registration', 'ทดสอบ', 'organization.pdf', ?, 'application/pdf', 4, ?, ?)", [$organizationId, $organizationFile, hash('sha256', $organizationFile), $memberId]);
    foreach ([$loanStorage . '/' . $loanFile, $loanStorage . '/' . $contractFile, $organizationStorage . '/' . $organizationFile, $loanStorage . '/keep.pdf'] as $path) {
        file_put_contents($path, 'test');
    }
    $insert('INSERT INTO organization_officer_assignments (cooperative_id, officer_user_id, assigned_by, starts_on) VALUES (?, ?, ?, CURRENT_DATE())', [$organizationId, $adminId, $adminId]);
    $insert("INSERT INTO registration_requests (user_id, organization, organization_type, requested_role) VALUES (?, 'หน่วยงานทดสอบ', 'cooperative', 'cooperative_user')", [$memberId]);
    $auditSql = "INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id) VALUES (?, 'fixture', 'loan_application', ?)";
    $localAudit = $insert($auditSql, [$memberId, $loanId]);
    $outsideAudit = $insert($auditSql, [$historicalMemberId, $otherLoanId]);
    foreach (['cooperative' => $organizationId, 'organization_document' => $documentId, 'loan_contract' => $directContractId] as $type => $id) {
        notification_create($db, $adminId, 'fixture', 'ทดสอบ', 'ทดสอบ', 'normal', 'dashboard.php?page=registry', $type . ':' . $suffix, $type, $id);
    }
    notification_create($db, $memberId, 'fixture', 'ทดสอบ', 'ทดสอบ', 'normal', 'dashboard.php?page=registry', 'member:' . $suffix, 'user', $memberId);
    workflow_task_upsert($db, ['task_type' => 'profile_complete', 'entity_type' => 'cooperative', 'entity_id' => $organizationId,
        'cooperative_id' => $organizationId, 'assigned_user_id' => $memberId, 'title' => 'ทดสอบ', 'action_url' => 'dashboard.php?page=registry', 'source_key' => 'registry:' . $suffix]);

    foreach ([[$actor, 'WRONG'], [array_replace($actor, ['role_code' => 'provincial_officer']), $code]] as [$attemptActor, $confirmation]) {
        try {
            registry_delete_organization($db, $attemptActor, $organizationId, $confirmation);
            throw new RuntimeException('An unauthorized or unconfirmed deletion succeeded.');
        } catch (DomainException $exception) {
            registry_delete_check($count('SELECT COUNT(*) FROM cooperatives WHERE id = ?', [$organizationId]) === 1, 'A rejected deletion removed the organization.');
        }
    }

    $crossContract = $insert($contractSql, [$otherLoanId, $organizationId, $adminId]);
    try {
        registry_delete_organization($db, $actor, $organizationId, $code);
        throw new RuntimeException('A contract linked to another organization was deleted.');
    } catch (DomainException $exception) {
        registry_delete_check($count('SELECT COUNT(*) FROM loan_contracts WHERE id = ?', [$directContractId]) === 1 && is_file($loanStorage . '/' . $contractFile), 'Deletion did not roll back related rows and preserve the file.');
        $db->prepare('DELETE FROM loan_contracts WHERE id = ?')->execute([$crossContract]);
    }

    $result = registry_delete_organization($db, $actor, $organizationId, $code);
    registry_delete_check($result['files_failed'] === 0, 'Stored files could not be removed.');
    registry_delete_check(glob($loanStorage . '/*') === [$loanStorage . '/keep.pdf'] && !glob($organizationStorage . '/*'), 'File cleanup used an incorrect scope.');

    foreach (['loan_applications', 'loan_contracts', 'organization_documents', 'organization_officer_assignments', 'workflow_tasks', 'users'] as $table) {
        registry_delete_check($count("SELECT COUNT(*) FROM {$table} WHERE cooperative_id = ?", [$organizationId]) === 0, "{$table} retained linked rows.");
    }
    foreach (['repayment_schedules', 'repayments', 'contract_follow_ups', 'loan_contract_documents'] as $table) {
        registry_delete_check($count("SELECT COUNT(*) FROM {$table} WHERE contract_id IN (?, ?)", [$linkedContractId, $directContractId]) === 0, "{$table} retained linked rows.");
    }
    registry_delete_check($count('SELECT COUNT(*) FROM notifications WHERE user_id IN (?, ?)', [$memberId, $adminId]) === 0, 'A linked notification was retained.');
    registry_delete_check($count('SELECT COUNT(*) FROM registration_requests WHERE user_id = ?', [$memberId]) === 0, 'A linked application for membership was retained.');
    registry_delete_check($count('SELECT COUNT(*) FROM cooperatives WHERE id = ?', [$organizationId]) === 0, 'The organization was not removed.');
    registry_delete_check($count('SELECT COUNT(*) FROM users WHERE id = ?', [$memberId]) === 0, 'The member account was not removed.');
    registry_delete_check($count("SELECT COUNT(*) FROM users WHERE id = ? AND status = 'suspended' AND cooperative_id IS NULL AND data_scope = 'none' AND auth_version = 2", [$historicalMemberId]) === 1, 'An account with outside history was not safely detached.');
    registry_delete_check($count('SELECT COUNT(*) FROM audit_logs WHERE id = ? AND actor_user_id = ?', [$outsideAudit, $historicalMemberId]) === 1, 'Unrelated audit attribution was altered.');
    registry_delete_check($count('SELECT COUNT(*) FROM audit_logs WHERE id = ? AND actor_user_id IS NULL', [$localAudit]) === 1, 'The related audit event was lost.');
    registry_delete_check($count('SELECT COUNT(*) FROM loan_applications WHERE id = ?', [$otherLoanId]) === 1 && $count('SELECT COUNT(*) FROM users WHERE id = ?', [$otherMemberId]) === 1, 'Unrelated organization data was removed.');
    registry_delete_check($count("SELECT COUNT(*) FROM audit_logs WHERE action = 'organization.admin_delete' AND entity_id = ? AND actor_user_id = ?", [$organizationId, $adminId]) === 1, 'The deletion was not audited.');
    echo "PASS: organization cascade, confirmation, rollback, scoped files, member handling and audit.\n";
} finally {
    foreach ([$loanStorage, $organizationStorage] as $directory) {
        foreach (glob($directory . '/*') as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
}
