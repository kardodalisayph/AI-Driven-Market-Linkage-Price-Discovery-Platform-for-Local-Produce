<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';
$suppliers = $pdo->query("
    SELECT s.*,
           GROUP_CONCAT(DISTINCT sc.category ORDER BY sc.category SEPARATOR ', ') as categories,
           GROUP_CONCAT(DISTINCT sp.product ORDER BY sp.product SEPARATOR ', ') as products
    FROM suppliers s
    LEFT JOIN supplier_categories sc ON s.id = sc.supplier_id
    LEFT JOIN supplier_products sp ON s.id = sp.supplier_id
    GROUP BY s.id
    ORDER BY s.rating DESC, s.name ASC
")->fetchAll(PDO::FETCH_ASSOC);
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
<body>

<header class="header-brand text-center">
  <div class="container">
    <div class="row align-items-center">
      <div class="col-lg-2 text-center">
        <button class="btn btn-outline-light btn-sm" id="sidebarToggle" title="Toggle Menu">☰ Menu</button>
      </div>
      <div class="col-lg-8">
        <h1>Escalante City Market Prices</h1>
        <p>Latest prevailing prices and supplier updates</p>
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
    <a href="#" id="sidebarBtnTable" class="sidebar-link">
      <span class="lang-en">📊 Supplier Table</span>
      <span class="lang-hil d-none">📊 Lista sa Suppliers</span>
    </a>
    <a href="#" id="sidebarBtnCharts" class="sidebar-link">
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

<!-- Always Show Modal -->
<div class="modal fade" id="welcomeModal" tabindex="-1" aria-labelledby="welcomeModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content shadow">
      <div class="modal-header bg-success text-white">
        <h5 class="modal-title" id="welcomeModalLabel">📊 Today's Market Prices</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="table-responsive">
          <table class="table table-striped">
            <thead class="table-success">
              <tr>
                <th>Product</th>
                <th>Category</th>
                <th class="text-center">Current Price</th>
              </tr>
            </thead>
            <tbody>
              <?php
              $currentPrices = $pdo->query("
                SELECT DISTINCT
                  ph.product,
                  ph.prevailing_price,
                  ph.survey_date,
                  CASE
                    WHEN ph.product LIKE 'Banana%' THEN 'Fruits'
                    WHEN ph.product LIKE '%Calamansi%' OR ph.product LIKE '%Pineapple%' OR ph.product LIKE '%Mango%' OR ph.product LIKE '%Papaya%' OR ph.product LIKE '%Avocado%' THEN 'Fruits'
                    WHEN ph.product LIKE '%Eggplant%' OR ph.product LIKE '%Tomato%' OR ph.product LIKE '%Onion%' OR ph.product LIKE '%Garlic%' OR ph.product LIKE '%Cabbage%' OR ph.product LIKE '%Lettuce%' OR ph.product LIKE '%Carrots%' OR ph.product LIKE '%Potato%' OR ph.product LIKE '%Cucumber%' OR ph.product LIKE '%Squash%' OR ph.product LIKE '%Okra%' OR ph.product LIKE '%Pechay%' OR ph.product LIKE '%Radish%' THEN 'Vegetables'
                    WHEN ph.product LIKE '%Tilapia%' OR ph.product LIKE '%Bangus%' OR ph.product LIKE '%Galunggong%' OR ph.product LIKE '%Tamban%' OR ph.product LIKE '%Sapsap%' OR ph.product LIKE '%Alumihan%' THEN 'Seafood/Fish'
                    WHEN ph.product LIKE '%Chicken%' OR ph.product LIKE '%Pork%' OR ph.product LIKE '%Beef%' OR ph.product LIKE '%Pig%' THEN 'Meat'
                    WHEN ph.product LIKE '%Rice%' OR ph.product LIKE '%Corn%' THEN 'Rice/Cereals'
                    WHEN ph.product LIKE '%Sugar%' OR ph.product LIKE '%Cooking oil%' THEN 'Basic Commodities'
                    ELSE COALESCE(ph.category, 'Other')
                  END as category
                FROM prices_history ph
                WHERE ph.prevailing_price > 0
                  AND ph.survey_date = (
                    SELECT MAX(survey_date)
                    FROM prices_history ph2
                    WHERE ph2.product = ph.product
                  )
                GROUP BY ph.product, ph.prevailing_price, ph.survey_date, ph.category
                ORDER BY category, ph.product
              ")->fetchAll(PDO::FETCH_ASSOC);

              foreach ($currentPrices as $price): ?>
                <tr>
                  <td><strong><?= htmlspecialchars($price['product']) ?></strong></td>
                  <td><span class="badge bg-light text-dark"><?= htmlspecialchars($price['category'] ?? 'Uncategorized') ?></span></td>
                  <td class="text-center">
                    <span class="badge bg-success">₱<?= number_format($price['prevailing_price'], 2) ?></span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-success" data-bs-dismiss="modal">Continue to Site</button>
      </div>
    </div>
  </div>
</div>

<main class="container mt-4">
  <div id="alertBox" class="alert fade show text-center d-none" role="alert"></div>

  <!-- Language Toggle -->
  <div class="d-flex justify-content-end mb-2">
    <div class="btn-group btn-group-sm" role="group">
      <button type="button" class="btn btn-outline-primary active" id="langEn">English</button>
      <button type="button" class="btn btn-outline-primary" id="langHil">Hiligaynon</button>
    </div>
  </div>


  <!-- Today's Prices Summary (Always Visible) -->
  <div class="card mb-4">
    <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
      <h5 class="mb-0">
        <span class="lang-en">💰 Today's Market Prices</span>
        <span class="lang-hil d-none">💰 Presyo sa Market Karun</span>
      </h5>
      <div class="pagination-controls">
        <button id="prevPage" class="btn btn-outline-light btn-sm me-2" disabled>◀ Previous</button>
        <span id="pageInfo" class="text-light">Page 1</span>
        <button id="nextPage" class="btn btn-outline-light btn-sm ms-2">Next ▶</button>
      </div>
    </div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-striped table-sm">
          <thead class="table-success">
            <tr>
              <th>
                <span class="lang-en">Product</span>
                <span class="lang-hil d-none">Produkto</span>
              </th>
              <th>
                <span class="lang-en">Category</span>
                <span class="lang-hil d-none">Kategorya</span>
              </th>
              <th class="text-center">
                <span class="lang-en">Current Price</span>
                <span class="lang-hil d-none">Presyo Karun</span>
              </th>
            </tr>
          </thead>
          <tbody id="pricesTableBody">
            <?php
            require_once 'includes/price_freeze.php';
            $freezeManager = new PriceFreezeManager($pdo);

            $currentPrices = $pdo->query("
              SELECT DISTINCT
                ph.product,
                ph.prevailing_price,
                ph.survey_date,
                CASE
                  WHEN ph.product LIKE 'Banana%' THEN 'Fruits'
                  WHEN ph.product LIKE '%Calamansi%' OR ph.product LIKE '%Pineapple%' OR ph.product LIKE '%Mango%' OR ph.product LIKE '%Papaya%' OR ph.product LIKE '%Avocado%' THEN 'Fruits'
                  WHEN ph.product LIKE '%Eggplant%' OR ph.product LIKE '%Tomato%' OR ph.product LIKE '%Onion%' OR ph.product LIKE '%Garlic%' OR ph.product LIKE '%Cabbage%' OR ph.product LIKE '%Lettuce%' OR ph.product LIKE '%Carrots%' OR ph.product LIKE '%Potato%' OR ph.product LIKE '%Cucumber%' OR ph.product LIKE '%Squash%' OR ph.product LIKE '%Okra%' OR ph.product LIKE '%Pechay%' OR ph.product LIKE '%Radish%' THEN 'Vegetables'
                  WHEN ph.product LIKE '%Tilapia%' OR ph.product LIKE '%Bangus%' OR ph.product LIKE '%Galunggong%' OR ph.product LIKE '%Tamban%' OR ph.product LIKE '%Sapsap%' OR ph.product LIKE '%Alumihan%' THEN 'Seafood/Fish'
                  WHEN ph.product LIKE '%Chicken%' OR ph.product LIKE '%Pork%' OR ph.product LIKE '%Beef%' OR ph.product LIKE '%Pig%' THEN 'Meat'
                  WHEN ph.product LIKE '%Rice%' OR ph.product LIKE '%Corn%' THEN 'Rice/Cereals'
                  WHEN ph.product LIKE '%Sugar%' OR ph.product LIKE '%Cooking oil%' THEN 'Basic Commodities'
                  ELSE COALESCE(ph.category, 'Other')
                END as category
              FROM prices_history ph
              WHERE ph.prevailing_price > 0
              AND ph.survey_date = (
                SELECT MAX(survey_date)
                FROM prices_history ph2
                WHERE ph2.product = ph.product
              )
              GROUP BY ph.product, ph.prevailing_price, ph.survey_date, ph.category
              ORDER BY category, ph.product
            ")->fetchAll(PDO::FETCH_ASSOC);

            // Apply price freezes
            foreach ($currentPrices as &$price) {
                $frozenPrice = $freezeManager->getFrozenPrice($price['product']);
                if ($frozenPrice !== null) {
                    $price['prevailing_price'] = $frozenPrice;
                }
            }

            $itemsPerPage = 10;
            $totalItems = count($currentPrices);
            $totalPages = ceil($totalItems / $itemsPerPage);

            // Show only first page initially
            $startIndex = 0;
            $endIndex = min($itemsPerPage, $totalItems);

            for ($i = $startIndex; $i < $endIndex; $i++):
              $price = $currentPrices[$i];
            ?>
              <tr>
                <td><strong><?= htmlspecialchars($price['product']) ?></strong></td>
                <td><span class="badge bg-light text-dark"><?= htmlspecialchars($price['category'] ?? 'Uncategorized') ?></span></td>
                <td class="text-center">
                  <span class="badge bg-success">₱<?= number_format($price['prevailing_price'], 2) ?></span>
                </td>
              </tr>
            <?php endfor; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Supplier Table -->
  <div id="tableView" class="view-section fade-in">
    <h3 class="text-center mb-4">
      <span class="lang-en">🌾 Supplier List & Ratings</span>
      <span class="lang-hil d-none">🌾 Lista sa Suppliers & Ratings</span>
    </h3>
    <div class="table-responsive">
      <table id="supplierTable" class="table table-striped table-bordered align-middle">
        <thead class="table-success text-center">
          <tr>
            <th>
              <span class="lang-en">Name</span>
              <span class="lang-hil d-none">Ngalan</span>
            </th>
            <th>
              <span class="lang-en">Category</span>
              <span class="lang-hil d-none">Kategorya</span>
            </th>
            <th>
              <span class="lang-en">Product</span>
              <span class="lang-hil d-none">Produkto</span>
            </th>
            <th>
              <span class="lang-en">Status</span>
              <span class="lang-hil d-none">Status</span>
            </th>
            <th>
              <span class="lang-en">Contact</span>
              <span class="lang-hil d-none">Contact</span>
            </th>
            <th>
              <span class="lang-en">Rating</span>
              <span class="lang-hil d-none">Rating</span>
            </th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($suppliers as $s):
            $rating = floatval($s['rating']);
            $fullStars = floor($rating);
            $fraction = $rating - $fullStars;
          ?>
            <tr>
              <td><?= htmlspecialchars($s['name']) ?></td>
              <td><?= htmlspecialchars($s['categories'] ?? '') ?></td>
              <td><?= htmlspecialchars($s['products'] ?? '') ?></td>
              <td class="text-center"><span class="badge bg-primary">Available</span></td>
              <td><?= htmlspecialchars($s['contact']) ?></td>
              <td class="text-center">
                <div class="star-rating" data-id="<?= $s['id'] ?>" data-current="<?= $rating ?>">
                  <?php for ($i=1;$i<=5;$i++):
                    $fill = 0;
                    if ($i <= $fullStars) $fill = 100;
                    elseif ($i == $fullStars + 1 && $fraction > 0) $fill = $fraction * 100;
                  ?>
                    <span class="star" style="--fill:<?= $fill ?>%" data-val="<?= $i ?>">★</span>
                  <?php endfor; ?>
                  <div class="rating-tooltip"><?= number_format($rating, 1) ?> / 5</div>
                </div>
                <br><small class="rating-value"><?= number_format($rating,1) ?> / 5</small>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Charts -->
  <div id="chartsView" class="view-section d-none fade-in">
    <h3 class="text-center mb-4">
      <span class="lang-en">📈 Market Insights</span>
      <span class="lang-hil d-none">📈 Market Insights</span>
    </h3>

    <div class="chart-slide" id="chartSlide1">
      <div class="chart-container">
        <h6 class="text-center">Current Market Prices</h6>
        <canvas id="chart1"></canvas>
      </div>
      <div class="chart-container">
        <h6 class="text-center">Price Trend Analysis</h6>
        <canvas id="chart2"></canvas>
      </div>
    </div>

    <div class="chart-slide d-none" id="chartSlide2">
      <div class="chart-container">
        <h6 class="text-center">Market Average Trend</h6>
        <canvas id="chart3"></canvas>
      </div>
      <div class="chart-container">
        <h6 class="text-center">Category Price Analysis</h6>
        <canvas id="chart4"></canvas>
      </div>
    </div>

    <div class="chart-nav">
      <button id="prevSlide" class="btn btn-outline-success">◀ Previous</button>
      <button id="nextSlide" class="btn btn-outline-primary">Next ▶</button>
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
  const supplierTable = $('#supplierTable').DataTable({ pageLength: 5 });

  // Function to initialize star ratings
  function initStarRatings() {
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
              showNotification('Rating recorded! You gave this supplier ' + val + ' ⭐ stars. Visit the AI Recommendations page to see updated rankings.', 'success');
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
  }

  // Initialize star ratings initially
  initStarRatings();

  // Re-initialize star ratings on DataTable page changes
  supplierTable.on('draw', function() {
    initStarRatings();
  });

  // Pagination for Today's Market Prices table
  let currentPage = 1;
  const itemsPerPage = 10;
  const allPrices = <?= json_encode($currentPrices) ?>;
  const totalPages = Math.ceil(allPrices.length / itemsPerPage);

  function updateTable(page) {
    const startIndex = (page - 1) * itemsPerPage;
    const endIndex = Math.min(startIndex + itemsPerPage, allPrices.length);
    const pageData = allPrices.slice(startIndex, endIndex);

    let html = '';
    pageData.forEach(price => {
      html += `
        <tr>
          <td><strong>${price.product}</strong></td>
          <td><span class="badge bg-light text-dark">${price.category || 'Uncategorized'}</span></td>
          <td class="text-center">
            <span class="badge bg-success">₱${parseFloat(price.prevailing_price).toFixed(2)}</span>
          </td>
        </tr>
      `;
    });

    $('#pricesTableBody').html(html);
    $('#pageInfo').text(`Page ${page} of ${totalPages}`);
    $('#prevPage').prop('disabled', page === 1);
    $('#nextPage').prop('disabled', page === totalPages);
  }

  $('#prevPage').on('click', function() {
    if (currentPage > 1) {
      currentPage--;
      updateTable(currentPage);
    }
  });

  $('#nextPage').on('click', function() {
    if (currentPage < totalPages) {
      currentPage++;
      updateTable(currentPage);
    }
  });

  // Initialize with first page
  updateTable(currentPage);

  // Auto-slide functionality
  let autoSlideInterval;
  const autoSlideDelay = 5000; // 5 seconds

  function startAutoSlide() {
    autoSlideInterval = setInterval(() => {
      if (currentPage < totalPages) {
        currentPage++;
      } else {
        currentPage = 1; // Loop back to first page
      }
      updateTable(currentPage);
    }, autoSlideDelay);
  }

  function stopAutoSlide() {
    if (autoSlideInterval) {
      clearInterval(autoSlideInterval);
    }
  }

  // Start auto-sliding
  startAutoSlide();

  // Pause auto-slide on user interaction
  $('#prevPage, #nextPage').on('click', function() {
    stopAutoSlide();
    // Restart auto-slide after 10 seconds of inactivity
    setTimeout(startAutoSlide, 10000);
  });

  // Add play/pause control
  const paginationControls = $('.pagination-controls');
  paginationControls.append(`
    <button id="toggleAutoSlide" class="btn btn-outline-light btn-sm ms-2" title="Pause Auto-Slide">
      <span id="autoSlideIcon">⏸️</span>
    </button>
  `);

  let isAutoSliding = true;
  $('#toggleAutoSlide').on('click', function() {
    if (isAutoSliding) {
      stopAutoSlide();
      $('#autoSlideIcon').text('▶️');
      $(this).attr('title', 'Resume Auto-Slide');
    } else {
      startAutoSlide();
      $('#autoSlideIcon').text('⏸️');
      $(this).attr('title', 'Pause Auto-Slide');
    }
    isAutoSliding = !isAutoSliding;
  });

  // ⚡ Always show modal (even on refresh)
  const modal = new bootstrap.Modal(document.getElementById('welcomeModal'), {
    backdrop: 'static',
    keyboard: false,
    focus: false
  });
  modal.show();

  // Sidebar toggle functionality
  $('#sidebarToggle').on('click', function(){
    $('#sidebar').toggleClass('open');
    $('#sidebarOverlay').toggleClass('show');
  });

  $('#sidebarOverlay').on('click', function(){
    $('#sidebar').removeClass('open');
    $('#sidebarOverlay').removeClass('show');
  });

  // Sidebar button handlers
  $('#sidebarBtnTable').on('click', function(e){
    e.preventDefault();
    $('#sidebar').removeClass('open');
    $('#sidebarOverlay').removeClass('show');
    switchView('#tableView');
  });

  $('#sidebarBtnCharts').on('click', function(e){
    e.preventDefault();
    $('#sidebar').removeClass('open');
    $('#sidebarOverlay').removeClass('show');
    switchView('#chartsView');
  });

  function switchView(viewId){
    $('.view-section').addClass('d-none').removeClass('fade-in');
    $(viewId).removeClass('d-none').addClass('fade-in');
  }

  // Chart slides
  let currentSlide = 1;
  const totalSlides = 2;
  $('#nextSlide').click(()=>switchSlide(currentSlide === totalSlides ? 1 : currentSlide+1));
  $('#prevSlide').click(()=>switchSlide(currentSlide === 1 ? totalSlides : currentSlide-1));
  function switchSlide(num){
    currentSlide = num;
    $('#chartSlide1,#chartSlide2').addClass('d-none');
    $('#chartSlide'+num).removeClass('d-none').addClass('fade-in');
  }
  setInterval(()=>switchSlide(currentSlide === totalSlides ? 1 : currentSlide+1),8000);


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

// --- CHARTS ---
let c1, c2, c3, c4;
async function fetchData() {
  const res = await fetch('get_chart_data.php');
  const data = await res.json();
  initCharts(data);
}

function initCharts(d) {
  [c1, c2, c3, c4].forEach(c => c && c.destroy());

  c1 = new Chart(chart1, {
    type: 'bar',
    data: {
      labels: d.chart1.map(i => i.product),
      datasets: [{
        label: '₱ Current Price',
        data: d.chart1.map(i => i.avg_price),
        backgroundColor: '#106ba3'
      }]
    }
  });

  c2 = new Chart(chart2, {
    type: 'line',
    data: {
      labels: d.chart2.map(i => i.date),
      datasets: [{
        label: 'Price Trend',
        data: d.chart2.map(i => i.price),
        borderColor: '#0b6d35',
        fill: false
      }]
    }
  });

  c3 = new Chart(chart3, {
    type: 'line',
    data: {
      labels: d.chart3.map(i => i.date),
      datasets: [{
        label: 'Market Average',
        data: d.chart3.map(i => i.price),
        borderColor: '#f4b400',
        fill: false
      }]
    }
  });

  // ✅ FIXED HERE — properly closed the Chart constructor
  c4 = new Chart(chart4, {
    type: 'bar',
    data: {
      labels: d.chart4.map(i => i.category),
      datasets: [{
        label: 'Avg Price by Category',
        data: d.chart4.map(i => i.avg_price),
        backgroundColor: [
          '#106ba3', '#0b6d35', '#f4b400', '#e91e63', '#9c27b0'
        ]
      }]
    }
  });
}

fetchData();
setInterval(fetchData, 20000);

</script>
</body>
</html>