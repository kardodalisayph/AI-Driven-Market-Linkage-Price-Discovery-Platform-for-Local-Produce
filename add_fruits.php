<?php
include 'includes/db.php';

// Fruits to add with their price ranges (PHP/kg)
$fruits = [
    'Mango' => ['min' => 70, 'max' => 120],
    'Banana' => ['min' => 30, 'max' => 60],
    'Pineapple' => ['min' => 40, 'max' => 80],
    'Apple' => ['min' => 100, 'max' => 150],
    'Orange' => ['min' => 50, 'max' => 90],
    'Calamansi' => ['min' => 20, 'max' => 40],
    'Papaya' => ['min' => 25, 'max' => 50],
    'Watermelon' => ['min' => 15, 'max' => 35]
];

$sources = ['survey', 'psa', 'da'];
$start_date = '2025-08-01';
$end_date = '2025-10-14';

try {
    $stmt = $pdo->prepare("INSERT INTO prices_history (product, category, survey_date, lowest_price, highest_price, prevailing_price, source, note) VALUES (?, 'Fruits', ?, ?, ?, ?, ?, 'Sample fruit price data')");

    foreach ($fruits as $fruit => $range) {
        $current_date = new DateTime($start_date);
        $end = new DateTime($end_date);

        while ($current_date <= $end) {
            $date_str = $current_date->format('Y-m-d');

            // Generate random prices within range
            $lowest = mt_rand($range['min'], $range['max'] - 10);
            $highest = mt_rand($lowest + 5, $range['max']);
            $prevailing = mt_rand($lowest, $highest);

            $source = $sources[array_rand($sources)];

            $stmt->execute([$fruit, $date_str, $lowest, $highest, $prevailing, $source]);

            $current_date->modify('+1 day');
        }
    }

    echo "Fruit data added successfully to prices_history table.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>