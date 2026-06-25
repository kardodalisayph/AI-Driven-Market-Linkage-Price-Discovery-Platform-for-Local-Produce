<?php
require 'includes/db.php';

$stmt = $pdo->query('SELECT name, COUNT(*) as count FROM suppliers GROUP BY name HAVING count > 1');
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo $row['name'] . ': ' . $row['count'] . PHP_EOL;
}
?>
