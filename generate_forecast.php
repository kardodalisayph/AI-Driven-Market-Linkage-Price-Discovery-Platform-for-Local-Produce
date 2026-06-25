<?php
require_once __DIR__ . '/includes/db.php';

// M5P Model prediction function based on Weka trained model
function predictPrice($product, $month, $year = 2025) {
    // M5P Model equations from Weka results
    // Correlation coefficient: 0.998, MAE: 1.4009, RMSE: 2.1068

    if ($product === 'Tilapia') {
        // LM2 for Tilapia
        $price = 13.6364 * 1 +  // Eggplant,Tomato,Tilapia
                 3.5065 * 1 +   // Tomato,Tilapia
                 42.5649 * 1 +  // Tilapia
                 3.7216 * $month +
                 60.4058;
    } else {
        // LM1 for Rice, Eggplant, Tomato
        $isGroup1 = in_array($product, ['Eggplant', 'Tomato', 'Tilapia']) ? 1 : 0;
        $isGroup2 = in_array($product, ['Tomato', 'Tilapia']) ? 1 : 0;
        $isTilapia = ($product === 'Tilapia') ? 1 : 0;

        $price = 20 * $isGroup1 +
                 5.1429 * $isGroup2 +
                 26.0119 * $isTilapia +
                 2.7604 * $month +
                 36.3869;
    }

    return round($price, 2);
}

// Get all products from prices_history that have data
$productsQuery = $pdo->query("SELECT DISTINCT product FROM prices_history WHERE prevailing_price > 0 ORDER BY product");
$products = $productsQuery->fetchAll(PDO::FETCH_COLUMN);
$predictions = [];

for ($month = 8; $month <= 12; $month++) {
    foreach ($products as $product) {
        $predictedPrice = predictPrice($product, $month);
        $forecastDate = sprintf('2025-%02d-01', $month);

        $predictions[] = [
            'product' => $product,
            'forecast_date' => $forecastDate,
            'predicted_price' => $predictedPrice
        ];
    }
}

// Clear existing forecasts and insert new ones
try {
    $pdo->beginTransaction();

    // Clear old forecasts
    $pdo->exec("DELETE FROM forecast");

    // Insert new predictions
    $stmt = $pdo->prepare("INSERT INTO forecast (product_name, forecast_date, predicted_price, source) VALUES (?, ?, ?, 'weka')");
    foreach ($predictions as $pred) {
        $stmt->execute([$pred['product'], $pred['forecast_date'], $pred['predicted_price']]);
    }

    $pdo->commit();
    echo "✅ Forecast updated successfully! Generated " . count($predictions) . " predictions.\n";

    // Display sample predictions
    echo "\n📊 Sample Predictions (August 2025):\n";
    foreach ($products as $product) {
        $price = predictPrice($product, 8);
        echo "$product: ₱$price\n";
    }

} catch (Exception $e) {
    $pdo->rollBack();
    echo "❌ Error updating forecast: " . $e->getMessage() . "\n";
}
?>