<?php
require 'includes/db.php';

$stmt = $pdo->query('SELECT * FROM suppliers WHERE name LIKE "%ahunin%"');
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    print_r($row);
    echo PHP_EOL;
}
?>
