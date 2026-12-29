<?php

if (!function_exists('bank_module_id')) {
    function bank_module_id(PDO $pdo): int
    {
        static $id = null;
        if ($id !== null) {
            return $id;
        }
        try {
            $stmt = $pdo->prepare("SELECT id FROM modules WHERE path = 'Bank'");
            $stmt->execute();
            $fetched = $stmt->fetchColumn();
            $id = $fetched === false ? 0 : (int)$fetched;
        } catch (Throwable $e) {
            $id = 0;
        }
        return $id;
    }
}

if (!function_exists('bank_document_entity_exists')) {
    function bank_document_entity_exists(PDO $pdo, string $id): bool
    {
        $bankId = bank_module_id($pdo);
        if ($bankId <= 0) {
            return false;
        }
        $stmt = $pdo->prepare("SELECT id FROM journal_entries WHERE id = ? AND is_deleted = 0 AND module_id = ?");
        $stmt->execute([(int)$id, $bankId]);
        return (bool)$stmt->fetchColumn();
    }
}

if (!function_exists('bank_document_entity_label')) {
    function bank_document_entity_label(PDO $pdo, string $id): string
    {
        $stmt = $pdo->prepare("SELECT description FROM journal_entries WHERE id = ?");
        $stmt->execute([(int)$id]);
        $d = $stmt->fetchColumn();
        return 'Bank Reconciliation #' . $id . (($d !== false && $d !== '') ? ' — ' . $d : '');
    }
}

if (!function_exists('bank_document_entity_options')) {
    function bank_document_entity_options(PDO $pdo, string $search, string $start, string $end, int $limit = 200): array
    {
        $bankId = bank_module_id($pdo);
        if ($bankId <= 0) {
            return [];
        }
        $rows = [];
        $search = trim($search);
        $limit = max(1, min(500, $limit));
        try {
            $where = ['je.is_deleted = 0', 'je.module_id = :bank'];
            $params = [':bank' => $bankId];
            if ($search !== '') {
                $where[] = '(je.description LIKE :s1 OR CAST(je.id AS TEXT) LIKE :s2)';
                $params[':s1'] = '%' . $search . '%';
                $params[':s2'] = '%' . $search . '%';
            }
            if ($start !== '' && $end !== '') {
                $where[] = 'date(je.date) BETWEEN :d1 AND :d2';
                $params[':d1'] = $start;
                $params[':d2'] = $end;
            } elseif ($start !== '') {
                $where[] = 'date(je.date) >= :d1';
                $params[':d1'] = $start;
            } elseif ($end !== '') {
                $where[] = 'date(je.date) <= :d2';
                $params[':d2'] = $end;
            }
            $sql = "SELECT je.id, je.description, je.date
                    FROM journal_entries je
                    WHERE " . implode(' AND ', $where) . "
                    ORDER BY je.date DESC, je.id DESC
                    LIMIT " . $limit;
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $desc = trim((string)$r['description']);
                $rows[] = [
                    'id' => (string)$r['id'],
                    'label' => 'Bank Reconciliation #' . $r['id'] . ($desc !== '' ? ' — ' . $desc : ''),
                    'meta' => (string)$r['date'],
                ];
            }
        } catch (Throwable $e) {
        }
        return $rows;
    }
}