<?php
require_once __DIR__ . '/includes/db.php';
header('Content-Type: application/json');

// Chart 1: Average Prevailing Price per Product (Top 10 by recent activity)
$chart1 = $pdo->query("
  SELECT ph.product, AVG(ph.prevailing_price) AS avg_price
  FROM prices_history ph
  INNER JOIN (
    SELECT product, MAX(survey_date) as latest_date
    FROM prices_history
    GROUP BY product
  ) latest ON ph.product = latest.product AND ph.survey_date = latest.latest_date
  GROUP BY ph.product
  ORDER BY avg_price DESC
  LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

// Chart 2: Price Trend (most volatile product in last 6 months)
$productForTrend = $pdo->query("
  SELECT product
  FROM prices_history
  WHERE survey_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
  GROUP BY product
  HAVING COUNT(*) >= 3
  ORDER BY STDDEV(prevailing_price) DESC
  LIMIT 1
")->fetchColumn();

$chart2 = [];
if ($productForTrend) {
  $stmt = $pdo->prepare("
    SELECT DATE_FORMAT(survey_date, '%Y-%m-%d') as date, prevailing_price as price
    FROM prices_history
    WHERE product = ? AND survey_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    ORDER BY survey_date ASC
  ");
  $stmt->execute([$productForTrend]);
  $chart2 = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Chart 3: Average Price Trend (last 6 months by month)
$chart3 = $pdo->query("
  SELECT
    DATE_FORMAT(survey_date, '%Y-%m') as date,
    AVG(prevailing_price) as price
  FROM prices_history
  WHERE survey_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    AND prevailing_price > 0
  GROUP BY DATE_FORMAT(survey_date, '%Y-%m')
  ORDER BY date ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Chart 4: Category-wise Average Prices (current)
$chart4 = $pdo->query("
  SELECT
    COALESCE(ph.category, 'Uncategorized') as category,
    AVG(ph.prevailing_price) as avg_price
  FROM prices_history ph
  INNER JOIN (
    SELECT product, MAX(survey_date) as latest_date
    FROM prices_history
    GROUP BY product
  ) latest ON ph.product = latest.product AND ph.survey_date = latest.latest_date
  WHERE ph.prevailing_price > 0
  GROUP BY ph.category
  ORDER BY avg_price DESC
")->fetchAll(PDO::FETCH_ASSOC);

echo json_encode([
  'chart1' => $chart1,
  'chart2' => $chart2,
  'chart3' => $chart3,
  'chart4' => $chart4
]);
