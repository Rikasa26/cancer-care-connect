<?php
// includes/stats_helper.php
require_once __DIR__ . '/../config/database.php';

function getRecentUsers($pdo, $limit = 5) {
    try {
        $stmt = $pdo->prepare("SELECT id, name, email, created_at FROM users ORDER BY created_at DESC LIMIT ?");
        $stmt->bindValue(1, (int)$limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (\PDOException $e) {
        return [];
    }
}
