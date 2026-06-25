<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/weka_ai.php';

// Initialize Weka AI model
$wekaAI = new WekaAI($pdo);
$modelMetrics = $wekaAI->getModelMetrics();

// Get price trends with advanced analytics
$priceTrends = $pdo->query("
    SELECT
        ph.product,
        ph.prevailing_price,
        ph.survey_date,
        ph.source,
        LAG(ph.prevailing_price) OVER (PARTITION BY ph.product ORDER BY ph.survey_date) as prev_price,
        AVG(ph.prevailing_price) OVER (PARTITION BY ph.product ORDER BY ph.survey_date ROWS BETWEEN 6 PRECEDING AND CURRENT ROW) as moving_avg_7d,
        STDDEV(ph.prevailing_price) OVER (PARTITION BY ph.product ORDER BY ph.survey_date ROWS BETWEEN 29 PRECEDING AND CURRENT ROW) as volatility_30d
    FROM prices_history ph
    WHERE ph.survey_date >= DATE_SUB(CURDATE(), INTERVAL 180 DAY)
    ORDER BY ph.product, ph.survey_date DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Calculate trend analysis
$trendAnalysis = [];
foreach ($priceTrends as $trend) {
    $product = $trend['product'];
    if (!isset($trendAnalysis[$product])) {
        $trendAnalysis[$product] = [
            'data_points' => 0,
            'current_price' => 0,
            'price_change_7d' => 0,
            'price_change_30d' => 0,
            'volatility' => 0,
            'trend_direction' => 'stable',
            'momentum' => 0,
            'support_level' => 0,
            'resistance_level' => 0,
            'prediction' => 'stable'
        ];
    }

    $trendAnalysis[$product]['data_points']++;
    $trendAnalysis[$product]['current_price'] = $trend['prevailing_price'];
    $trendAnalysis[$product]['volatility'] = $trend['volatility_30d'] ?: 0;
}

// Calculate price changes and trends
foreach ($trendAnalysis as $product => &$analysis) {
    $productData = array_filter($priceTrends, function($t) use ($product) {
        return $t['product'] === $product;
    });

    if (count($productData) >= 7) {
        $recent7 = array_slice(array_values($productData), 0, 7);
        $weekAgo = end($recent7);
        $today = $recent7[0];

        if ($weekAgo && $weekAgo['prevailing_price']) {
            $analysis['price_change_7d'] = (($today['prevailing_price'] - $weekAgo['prevailing_price']) / $weekAgo['prevailing_price']) * 100;
        }
    }

    if (count($productData) >= 30) {
        $recent30 = array_slice(array_values($productData), 0, 30);
        $monthAgo = end($recent30);
        $today = $recent30[0];

        if ($monthAgo && $monthAgo['prevailing_price']) {
            $analysis['price_change_30d'] = (($today['prevailing_price'] - $monthAgo['prevailing_price']) / $monthAgo['prevailing_price']) * 100;
        }
    }

    // Get AI-powered trend analysis
    $historicalPricesForAI = array_column(array_filter($priceTrends, function($t) use ($product) {
        return $t['product'] === $product;
    }), 'prevailing_price');

    $aiTrendAnalysis = $wekaAI->predictTrendDirection($product, $historicalPricesForAI);

    // Use AI predictions but keep fallback logic for edge cases
    $change7d = $analysis['price_change_7d'];
    $change30d = $analysis['price_change_30d'];

    // AI-enhanced trend determination
    if ($aiTrendAnalysis['confidence'] > 0.7) {
        // High confidence AI prediction
        $analysis['trend_direction'] = $aiTrendAnalysis['trend_direction'];
        $analysis['prediction'] = $aiTrendAnalysis['prediction'];
    } else {
        // Fallback to rule-based analysis
        if ($change7d > 2 && $change30d > 5) {
            $analysis['trend_direction'] = 'strongly_up';
            $analysis['prediction'] = 'continue_up';
        } elseif ($change7d > 1 && $change30d > 2) {
            $analysis['trend_direction'] = 'up';
            $analysis['prediction'] = 'up';
        } elseif ($change7d < -2 && $change30d < -5) {
            $analysis['trend_direction'] = 'strongly_down';
            $analysis['prediction'] = 'continue_down';
        } elseif ($change7d < -1 && $change30d < -2) {
            $analysis['trend_direction'] = 'down';
            $analysis['prediction'] = 'down';
        } else {
            $analysis['trend_direction'] = 'sideways';
            $analysis['prediction'] = 'stable';
        }
    }

    // AI-enhanced momentum calculation
    $analysis['momentum'] = $change7d - ($change30d / 4);
    $analysis['ai_confidence'] = $aiTrendAnalysis['confidence'];
}

// Get categories for filtering
$categories = $pdo->query("SELECT DISTINCT category FROM supplier_categories ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);

// Get market insights
$marketInsights = [
    'total_products' => count($trendAnalysis),
    'trending_up' => count(array_filter($trendAnalysis, fn($t) => $t['trend_direction'] === 'up' || $t['trend_direction'] === 'strongly_up')),
    'trending_down' => count(array_filter($trendAnalysis, fn($t) => $t['trend_direction'] === 'down' || $t['trend_direction'] === 'strongly_down')),
    'volatile_products' => count(array_filter($trendAnalysis, fn($t) => $t['volatility'] > 10)),
    'avg_volatility' => count($trendAnalysis) > 0 ? array_sum(array_column($trendAnalysis, 'volatility')) / count($trendAnalysis) : 0
];

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>📈 AI Market Trends | Escalante City</title>
    <link href="assets/css/style.css" rel="stylesheet">
    <link href="assets/css/bootstrap.min.css" rel="stylesheet">
    <script src="assets/js/chart.js"></script>
    <style>
        .trend-up { color: #28a745; font-weight: bold; }
        .trend-down { color: #dc3545; font-weight: bold; }
        .trend-stable { color: #ffc107; font-weight: bold; }
        .trend-strong-up { color: #20c997; font-weight: bold; }
        .trend-strong-down { color: #e83e8c; font-weight: bold; }
        .insight-card {
            transition: transform 0.2s;
            border: none;
            border-radius: 10px;
        }
        .insight-card:hover { transform: translateY(-2px); }
        .sparkline {
            width: 100px;
            height: 30px;
        }
    </style>
</head>
<body class="p-4 bg-light">

<header class="header-brand text-center mb-4">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-2 text-center">
                <button class="btn btn-outline-light btn-sm" id="sidebarToggle" title="Toggle Menu">☰ Menu</button>
            </div>
            <div class="col-lg-8">
                <h1>📈 AI Market Trend Analysis</h1>
                <p>Advanced analytics and predictive insights for agricultural prices</p>
                <div class="ai-badge">AI Model: <?= $modelMetrics['model_type'] ?> | Accuracy: <?= $modelMetrics['accuracy'] ?>%</div>
            </div>
            <div class="col-lg-2 text-center">
                <i class="fas fa-chart-line fa-3x opacity-50"></i>
            </div>
        </div>
    </div>
</header>

<!-- Sliding Sidebar -->
<div class="sidebar" id="sidebar">
  <div class="sidebar-header">
    <h5>Navigation Menu</h5>
  </div>
  <div class="sidebar-content">
    <a href="index.php" class="sidebar-link">
      <span class="lang-en">📊 Supplier Table</span>
      <span class="lang-hil d-none">📊 Lista sa Suppliers</span>
    </a>
    <a href="index.php" class="sidebar-link">
      <span class="lang-en">📈 Market Charts</span>
      <span class="lang-hil d-none">📈 Charts sa Market</span>
    </a>
    <a href="recommendations.php" class="sidebar-link">
      <span class="lang-en">🏆 AI Recommendations</span>
      <span class="lang-hil d-none">🏆 AI nga Rekomendasyon</span>
    </a>
    <a href="forecast.php" class="sidebar-link">
      <span class="lang-en">🤖 Linear</span>
      <span class="lang-hil d-none">🤖 Pagtuki sa Presyo</span>
    </a>
    <a href="#" class="sidebar-link active" onclick="return false;">
      <span class="lang-en">📈 Trend Analysis</span>
      <span class="lang-hil d-none">📈 Analysis sa Trend</span>
    </a>

    <hr class="sidebar-divider">

    <div class="sidebar-login">
      <h6 class="sidebar-login-title">Login Options</h6>
      <a href="public/log-ins/dashboardfarm.php?role=farmer" class="sidebar-link">
        👩‍🌾 Farmer Login
      </a>
      <a href="public/log-ins/dashboardfarm.php?role=retailer" class="sidebar-link">
        🏬 Retailer Login
      </a>
      <a href="public/admin/login.php" class="sidebar-link">
        ⚙️ Admin Login
      </a>
    </div>
  </div>
</div>

<!-- Sidebar Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="text-success">🔍 Trend Intelligence</h3>
    </div>

    <!-- Market Overview Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card insight-card bg-success text-white">
                <div class="card-body text-center">
                    <h5>📊 Total Products</h5>
                    <h2 class="mb-0"><?= $marketInsights['total_products'] ?></h2>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card insight-card bg-primary text-white">
                <div class="card-body text-center">
                    <h5>📈 Trending Up</h5>
                    <h2 class="mb-0"><?= $marketInsights['trending_up'] ?></h2>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card insight-card bg-danger text-white">
                <div class="card-body text-center">
                    <h5>📉 Trending Down</h5>
                    <h2 class="mb-0"><?= $marketInsights['trending_down'] ?></h2>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card insight-card bg-warning text-white">
                <div class="card-body text-center">
                    <h5>⚡ Volatile</h5>
                    <h2 class="mb-0"><?= $marketInsights['volatile_products'] ?></h2>
                </div>
            </div>
        </div>
    </div>

    <!-- Trend Analysis Table -->
    <div class="card mb-4">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0">📊 Detailed Trend Analysis</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table id="trendsTable" class="table table-striped table-hover">
                    <thead class="table-success">
                        <tr>
                            <th>Product</th>
                            <th>Category</th>
                            <th>Current Price</th>
                            <th>7-Day Change</th>
                            <th>30-Day Change</th>
                            <th>Volatility</th>
                            <th>Trend Direction</th>
                            <th>Momentum</th>
                            <th>AI Prediction</th>
                            <th>Confidence</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($trendAnalysis as $product => $analysis):
                            $trendClass = match($analysis['trend_direction']) {
                                'strongly_up' => 'trend-strong-up',
                                'up' => 'trend-up',
                                'strongly_down' => 'trend-strong-down',
                                'down' => 'trend-down',
                                default => 'trend-stable'
                            };

                            $trendIcon = match($analysis['trend_direction']) {
                                'strongly_up' => '🚀',
                                'up' => '📈',
                                'strongly_down' => '💥',
                                'down' => '📉',
                                default => '➡️'
                            };

                            $predictionIcon = match($analysis['prediction']) {
                                'continue_up' => '🔥',
                                'up' => '📊',
                                'continue_down' => '❄️',
                                'down' => '📉',
                                default => '⚖️'
                            };

                            // Get AI-powered trend prediction
                            $historicalPricesForAI = array_column(array_filter($priceTrends, function($t) use ($product) {
                                return $t['product'] === $product;
                            }), 'prevailing_price');

                            $aiTrendPrediction = $wekaAI->predictTrendDirection($product, $historicalPricesForAI);
                            $confidence = intval($aiTrendPrediction['confidence'] * 100);
                        ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($product) ?></strong></td>
                            <td>
                                <?php
                                // Get category for this product - first use name-based categorization, then fallback to database if 'Other'
                                $productCategory = '';
                                $productLower = strtolower($product);

                                // Fruits - expanded list
                                if (strpos($productLower, 'banana') !== false || strpos($productLower, 'mango') !== false ||
                                    strpos($productLower, 'pineapple') !== false || strpos($productLower, 'calamansi') !== false ||
                                    strpos($productLower, 'orange') !== false || strpos($productLower, 'apple') !== false ||
                                    strpos($productLower, 'grapes') !== false || strpos($productLower, 'watermelon') !== false ||
                                    strpos($productLower, 'papaya') !== false || strpos($productLower, 'avocado') !== false ||
                                    strpos($productLower, 'fruit') !== false) {
                                    $productCategory = 'Fruits';
                                }
                                // Seafood/Fish - expanded list (checked before Vegetables to prioritize seafood)
                                elseif (strpos($productLower, 'fish') !== false || strpos($productLower, 'tilapia') !== false ||
                                        strpos($productLower, 'bangus') !== false || strpos($productLower, 'alumihan') !== false ||
                                        strpos($productLower, 'shrimp') !== false || strpos($productLower, 'crab') !== false ||
                                        strpos($productLower, 'shell') !== false || strpos($productLower, 'seafood') !== false ||
                                        strpos($productLower, 'galunggong') !== false || strpos($productLower, 'sapsap') !== false ||
                                        strpos($productLower, 'tamban') !== false || strpos($productLower, 'tuyo') !== false) {
                                    $productCategory = 'Seafood/Fish';
                                }
                                // Vegetables - expanded list
                                elseif (strpos($productLower, 'eggplant') !== false || strpos($productLower, 'tomato') !== false ||
                                        strpos($productLower, 'onion') !== false || strpos($productLower, 'garlic') !== false ||
                                        strpos($productLower, 'potato') !== false || strpos($productLower, 'carrot') !== false ||
                                        strpos($productLower, 'cabbage') !== false || strpos($productLower, 'lettuce') !== false ||
                                        strpos($productLower, 'broccoli') !== false || strpos($productLower, 'spinach') !== false ||
                                        strpos($productLower, 'pepper') !== false || strpos($productLower, 'cucumber') !== false ||
                                        strpos($productLower, 'squash') !== false || strpos($productLower, 'okra') !== false ||
                                        strpos($productLower, 'bitter gourd') !== false || strpos($productLower, 'malunggay') !== false ||
                                        strpos($productLower, 'kangkong') !== false || strpos($productLower, 'cauliflower') !== false ||
                                        strpos($productLower, 'celery') !== false || strpos($productLower, 'radish') !== false ||
                                        strpos($productLower, 'beet') !== false || strpos($productLower, 'turnip') !== false ||
                                        strpos($productLower, 'parsnip') !== false || strpos($productLower, 'rutabaga') !== false ||
                                        strpos($productLower, 'kohlrabi') !== false || strpos($productLower, 'fennel') !== false ||
                                        strpos($productLower, 'artichoke') !== false || strpos($productLower, 'asparagus') !== false ||
                                        strpos($productLower, 'green bean') !== false || strpos($productLower, 'pea') !== false ||
                                        strpos($productLower, 'zucchini') !== false || strpos($productLower, 'vegetable') !== false ||
                                        strpos($productLower, 'pechay') !== false || strpos($productLower, 'mungbean') !== false ||
                                        strpos($productLower, 'mung bean') !== false || strpos($productLower, 'sitao') !== false) {
                                    $productCategory = 'Vegetables';
                                }
                                // Rice - expanded to include different rice types
                                elseif (strpos($productLower, 'rice') !== false || strpos($productLower, 'milled') !== false ||
                                        strpos($productLower, 'regular milled') !== false || strpos($productLower, 'well milled') !== false ||
                                        strpos($productLower, 'premium') !== false || strpos($productLower, 'white tag') !== false ||
                                        strpos($productLower, 'yellow tag') !== false || strpos($productLower, 'special') !== false ||
                                        strpos($productLower, 'blue tag') !== false) {
                                    $productCategory = 'Rice';
                                }
                                // Meat
                                elseif (strpos($productLower, 'chicken') !== false || strpos($productLower, 'pork') !== false ||
                                        strpos($productLower, 'beef') !== false || strpos($productLower, 'meat') !== false ||
                                        strpos($productLower, 'lamb') !== false || strpos($productLower, 'goat') !== false) {
                                    $productCategory = 'Meat';
                                }
                                // Cereals/Grains
                                elseif (strpos($productLower, 'corn') !== false || strpos($productLower, 'grain') !== false ||
                                        strpos($productLower, 'cereal') !== false || strpos($productLower, 'wheat') !== false ||
                                        strpos($productLower, 'oats') !== false || strpos($productLower, 'barley') !== false) {
                                    $productCategory = 'Cereals/Grains';
                                }
                                // Other
                                else {
                                    $productCategory = 'Other';
                                }

                                // If name-based categorization resulted in 'Other', try database
                                if ($productCategory === 'Other') {
                                    $stmt = $pdo->prepare("
                                        SELECT sc.category
                                        FROM suppliers s
                                        LEFT JOIN supplier_categories sc ON s.id = sc.supplier_id
                                        WHERE s.id IN (
                                            SELECT sp.supplier_id FROM supplier_products sp WHERE sp.product = ?
                                        )
                                        LIMIT 1
                                    ");
                                    $stmt->execute([$product]);
                                    $productData = $stmt->fetch(PDO::FETCH_ASSOC);
                                    $productCategory = $productData['category'] ?? 'Other';
                                }
                                ?>
                                <span class="badge bg-light text-dark"><?= htmlspecialchars($productCategory) ?></span>
                            </td>
                            <td>₱<?= number_format($analysis['current_price'], 2) ?></td>
                            <td class="<?= $analysis['price_change_7d'] >= 0 ? 'trend-up' : 'trend-down' ?>">
                                <?= $analysis['price_change_7d'] >= 0 ? '+' : '' ?><?= number_format($analysis['price_change_7d'], 1) ?>%
                            </td>
                            <td class="<?= $analysis['price_change_30d'] >= 0 ? 'trend-up' : 'trend-down' ?>">
                                <?= $analysis['price_change_30d'] >= 0 ? '+' : '' ?><?= number_format($analysis['price_change_30d'], 1) ?>%
                            </td>
                            <td>
                                <span class="<?= $analysis['volatility'] > 15 ? 'trend-down' : ($analysis['volatility'] > 8 ? 'trend-stable' : 'trend-up') ?>">
                                    <?= number_format($analysis['volatility'], 1) ?>₱
                                </span>
                            </td>
                            <td class="<?= $trendClass ?>">
                                <?= $trendIcon ?> <?= ucfirst(str_replace('_', ' ', $analysis['trend_direction'])) ?>
                            </td>
                            <td class="<?= $analysis['momentum'] >= 0 ? 'trend-up' : 'trend-down' ?>">
                                <?= $analysis['momentum'] >= 0 ? '+' : '' ?><?= number_format($analysis['momentum'], 1) ?>
                            </td>
                            <td>
                                <?= $predictionIcon ?> <?= ucfirst($analysis['prediction']) ?>
                            </td>
                            <td>
                                <div class="progress" style="width: 60px;">
                                    <div class="progress-bar bg-success" style="width: <?= $confidence ?>%"></div>
                                </div>
                                <small class="text-muted"><?= $confidence ?>%</small>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>


    <!-- Trend Visualization -->
    <div class="row">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h6 class="mb-0">📊 Trend Distribution</h6>
                </div>
                <div class="card-body">
                    <canvas id="trendChart" style="max-height: 300px;"></canvas>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-warning text-white">
                    <h6 class="mb-0">⚡ Volatility Analysis</h6>
                </div>
                <div class="card-body">
                    <canvas id="volatilityChart" style="max-height: 300px;"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- AI Insights Panel -->
    <div class="card mt-4">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0">🤖 AI Market Insights</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <h6>🎯 Key Observations</h6>
                    <ul class="list-unstyled">
                        <li>• <?= $marketInsights['trending_up'] ?> products showing upward trends</li>
                        <li>• <?= $marketInsights['trending_down'] ?> products in decline</li>
                        <li>• Average market volatility: <?= number_format($marketInsights['avg_volatility'], 1) ?>₱</li>
                        <li>• <?= $marketInsights['volatile_products'] ?> products classified as highly volatile</li>
                    </ul>
                </div>
                <div class="col-md-6">
                    <h6>💡 Trading Recommendations</h6>
                    <ul class="list-unstyled">
                        <?php
                        $upTrends = array_filter($trendAnalysis, fn($t) => in_array($t['trend_direction'], ['up', 'strongly_up']));
                        $downTrends = array_filter($trendAnalysis, fn($t) => in_array($t['trend_direction'], ['down', 'strongly_down']));

                        if ($upTrends) {
                            $topUp = array_key_first($upTrends);
                            echo "<li>• Consider buying: <strong>$topUp</strong> (strong uptrend)</li>";
                        }
                        if ($downTrends) {
                            $topDown = array_key_first($downTrends);
                            echo "<li>• Wait for bottom: <strong>$topDown</strong> (downtrend)</li>";
                        }
                        ?>
                        <li>• Monitor volatile products for opportunities</li>
                        <li>• Check weather impact for agricultural products</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="assets/js/jquery.min.js"></script>
<script src="assets/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<script>
// Sidebar toggle functionality
$('#sidebarToggle').on('click', function(){
    $('#sidebar').toggleClass('open');
    $('#sidebarOverlay').toggleClass('show');
});

$('#sidebarOverlay').on('click', function(){
    $('#sidebar').removeClass('open');
    $('#sidebarOverlay').removeClass('show');
});

// Initialize DataTable
$(document).ready(function() {
    $('#trendsTable').DataTable({
        order: [[7, 'desc']], // Sort by AI Prediction confidence
        pageLength: 10,
        columnDefs: [
            { orderable: false, targets: [8] } // Confidence column not sortable
        ],
        initComplete: function() {
            // Replace default search with custom controls
            var tableWrapper = $('#trendsTable_wrapper');
            var defaultSearch = tableWrapper.find('.dataTables_filter input');

            // Hide default search
            tableWrapper.find('.dataTables_filter').hide();

            // Create custom search controls in the filter area
            var searchControls = `
                <div class="d-flex gap-2 align-items-center">
                    <input type="search" class="form-control form-control-sm" placeholder="Search products..." id="productSearch" aria-controls="trendsTable" style="width: 200px;">
                    <select class="form-select form-select-sm" id="categoryFilter" style="width: 150px;">
                        <option value="">All Categories</option>
                        <?php
                        // Get unique categories from the table data
                        $uniqueCategories = [];
                        foreach ($trendAnalysis as $product => $analysis) {
                            // Extract category from the product categorization logic
                            $productCategory = '';
                            $productLower = strtolower($product);

                            // Fruits - expanded list
                            if (strpos($productLower, 'banana') !== false || strpos($productLower, 'mango') !== false ||
                                strpos($productLower, 'pineapple') !== false || strpos($productLower, 'calamansi') !== false ||
                                strpos($productLower, 'orange') !== false || strpos($productLower, 'apple') !== false ||
                                strpos($productLower, 'grapes') !== false || strpos($productLower, 'watermelon') !== false ||
                                strpos($productLower, 'papaya') !== false || strpos($productLower, 'avocado') !== false ||
                                strpos($productLower, 'fruit') !== false) {
                                $productCategory = 'Fruits';
                            }
                            // Seafood/Fish - expanded list (checked before Vegetables to prioritize seafood)
                            elseif (strpos($productLower, 'fish') !== false || strpos($productLower, 'tilapia') !== false ||
                                    strpos($productLower, 'bangus') !== false || strpos($productLower, 'alumihan') !== false ||
                                    strpos($productLower, 'shrimp') !== false || strpos($productLower, 'crab') !== false ||
                                    strpos($productLower, 'shell') !== false || strpos($productLower, 'seafood') !== false ||
                                    strpos($productLower, 'galunggong') !== false || strpos($productLower, 'sapsap') !== false ||
                                    strpos($productLower, 'tamban') !== false || strpos($productLower, 'tuyo') !== false) {
                                $productCategory = 'Seafood/Fish';
                            }
                            // Vegetables - expanded list
                            elseif (strpos($productLower, 'eggplant') !== false || strpos($productLower, 'tomato') !== false ||
                                    strpos($productLower, 'onion') !== false || strpos($productLower, 'garlic') !== false ||
                                    strpos($productLower, 'potato') !== false || strpos($productLower, 'carrot') !== false ||
                                    strpos($productLower, 'cabbage') !== false || strpos($productLower, 'lettuce') !== false ||
                                    strpos($productLower, 'broccoli') !== false || strpos($productLower, 'spinach') !== false ||
                                    strpos($productLower, 'pepper') !== false || strpos($productLower, 'cucumber') !== false ||
                                    strpos($productLower, 'squash') !== false || strpos($productLower, 'okra') !== false ||
                                    strpos($productLower, 'bitter gourd') !== false || strpos($productLower, 'malunggay') !== false ||
                                    strpos($productLower, 'kangkong') !== false || strpos($productLower, 'cauliflower') !== false ||
                                    strpos($productLower, 'celery') !== false || strpos($productLower, 'radish') !== false ||
                                    strpos($productLower, 'beet') !== false || strpos($productLower, 'turnip') !== false ||
                                    strpos($productLower, 'parsnip') !== false || strpos($productLower, 'rutabaga') !== false ||
                                    strpos($productLower, 'kohlrabi') !== false || strpos($productLower, 'fennel') !== false ||
                                    strpos($productLower, 'artichoke') !== false || strpos($productLower, 'asparagus') !== false ||
                                    strpos($productLower, 'green bean') !== false || strpos($productLower, 'pea') !== false ||
                                    strpos($productLower, 'zucchini') !== false || strpos($productLower, 'vegetable') !== false ||
                                    strpos($productLower, 'pechay') !== false || strpos($productLower, 'mungbean') !== false ||
                                    strpos($productLower, 'mung bean') !== false || strpos($productLower, 'sitao') !== false) {
                                $productCategory = 'Vegetables';
                            }
                            // Rice - expanded to include different rice types
                            elseif (strpos($productLower, 'rice') !== false || strpos($productLower, 'milled') !== false ||
                                    strpos($productLower, 'regular milled') !== false || strpos($productLower, 'well milled') !== false ||
                                    strpos($productLower, 'premium') !== false || strpos($productLower, 'white tag') !== false ||
                                    strpos($productLower, 'yellow tag') !== false || strpos($productLower, 'special') !== false ||
                                    strpos($productLower, 'blue tag') !== false) {
                                $productCategory = 'Rice';
                            }
                            // Meat
                            elseif (strpos($productLower, 'chicken') !== false || strpos($productLower, 'pork') !== false ||
                                    strpos($productLower, 'beef') !== false || strpos($productLower, 'meat') !== false ||
                                    strpos($productLower, 'lamb') !== false || strpos($productLower, 'goat') !== false) {
                                $productCategory = 'Meat';
                            }
                            // Cereals/Grains
                            elseif (strpos($productLower, 'corn') !== false || strpos($productLower, 'grain') !== false ||
                                    strpos($productLower, 'cereal') !== false || strpos($productLower, 'wheat') !== false ||
                                    strpos($productLower, 'oats') !== false || strpos($productLower, 'barley') !== false) {
                                $productCategory = 'Cereals/Grains';
                            }
                            // Other
                            else {
                                $productCategory = 'Other';
                            }

                            if (!in_array($productCategory, $uniqueCategories)) {
                                $uniqueCategories[] = $productCategory;
                            }
                        }
                        sort($uniqueCategories);
                        foreach ($uniqueCategories as $category) {
                            echo "<option value=\"$category\">$category</option>";
                        }
                        ?>
                    </select>
                </div>
            `;

            tableWrapper.find('.dataTables_filter').after(searchControls);

            // Product search functionality
            $('#productSearch').on('keyup', function() {
                $('#trendsTable').DataTable().column(0).search(this.value).draw();
            });

            // Category filter functionality
            $('#categoryFilter').on('change', function() {
                $('#trendsTable').DataTable().column(1).search(this.value).draw();
            });
        }
    });


});


// Trend Distribution Chart
const trendData = <?= json_encode(array_count_values(array_column($trendAnalysis ?: [], 'trend_direction'))) ?>;

const trendCtx = document.getElementById('trendChart').getContext('2d');
new Chart(trendCtx, {
    type: 'doughnut',
    data: {
        labels: Object.keys(trendData).map(t => t.replace('_', ' ').toUpperCase()),
        datasets: [{
            data: Object.values(trendData),
            backgroundColor: ['#28a745', '#dc3545', '#ffc107', '#e83e8c', '#20c997'],
            borderWidth: 2
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { position: 'bottom' },
            tooltip: {
                callbacks: {
                    label: function(context) {
                        const total = context.dataset.data.reduce((a, b) => a + b, 0);
                        const percentage = ((context.parsed / total) * 100).toFixed(1);
                        return context.label + ': ' + percentage + '%';
                    }
                }
            }
        }
    }
});

// Volatility Chart
const volatilityData = <?= json_encode(array_map(function($product, $data) {
    return ['product' => $product, 'volatility' => $data['volatility']];
}, array_keys($trendAnalysis ?: []), $trendAnalysis ?: [])) ?>;

const volCtx = document.getElementById('volatilityChart').getContext('2d');
new Chart(volCtx, {
    type: 'bar',
    data: {
        labels: volatilityData.map(d => d.product),
        datasets: [{
            label: 'Price Volatility (₱)',
            data: volatilityData.map(d => d.volatility),
            backgroundColor: volatilityData.map(d => d.volatility > 15 ? '#dc3545' : d.volatility > 8 ? '#ffc107' : '#28a745'),
            borderWidth: 1
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label: function(context) {
                        const level = context.parsed.y > 15 ? 'High' : context.parsed.y > 8 ? 'Medium' : 'Low';
                        return `Volatility: ₱${context.parsed.y.toFixed(1)} (${level})`;
                    }
                }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                title: { display: true, text: 'Volatility (₱)' }
            }
        }
    }
});
</script>

</body>
</html>