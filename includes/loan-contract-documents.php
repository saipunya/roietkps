<?php

require_once __DIR__ . '/loan-documents.php';

function loan_contract_can_register(array $actor): bool
{
    return account_is_admin($actor)
        || (role_is_provincial($actor['role_code']) && (int) $actor['province_id'] > 0
            && account_can($actor, 'contracts.create') && account_can($actor, 'contracts.view'));
}

function loan_contract_can_upload(array $actor, array $contract): bool
{
    return loan_contract_can_register($actor)
        && $contract['loan_application_id'] === null && $contract['status'] !== 'cancelled'
        && (account_is_admin($actor) || (int) $actor['province_id'] === (int) $contract['province_id']);
}

function loan_contract_can_edit_terms(array $actor, array $contract): bool
{
    return $contract['loan_application_id'] === null && $contract['signed_at'] === null
        && in_array($contract['status'], ['draft', 'pending_disbursement'], true) && loan_contract_can_register($actor);
}

// The caller locks the contract row and handles database and file rollback together.
function loan_contract_store_documents(PDO $db, array $actor, array $contract, array $uploads, array &$storedFiles): int
{
    if (!loan_contract_can_upload($actor, $contract)) {
        throw new DomainException('คุณไม่มีสิทธิ์แนบไฟล์ในสัญญานี้');
    }
    $contractId = (int) $contract['id'];
    $actorId = (int) $actor['id'];
    $existing = $db->prepare('SELECT id FROM loan_contract_documents WHERE contract_id = ? AND file_hash = ?');
    $insert = $db->prepare('INSERT INTO loan_contract_documents
        (contract_id, original_name, stored_name, mime_type, file_size, file_hash, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $audit = $db->prepare("INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, new_values, ip_hash)
        VALUES (?, 'contract.document.upload', 'loan_contract_document', ?, ?, ?)");
    $count = 0;
    foreach ($uploads as $upload) {
        $existing->execute([$contractId, $upload['file_hash']]);
        if ($existing->fetchColumn()) {
            continue;
        }
        $storedName = loan_document_save_upload($upload);
        $storedFiles[] = $storedName;
        $insert->execute([$contractId, $upload['original_name'], $storedName, $upload['mime_type'], $upload['file_size'], $upload['file_hash'], $actorId]);
        $audit->execute([$actorId, (int) $db->lastInsertId(), json_encode(['contract_id' => $contractId, 'file_hash' => $upload['file_hash']], JSON_THROW_ON_ERROR),
            hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '')]);
        $count++;
    }
    return $count;
}

function loan_contract_document_access_row(PDO $db, array $user, int $documentId): ?array
{
    $isAdmin = account_is_admin($user);
    if (!$isAdmin && !account_can($user, 'contracts.view')) {
        return null;
    }
    $visibility = loan_visibility_scope($user);
    $query = $db->prepare("SELECT d.*, lc.cooperative_id, a.assigned_officer_id, c.province_id
        FROM loan_contract_documents d JOIN loan_contracts lc ON lc.id = d.contract_id
        JOIN cooperatives c ON c.id = lc.cooperative_id LEFT JOIN loan_applications a ON a.id = lc.loan_application_id
        WHERE d.id = ? AND lc.loan_application_id IS NULL AND {$visibility}");
    $query->execute([$documentId]);
    $document = $query->fetch();
    return $document && ($isAdmin || loan_document_user_can_access($db, $user, $document)) ? $document : null;
}
