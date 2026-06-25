<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

// Get monthly price trends for the last 12 months
$monthlyTrends = $pdo->query("
    SELECT
        DATE_FORMAT(survey_date, '%Y-%m') as month_year,
        product,
        AVG(prevailing_price) as avg_price,
        MIN(prevailing_price) as min_price,
        MAX(prevailing_price) as max_price,
        COUNT(*) as data_points
    FROM prices_history
    WHERE survey_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(survey_date, '%Y-%m'), product
    ORDER BY month_year DESC, product
")->fetchAll(PDO::FETCH_ASSOC);

// Group by product for easier display
$productTrends = [];
foreach ($monthlyTrends as $trend) {
    $product = $trend['product'];
    if (!isset($productTrends[$product])) {
        $productTrends[$product] = [];
    }
    $productTrends[$product][] = $trend;
}

$rows = getLatestPerProduct($pdo);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Market Prices | Escalante City</title>

  <!-- Bootstrap -->
  <link href="../assets/css/bootstrap.min.css" rel="stylesheet">

  <!-- DataTables -->
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">

  <!-- Custom CSS -->
  <link href="/price_system_projprice_v4/assets/css/style.css" rel="stylesheet">
</head>

<body class="p-4 bg-light">
  <div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
       <div class="d-flex align-items-center">
         <img src="../assets/img/logo.png" alt="Escalante City Market Logo" style="height: 40px; width: auto; margin-right: 15px;">
         <h2 class="text-success fw-bold">📊 Latest Prevailing Prices</h2>
       </div>
       <div>
         <button class="btn btn-outline-primary btn-sm me-2" onclick="toggleView()">📈 Monthly Trends</button>
         <a href="index.php" class="btn btn-outline-success btn-sm">← Back to Dashboard</a>
       </div>
     </div>

    <!-- Category Dropdown -->
    <div class="mb-3 text-center">
      <select id="categoryFilter" class="form-select w-auto d-inline-block">
        <option value="all">All Categories</option>
        <option value="Rice/Corn">Rice / Corn</option>
        <option value="Meat">Meat</option>
        <option value="Root Crop">Root Crop</option>
        <option value="Vegetable">Vegetable</option>
        <option value="Seafood/Fish">Seafood / Fish</option>
      </select>
    </div>

    <!-- Current Prices Table -->
    <div id="currentPricesView" class="table-responsive">
      <table id="pricesTable" class="table table-striped table-bordered align-middle">
        <thead class="table-success text-center">
          <tr>
            <th>Product</th>
            <th>Category</th>
            <th>Prevailing Price (₱)</th>
            <th>Source</th>
            <th>Survey Date</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <?php
              // Sample: Assign categories manually based on product keywords
              $category = 'Other';
              $p = strtolower($r['product']);
              if (str_contains($p, 'rice') || str_contains($p, 'corn')) $category = 'Rice/Corn';
              elseif (str_contains($p, 'pork') || str_contains($p, 'beef') || str_contains($p, 'chicken')) $category = 'Meat';
              elseif (str_contains($p, 'camote') || str_contains($p, 'cassava') || str_contains($p, 'ube')) $category = 'Root Crop';
              elseif (str_contains($p, 'eggplant') || str_contains($p, 'ampalaya') || str_contains($p, 'okra') || str_contains($p, 'tomato')) $category = 'Vegetable';
              elseif (str_contains($p, 'tilapia') || str_contains($p, 'bangus') || str_contains($p, 'fish') || str_contains($p, 'shrimp')) $category = 'Seafood/Fish';
            ?>
            <tr data-category="<?= htmlspecialchars($category) ?>">
              <td><?= htmlspecialchars($r['product']) ?></td>
              <td><?= htmlspecialchars($category) ?></td>
              <td class="text-end">₱<?= number_format($r['prevailing_price'], 2) ?></td>
              <td><?= htmlspecialchars($r['source']) ?></td>
              <td><?= htmlspecialchars($r['survey_date']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Monthly Trends View -->
    <div id="monthlyTrendsView" class="d-none">
      <div class="row">
        <?php foreach ($productTrends as $product => $trends): ?>
        <div class="col-lg-6 col-xl-4 mb-4">
          <div class="card">
            <div class="card-header bg-info text-white">
              <h6 class="mb-0">📈 <?= htmlspecialchars($product) ?> - Monthly Trends</h6>
            </div>
            <div class="card-body">
              <div class="table-responsive">
                <table class="table table-sm">
                  <thead>
                    <tr>
                      <th>Month</th>
                      <th>Avg Price</th>
                      <th>Range</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach (array_slice($trends, 0, 6) as $trend): ?>
                    <tr>
                      <td><?= date('M Y', strtotime($trend['month_year'] . '-01')) ?></td>
                      <td>₱<?= number_format($trend['avg_price'], 2) ?></td>
                      <td>₱<?= number_format($trend['min_price'], 2) ?> - ₱<?= number_format($trend['max_price'], 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Scripts -->
  <script src="../assets/js/jquery.min.js"></script>
  <script src="../assets/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

  <script>
    let isMonthlyView = false;

    function toggleView() {
      isMonthlyView = !isMonthlyView;
      $('#currentPricesView').toggleClass('d-none');
      $('#monthlyTrendsView').toggleClass('d-none');

      const btn = $('button[onclick="toggleView()"]');
      btn.html(isMonthlyView ? '📊 Current Prices' : '📈 Monthly Trends');
    }

    $(document).ready(function() {
      const table = $('#pricesTable').DataTable({
        order: [[2, 'asc']], // Sort by price initially
        pageLength: 10
      });

      // Category dropdown filter
      $('#categoryFilter').on('change', function() {
        const value = $(this).val();
        if (value === 'all') {
          table.column(1).search('').draw();
        } else {
          table.column(1).search(value).draw();
        }
      });
    });
  </script>
</body>
</html>
