<?php
require 'includes/db.php';

$stmt = $pdo->query('SELECT id, name FROM suppliers ORDER BY name');
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "All suppliers:\n";
foreach($rows as $row) {
    echo "ID: {$row['id']}, Name: {$row['name']}\n";
}
?>
