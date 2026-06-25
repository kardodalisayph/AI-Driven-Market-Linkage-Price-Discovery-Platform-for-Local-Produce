<?php
require 'includes/db.php';

$stmt = $pdo->query('SELECT * FROM suppliers');
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo $row['name'] . PHP_EOL;
}
?>
