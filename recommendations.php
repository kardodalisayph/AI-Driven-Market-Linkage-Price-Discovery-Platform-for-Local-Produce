<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

// ===============================
// 🧠 Fetch Top Recommended Suppliers
// ===============================
$topSuppliers = $pdo->query("
    SELECT
        MAX(sub.id) as id,
        sub.name,
        MAX(sub.contact) as contact,
        MAX(sub.rating) as rating,
        SUM(sub.total_ratings) AS total_ratings,
        AVG(sub.avg_rating) AS avg_rating,
        GROUP_CONCAT(DISTINCT sub.categories ORDER BY sub.categories SEPARATOR ', ') AS categories,
        GROUP_CONCAT(DISTINCT CONCAT(sub.product, ':₱', FORMAT(sub.price, 2)) ORDER BY sub.product SEPARATOR ', ') AS products,
        AVG(COALESCE(sub.avg_rating, sub.rating)) AS effective_rating
    FROM (
        SELECT
            s.id,
            s.name,
            s.contact,
            s.rating,
            COUNT(DISTINCT sr.id) AS total_ratings,
            AVG(sr.rating) AS avg_rating,
            GROUP_CONCAT(DISTINCT sc.category ORDER BY sc.category SEPARATOR ', ') AS categories,
            sp.product,
            sp.price
        FROM suppliers s
        LEFT JOIN supplier_ratings sr ON s.id = sr.supplier_id
        LEFT JOIN supplier_categories sc ON s.id = sc.supplier_id
        LEFT JOIN supplier_products sp ON s.id = sp.supplier_id
        GROUP BY s.id, sp.product, sp.price
    ) as sub
    GROUP BY sub.name
    ORDER BY AVG(COALESCE(sub.avg_rating, sub.rating)) DESC, MAX(sub.rating) DESC, SUM(sub.total_ratings) DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

// ===============================
// 🧹 Remove Duplicates by Name (normalize casing/spaces)
// ===============================
$uniqueSuppliers = [];
foreach ($topSuppliers as $supplier) {
    $nameKey = strtolower(trim($supplier['name']));
    if (!isset($uniqueSuppliers[$nameKey])) {
        $uniqueSuppliers[$nameKey] = $supplier;
    }
    // Always keep the first occurrence (already sorted by recommendation score)
}
$topSuppliers = array_values($uniqueSuppliers);

// Calculate recommendation scores with A+ grading system
foreach ($topSuppliers as &$supplier) {
    $rating = $supplier['effective_rating'] ?: $supplier['rating'] ?: 0; // Use effective rating first
    $totalRatings = $supplier['total_ratings'] ?: 0;

    // Enhanced recommendation algorithm with proper rating priority
    $ratingScore = min($rating * 25, 125); // 0-125 points (increased weight for rating)
    $popularityScore = min($totalRatings * 5, 50); // 0-50 points (increased weight for reviews)
    $availabilityScore = 20; // Fixed availability score
    $freshnessScore = 12.5; // Fixed freshness score

    $supplier['recommendation_score'] = $ratingScore + $popularityScore + $availabilityScore + $freshnessScore;

    // A+ grading system (adjusted for new scoring)
    if ($supplier['recommendation_score'] >= 160) {
        $supplier['grade'] = 'A+';
        $supplier['grade_color'] = 'success';
        $supplier['grade_description'] = 'Exceptional - Top Recommended';
    } elseif ($supplier['recommendation_score'] >= 140) {
        $supplier['grade'] = 'A';
        $supplier['grade_color'] = 'primary';
        $supplier['grade_description'] = 'Excellent - Highly Recommended';
    } elseif ($supplier['recommendation_score'] >= 120) {
        $supplier['grade'] = 'B+';
        $supplier['grade_color'] = 'info';
        $supplier['grade_description'] = 'Very Good - Recommended';
    } elseif ($supplier['recommendation_score'] >= 100) {
        $supplier['grade'] = 'B';
        $supplier['grade_color'] = 'warning';
        $supplier['grade_description'] = 'Good - Consider';
    } else {
        $supplier['grade'] = 'C';
        $supplier['grade_color'] = 'secondary';
        $supplier['grade_description'] = 'Average - Monitor';
    }
}

// Sort by recommendation score
usort($topSuppliers, function($a, $b) {
    return $b['recommendation_score'] <=> $a['recommendation_score'];
});
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Escalante City Market Prices</title>

  <!-- CSS -->
  <link href="assets/css/style.css?v=<?= time() ?>" rel="stylesheet">
  <link href="assets/css/bootstrap.min.css?v=<?= time() ?>" rel="stylesheet">
  <link href="assets/css/dataTables.bootstrap5.min.css?v=<?= time() ?>" rel="stylesheet">
  <style>
    .view-section { transition: opacity 0.4s ease, transform 0.4s ease; }
    .view-section.d-none { opacity: 0; transform: translateY(10px); }

    /* Chart grid */
    .chart-slide {
      display: flex; gap: 1rem;
      flex-wrap: wrap;
      justify-content: center; align-items: center;
    }
    .chart-container {
      flex: 1 1 45%; max-width: 45%;
      background: white;
      border-radius: 10px;
      padding: 10px;
      box-shadow: 0 2px 6px rgba(0,0,0,0.1);
    }
    @media (max-width: 768px) {
      .chart-container {
        flex: 1 1 100%; max-width: 100%;
      }
    }
    .chart-container canvas {
      width: 100%;
      height: 230px !important;
    }

    /* Chart navigation */
    .chart-nav { text-align: center; margin-top: 10px; }
    .chart-nav button { margin: 0 5px; }

    .fade-in { animation: fadeIn 0.5s ease-in-out; }
    @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }

    /* Sticky footer fix */
    html, body { height: 100%; margin: 0; display: flex; flex-direction: column; }
    main { flex: 1; }
    footer.footer {
      margin-top: auto;
      padding: 1rem;
      text-align: center;
      color: #6b7a8f;
      font-size: 0.9rem;
      background: #f8fafc;
      border-top: 1px solid #e1e5eb;
      display: flex; justify-content: center; align-items: center;
      flex-direction: column;
      position: sticky; bottom: 0; width: 100%;
    }

    /* Fix for Safari: user-select */
    .star, .rating-tooltip {
      user-select: none;
      -webkit-user-select: none;
    }

    /* Mobile optimizations */
    @media (max-width: 768px) {
      .header-brand img {
        height: 40px !important;
      }
      .header-brand .fas.fa-3x {
        font-size: 2rem !important;
      }
      .header-brand h1 {
        font-size: 1.5rem;
      }
      .header-brand p {
        font-size: 0.9rem;
      }
      .tab-buttons .btn {
        font-size: 0.8rem;
        padding: 0.25rem 0.5rem;
      }
      .supplier-card .btn, #suppliersTable .btn {
        font-size: 0.75rem;
        padding: 0.2rem 0.4rem;
      }
      .view-section .btn {
        font-size: 0.8rem;
        padding: 0.25rem 0.5rem;
      }
    }

    /* Star rating visual */
    .star-rating {
      position: relative;
      display: inline-block;
    }
    .star {
      font-size: 1.3rem;
      color: #ccc;
      cursor: pointer;
      display: inline-block;
      background: linear-gradient(90deg, #ffcc00 var(--fill), #ccc var(--fill));
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      transition: transform 0.15s ease;
    }
    .star:hover { transform: scale(1.2); cursor: pointer; }
    .rating-tooltip {
      font-size: 0.8rem;
      color: #333;
      margin-top: 2px;
      display: block;
    }
  </style>
  <script src="assets/js/chart.js?v=<?= time() ?>"></script>
</head>

<header class="header-brand text-center">
  <div class="container">
    <div class="row align-items-center">
      <div class="col-lg-2 text-center">
        <button class="btn btn-outline-light btn-sm" id="sidebarToggle" title="Toggle Menu">☰ Menu</button>
      </div>
      <div class="col-lg-8">
        <h1>🏆 AI-Recommended Suppliers</h1>
        <p>Top-rated suppliers selected by our intelligent recommendation system</p>
      </div>
      <div class="col-lg-2 text-center">
        <i class="fas fa-seedling fa-3x opacity-50"></i>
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
    <a href="#" class="sidebar-link active" onclick="return false;">
      <span class="lang-en">🏆 AI Recommendations</span>
      <span class="lang-hil d-none">🏆 AI nga Rekomendasyon</span>
    </a>
    <a href="forecast.php" class="sidebar-link">
      <span class="lang-en">🤖 Linear</span>
      <span class="lang-hil d-none">🤖 Pagtuki sa Presyo</span>
    </a>
    <a href="trends.php" class="sidebar-link">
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

<main class="container mt-4">
  <div id="alertBox" class="alert fade show text-center d-none" role="alert"></div>

  <!-- Language Toggle -->
  <div class="d-flex justify-content-end mb-2">
    <div class="btn-group btn-group-sm" role="group">
      <button type="button" class="btn btn-outline-primary active" id="langEn">English</button>
      <button type="button" class="btn btn-outline-primary" id="langHil">Hiligaynon</button>
    </div>
  </div>


  <!-- Supplier Recommendations -->
  <div id="recommendationsView" class="view-section fade-in">
    <div class="d-flex justify-content-between align-items-center mb-4">
      <h3 class="text-success">
        <span class="lang-en">⭐ Supplier Recommendations</span>
        <span class="lang-hil d-none">⭐ Rekomendasyon sa Suppliers</span>
      </h3>
      <div>
        <button class="btn btn-primary me-2" onclick="toggleView()">🔄 Switch View</button>
        <button class="btn btn-info" onclick="toggleComparisonView()">📊 Price Comparison</button>
      </div>
    </div>

    <div class="small text-muted mb-3">
      <strong>Legend:</strong><br>
      <span class="text-primary">Blue</span> - SRP<br>
      <span class="text-success">Green</span> - Cheaper than market price<br>
      <span class="text-danger">Red</span> - Overpricing
    </div>

    <!-- Filter Controls -->
    <div class="card mb-4">
      <div class="card-body">
        <div class="row g-3">
          <div class="col-md-4">
            <select id="categoryFilter" class="form-select">
              <option value="">All Categories</option>
              <?php
              $allCategories = [];
              foreach ($topSuppliers as $supplier) {
                if (!empty($supplier['categories'])) {
                  $cats = explode(', ', $supplier['categories']);
                  $allCategories = array_merge($allCategories, $cats);
                }
              }
              $allCategories = array_unique($allCategories);
              sort($allCategories);
              foreach ($allCategories as $cat): ?>
              <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <select id="sortBy" class="form-select">
              <option value="score">Sort by AI Score</option>
              <option value="rating">Sort by Rating</option>
              <option value="name">Sort by Name (A-Z)</option>
            </select>
          </div>
          <div class="col-md-4">
            <input type="text" id="searchSupplier" class="form-control" placeholder="🔍 Search suppliers...">
          </div>
        </div>
      </div>
    </div>

    <!-- Card View (Default) -->
    <div id="cardView" class="row g-4">
      <?php foreach ($topSuppliers as $supplier): ?>
        <div class="col-lg-6 col-xl-4 supplier-container" data-category="<?= htmlspecialchars($supplier['categories'] ?? '') ?>" data-name="<?= htmlspecialchars($supplier['name']) ?>" data-rating="<?= $supplier['effective_rating'] ?>" data-score="<?= $supplier['recommendation_score'] ?? 0 ?>">
          <div class="card supplier-card h-100 position-relative">
            <div class="recommendation-badge">
              <span class="badge bg-<?= $supplier['grade_color'] ?> fw-bold">Grade <?= $supplier['grade'] ?> - <?= $supplier['grade_description'] ?></span>
            </div>
            <div class="card-body d-flex flex-column">
              <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                  <h5 class="card-title mb-1"><?= htmlspecialchars($supplier['name']) ?></h5>
                  <p class="text-muted mb-2"><?= htmlspecialchars($supplier['categories'] ?? '') ?></p>
                </div>
                <div class="score-ring score-high">
                  <?= round($supplier['recommendation_score'] ?? 0) ?> points
                </div>
              </div>

              <div class="mb-3">
                <h6 class="text-success mb-2">📦 <?= htmlspecialchars($supplier['products'] ?? '') ?></h6>
                <div class="d-flex justify-content-center align-items-center mb-2">
                  <span class="badge bg-primary">Available</span>
                </div>
                <?php
                // Get market prices for comparison
                $productPrices = [];
                if (!empty($supplier['products'])) {
                    $productList = explode(', ', $supplier['products']);
                    foreach ($productList as $productPrice) {
                        if (strpos($productPrice, ':₱') !== false) {
                            list($product, $priceStr) = explode(':₱', $productPrice);
                            $supplierPrice = floatval($priceStr);
                            // Get market price from prices_history
                            $stmt = $pdo->prepare("SELECT AVG(prevailing_price) as market_price FROM prices_history WHERE product = ? ORDER BY survey_date DESC LIMIT 1");
                            $stmt->execute([$product]);
                            $marketData = $stmt->fetch(PDO::FETCH_ASSOC);
                            $marketPrice = $marketData['market_price'] ?: 0;
                            $productPrices[$product] = ['supplier' => $supplierPrice, 'market' => $marketPrice];
                        }
                    }
                }
                ?>
                <?php if (!empty($productPrices)): ?>
                <div class="small text-muted">
                  <strong>💰 Price Comparison:</strong><br>
                  <?php foreach ($productPrices as $prod => $prices): ?>
                    <?php
                    $supplierPrice = $prices['supplier'];
                    $marketPrice = $prices['market'];

                    $comparisonText = '';
                    $comparisonClass = 'text-muted';
                    if ($marketPrice > 0) {
                        if ($supplierPrice < $marketPrice) {
                            $comparisonText = 'Cheaper than market price';
                            $comparisonClass = 'text-success';
                        } elseif ($supplierPrice > $marketPrice) {
                            $comparisonText = 'Overpriced';
                            $comparisonClass = 'text-danger';
                        } else {
                            $comparisonText = 'At market price';
                            $comparisonClass = 'text-info';
                        }
                    } else {
                        $comparisonText = 'No market data';
                        $comparisonClass = 'text-secondary';
                    }
                    ?>
                    <?= htmlspecialchars($prod) ?>: SRP <span class="text-primary">₱<?= number_format($marketPrice, 2) ?></span> | Supplier <span class="text-primary">₱<?= number_format($supplierPrice, 2) ?></span> - <span class="<?= $comparisonClass ?>"><?= $comparisonText ?></span><br>
                  <?php endforeach; ?>
                </div>
                <?php endif; ?>
              </div>

              <div class="mb-3">
                <div class="d-flex justify-content-between align-items-center">
                  <div class="rating-stars">
                    <?php for ($i = 1; $i <= 5; $i++): ?>
                      <span class="<?= $i <= round($supplier['effective_rating']) ? 'text-warning' : 'text-muted' ?>">★</span>
                    <?php endfor; ?>
                  </div>
                  <small class="text-muted">(<?= $supplier['total_ratings'] ?> reviews)</small>
                </div>
                <div class="mt-1">
                  <small class="text-muted">Rating: <?= number_format($supplier['effective_rating'], 1) ?>/5</small>
                </div>
              </div>

              <div class="mt-auto">
                <small class="text-muted">📞 <?= htmlspecialchars($supplier['contact']) ?></small>
                <div class="mt-2 d-flex gap-2">
                  <a href="message_supplier.php?supplier_id=<?= $supplier['id'] ?>" class="btn btn-sm btn-outline-success">
                    <i class="fas fa-comments me-1"></i>Message
                  </a>
                </div>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- Table View (Hidden by default) -->
    <div id="tableView" class="d-none">
      <div class="card">
        <div class="card-header bg-success text-white">
          <h5 class="mb-0">📊 Supplier Rankings</h5>
        </div>
        <div class="card-body">
          <div class="table-responsive">
            <table id="suppliersTable" class="table table-striped table-bordered">
              <thead class="table-success">
                <tr>
                  <th>Rank</th>
                  <th>Supplier</th>
                  <th>Product</th>
                  <th>Price</th>
                  <th>Rating</th>
                  <th>AI Score</th>
                  <th>Contact</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($topSuppliers as $index => $supplier):
                  $rank = $index + 1;
                  $rating = $supplier['effective_rating'] ?: $supplier['rating'] ?: 0; // Use effective rating
                ?>
                <tr data-category="<?= htmlspecialchars($supplier['categories'] ?? '') ?>" data-name="<?= htmlspecialchars($supplier['name']) ?>" data-rating="<?= $rating ?>" data-score="<?= $supplier['recommendation_score'] ?? 0 ?>">
                  <td><strong>#<?= $rank ?></strong></td>
                  <td><?= htmlspecialchars($supplier['name']) ?></td>
                  <td><?= htmlspecialchars($supplier['products'] ?? '') ?></td>
                  <td><span class="badge bg-primary">Available</span></td>
                  <td>
                    <span class="rating-stars">
                      <?php for ($i = 1; $i <= 5; $i++): ?>
                        <span class="<?= $i <= round($rating) ? 'text-warning' : 'text-muted' ?>">★</span>
                      <?php endfor; ?>
                    </span>
                    (<?= number_format($rating, 1) ?>)
                  </td>
                  <td><span class="badge bg-<?= $supplier['grade_color'] ?> fs-6">Grade <?= $supplier['grade'] ?> - <?= round($supplier['recommendation_score'] ?? 0) ?> pts</span></td>
                  <td>
                    <?= htmlspecialchars($supplier['contact']) ?><br>
                    <div class="mt-1 d-flex gap-1">
                      <a href="message_supplier.php?supplier_id=<?= $supplier['id'] ?>" class="btn btn-sm btn-outline-success">
                        <i class="fas fa-comments"></i> Message
                      </a>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- Price Comparison View (Hidden by default) -->
    <div id="comparisonView" class="d-none">
      <div class="card">
        <div class="card-header bg-info text-white">
          <h5 class="mb-0">📊 Detailed Price Comparison by Product</h5>
        </div>
        <div class="card-body">
          <!-- Search Filter for Products -->
          <div class="mb-3">
            <input type="text" id="productSearch" class="form-control" placeholder="🔍 Search products...">
          </div>
          <?php
          // Get all products
          $products = $pdo->query("SELECT DISTINCT product FROM supplier_products WHERE price > 0 ORDER BY product")->fetchAll(PDO::FETCH_COLUMN);

          foreach ($products as $productName):
            // Get all farmers offering this product with their prices
            $productData = $pdo->prepare("
              SELECT s.name as farmer_name, sp.price
              FROM supplier_products sp
              JOIN suppliers s ON sp.supplier_id = s.id
              WHERE sp.product = ? AND sp.price > 0
              ORDER BY sp.price ASC, s.name ASC
            ");
            $productData->execute([$productName]);
            $farmers = $productData->fetchAll(PDO::FETCH_ASSOC);
          ?>
          <div class="mb-4 product-item" data-product="<?= htmlspecialchars(strtolower($productName)) ?>">
            <h6 class="text-info mb-3">🥕 <strong><?= htmlspecialchars($productName) ?></strong></h6>
            <div class="table-responsive">
              <table class="table table-sm table-bordered">
                <thead class="table-light">
                  <tr>
                    <th>Farmer</th>
                    <th>Price</th>
                    <th>vs Lowest</th>
                    <th>vs Average</th>
                  </tr>
                </thead>
                <tbody>
                  <?php
                  $prices = array_column($farmers, 'price');
                  $minPrice = min($prices);
                  $avgPrice = array_sum($prices) / count($prices);

                  foreach ($farmers as $farmer):
                    $price = $farmer['price'];
                    $vsLowest = $price - $minPrice;
                    $vsAvg = $price - $avgPrice;
                  ?>
                  <tr>
                    <td><strong><?= htmlspecialchars($farmer['farmer_name']) ?></strong></td>
                    <td class="text-primary"><strong>₱<?= number_format($price, 2) ?></strong></td>
                    <td class="<?= $vsLowest == 0 ? 'text-success' : 'text-warning' ?>">
                      <?= $vsLowest == 0 ? 'Lowest' : ($vsLowest > 0 ? '+' . number_format($vsLowest, 2) : number_format($vsLowest, 2)) ?>
                    </td>
                    <td class="<?= $vsAvg == 0 ? 'text-info' : ($vsAvg > 0 ? 'text-danger' : 'text-success') ?>">
                      <?= $vsAvg == 0 ? 'Average' : ($vsAvg > 0 ? '+' . number_format($vsAvg, 2) : number_format($vsAvg, 2)) ?>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</main>

<footer class="footer">Provided by Escalante City Agriculture Office</footer>

<!-- JS -->
<script src="assets/js/jquery.min.js?v=<?= time() ?>"></script>
<script src="assets/js/bootstrap.bundle.min.js?v=<?= time() ?>"></script>
<script src="assets/js/jquery.dataTables.min.js?v=<?= time() ?>"></script>
<script src="assets/js/dataTables.bootstrap5.min.js?v=<?= time() ?>"></script>

<script>
let isCardView = true;

let currentView = 'card'; // card, table, comparison

function toggleView() {
    if (currentView === 'card') {
        currentView = 'table';
        $('#cardView').addClass('d-none');
        $('#tableView').removeClass('d-none');
        $('#comparisonView').addClass('d-none');
    } else {
        currentView = 'card';
        $('#cardView').removeClass('d-none');
        $('#tableView').addClass('d-none');
        $('#comparisonView').addClass('d-none');
    }

    if (currentView === 'table') {
        if (!$.fn.DataTable.isDataTable('#suppliersTable')) {
            $('#suppliersTable').DataTable({
                order: [[4, 'desc']], // Sort by Rating column (index 4)
                pageLength: 10,
                searching: false, // Disable DataTables search since we have custom search
                paging: false, // Disable paging to show all results
                info: false // Hide info text
            });
        }
    }
}

function toggleComparisonView() {
    currentView = 'comparison';
    $('#cardView').addClass('d-none');
    $('#tableView').addClass('d-none');
    $('#comparisonView').removeClass('d-none');

    if (!$.fn.DataTable.isDataTable('#comparisonTable')) {
        $('#comparisonTable').DataTable({
            order: [[0, 'asc']], // Sort by Product column
            pageLength: 10,
            searching: true,
            paging: true,
            info: true
        });
    }
}

// Product search functionality for comparison view
$('#productSearch').on('input', function() {
    const searchTerm = $(this).val().toLowerCase();
    $('.product-item').each(function() {
        const productName = $(this).data('product');
        $(this).toggle(productName.includes(searchTerm));
    });
});

// Sidebar toggle functionality
$('#sidebarToggle').on('click', function(){
    $('#sidebar').toggleClass('open');
    $('#sidebarOverlay').toggleClass('show');
});

$('#sidebarOverlay').on('click', function(){
    $('#sidebar').removeClass('open');
    $('#sidebarOverlay').removeClass('show');
});

// Language Toggle Functionality
$('#langEn').on('click', function() {
    $('.lang-en').removeClass('d-none');
    $('.lang-hil').addClass('d-none');
    $('#langEn').addClass('active');
    $('#langHil').removeClass('active');
});

$('#langHil').on('click', function() {
    $('.lang-hil').removeClass('d-none');
    $('.lang-en').addClass('d-none');
    $('#langHil').addClass('active');
    $('#langEn').removeClass('active');
});

$(function(){
  // Filtering and sorting
  $('#categoryFilter').on('change', function() {
      const category = $(this).val().toLowerCase();
      $('.supplier-container, #suppliersTable tbody tr').each(function() {
          const itemCategory = $(this).data('category').toLowerCase();
          $(this).toggle(itemCategory.includes(category) || category === '');
      });
  });

  $('#searchSupplier').on('input', function() {
      const search = $(this).val().toLowerCase();
      $('.supplier-container').each(function() {
          const name = $(this).find('.card-title').text().toLowerCase();
          const product = $(this).find('h6').text().toLowerCase();
          $(this).toggle(name.includes(search) || product.includes(search));
      });

      if ($('#suppliersTable').DataTable()) {
          $('#suppliersTable').DataTable().search(search).draw();
      }
  });

  $('#sortBy').on('change', function() {
      const sortBy = $(this).val();

      // Handle card view sorting
      if (isCardView) {
          let containers = $('.supplier-container').toArray();

          containers.sort(function(a, b) {
              let aVal, bVal;
              switch(sortBy) {
                  case 'rating':
                      aVal = parseFloat($(a).data('rating')) || 0;
                      bVal = parseFloat($(b).data('rating')) || 0;
                      return bVal - aVal; // Descending
                  case 'name':
                      aVal = $(a).data('name').toLowerCase();
                      bVal = $(b).data('name').toLowerCase();
                      return aVal.localeCompare(bVal); // Ascending
                  default: // score
                      aVal = parseInt($(a).data('score')) || 0;
                      bVal = parseInt($(b).data('score')) || 0;
                      return bVal - aVal; // Descending
              }
          });

          // Re-append sorted containers
          const parent = $('.supplier-container').parent();
          parent.empty();
          parent.append(containers);
      } else {
          // Handle table view sorting
          if ($.fn.DataTable.isDataTable('#suppliersTable')) {
              const table = $('#suppliersTable').DataTable();
              let columnIndex;

              switch(sortBy) {
                  case 'rating':
                      columnIndex = 4; // Rating column
                      break;
                  case 'name':
                      columnIndex = 1; // Supplier name column
                      break;
                  default: // score
                      columnIndex = 5; // AI Score column
              }

              table.order([columnIndex, sortBy === 'name' ? 'asc' : 'desc']).draw();
          }
      }
  });

  $('#supplierTable').DataTable({ pageLength: 5 });

  // ⭐ Star Rating System
  $('.star-rating').each(function(){
    const stars = $(this).find('.star');
    const tooltip = $(this).find('.rating-tooltip');
    const supplierId = $(this).data('id');
    let currentRating = parseFloat($(this).data('current')) || 0;
    const storageKey = 'rated_'+supplierId;

    if(localStorage.getItem(storageKey)){
      stars.addClass('disabled');
      tooltip.text('You rated this already.');
      $(this).hide();
      return;
    }

    stars.on('mouseenter',function(){
      const val = $(this).data('val');
      if(!localStorage.getItem(storageKey)){
        stars.removeClass('hovered');
        stars.slice(0,val).addClass('hovered');
        tooltip.text(val + ' / 5');
      }
    }).on('mouseleave',function(){
      tooltip.text(currentRating.toFixed(1)+' / 5');
      stars.removeClass('hovered');
    }).on('click',function(e){
      e.preventDefault();
      e.stopPropagation();
      const val = $(this).data('val');
      if(localStorage.getItem(storageKey)) return;

      // Show loading state
      tooltip.text('Saving...');

      $.ajax({
        url: 'rate_supplier.php',
        method: 'POST',
        data: {supplier_id:supplierId, rating:val},
        dataType: 'json',
        timeout: 10000,
        success: function(resp){
          if(resp.success){
            localStorage.setItem(storageKey, val);
            tooltip.text('⭐ Thanks! You rated '+val+'/5');
            stars.each(function(i,s){ s.style.setProperty('--fill', ((i+1)<=val)?'100%':'0%'); });
            $('[data-id="' + supplierId + '"]').next('.rating-value').text(val+' / 5');

            // Show enhanced success notification
            showNotification('Rating recorded! You gave this supplier ' + val + ' ⭐ stars.', 'success');
          } else {
            tooltip.text(resp.message || 'Failed to save rating');
            showAlert(resp.message || 'Failed to save rating', 'danger');
          }
        },
        error: function(xhr, status, error){
          console.error('Rating error:', status, error);
          tooltip.text('Failed to save rating');
          showAlert('Failed to save rating. Please try again.', 'danger');
        }
      });
    });
  });

  function showAlert(message,type){
    const box=$('#alertBox');
    box.removeClass('d-none alert-success alert-danger')
       .addClass('alert-'+type).html(message).fadeIn();
    setTimeout(function(){ box.fadeOut(400, function(){ box.addClass('d-none'); }); }, 3000);
  }

  // Enhanced notification system
  function showNotification(message, type = 'success', duration = 4000) {
    const notification = $('<div class="alert alert-' + type + ' alert-dismissible position-fixed fade show shadow" style="top:20px;right:20px;z-index:9999;width:auto;max-width:350px;">' +
        '<strong>' + (type === 'success' ? '✅' : type === 'warning' ? '⚠️' : '❌') + '</strong> ' + message +
        '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>' +
        '</div>');
    $('body').append(notification);
    setTimeout(function() { notification.fadeOut(500, function() { notification.remove(); }); }, duration);
  }
});
</script>
</body>
</html>
