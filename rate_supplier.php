<?php
require_once __DIR__ . '/includes/db.php';

// Check if user has already rated this supplier
$userIP = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$supplierId = intval($_POST['supplier_id'] ?? 0);

if (!$supplierId) {
    echo json_encode(['success' => false, 'message' => 'Invalid supplier ID']);
    exit;
}

// Check if already rated (removed user_ip check since column doesn't exist)
$stmt = $pdo->prepare("SELECT id FROM supplier_ratings WHERE supplier_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)");
$stmt->execute([$supplierId]);
$existing = $stmt->fetch();

if ($existing) {
    echo json_encode(['success' => false, 'message' => 'You have already rated this supplier']);
    exit;
}

$rating = floatval($_POST['rating'] ?? 0);
if ($rating < 1 || $rating > 5) {
    echo json_encode(['success' => false, 'message' => 'Invalid rating']);
    exit;
}

// Save the rating
$stmt = $pdo->prepare("INSERT INTO supplier_ratings (supplier_id, rating, created_at) VALUES (?, ?, NOW())");
$stmt->execute([$supplierId, $rating]);

// Update supplier average rating
$stmt = $pdo->prepare("UPDATE suppliers SET rating = (SELECT AVG(rating) FROM supplier_ratings WHERE supplier_id = suppliers.id) WHERE id = ?");
$stmt->execute([$supplierId]);

echo json_encode([
    'success' => true,
    'message' => '⭐ Thank you! Your rating has been recorded successfully.',
    'rating' => $rating,
    'supplier_id' => $supplierId
]);
