<?php
require_once '../../includes/db.php'; // adjust if needed

// Query: Count products by category
$sql = "SELECT category, COUNT(*) AS total_count 
        FROM prices_history 
        WHERE prevailing_price > 0 
        GROUP BY category";
$result = $pdo->query($sql);

$categories = [];
$sales = [];

if ($result) {
    while ($row = $result->fetch()) {
        $categories[] = $row['category'];
        $sales[] = (float)$row['total_count'];
    }
}

// Query: Latest product prices
$sql_products = "SELECT product, prevailing_price 
                 FROM prices_history 
                 WHERE prevailing_price > 0 
                 ORDER BY survey_date DESC 
                 LIMIT 5";
$result_products = $pdo->query($sql_products);

$product_names = [];
$product_prices = [];

if ($result_products) {
    while ($row = $result_products->fetch()) {
        $product_names[] = $row['product'];
        $product_prices[] = (float)$row['prevailing_price'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>

    <!-- ✅ Bootstrap CDN with fallback -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"
          onerror="this.onerror=null;this.href='../../assets/css/bootstrap.min.css';">

    <!-- ✅ Font Awesome CDN with fallback -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet"
          onerror="this.onerror=null;this.href='../../assets/css/font-awesome.min.css';">

    <!-- ✅ Chart.js CDN with fallback -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"
            onerror="this.onerror=null;this.src='../../assets/js/chart.js';"></script>

    <style>
        body {
            background-color: #f8f9fa;
            overflow-x: hidden;
        }
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s ease;
        }
        .card:hover {
            transform: translateY(-5px);
        }
        .card-header {
            border-radius: 15px 15px 0 0 !important;
            border: none;
        }
        canvas {
            max-height: 300px;
        }

        /* 🌀 Loading Spinner Styles */
        #loader {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255, 255, 255, 0.9);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            flex-direction: column;
        }
        .spinner-border {
            width: 4rem;
            height: 4rem;
            color: #007bff;
        }
        #loader-text {
            margin-top: 15px;
            font-weight: 500;
            color: #333;
        }
        .fade-out {
            animation: fadeOut 0.5s ease forwards;
        }
        @keyframes fadeOut {
            from { opacity: 1; }
            to { opacity: 0; visibility: hidden; }
        }
    </style>
</head>
<body>
    <!-- 🌀 Loading Spinner -->
    <div id="loader">
        <div class="spinner-border" role="status"></div>
        <div id="loader-text">Loading Dashboard Charts...</div>
    </div>

    <div class="container mt-4" id="main-content" style="display:none;">
        <div class="row">
            <!-- Products by Category -->
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-chart-bar me-2"></i>Products by Category
                        </h5>
                    </div>
                    <div class="card-body">
                        <canvas id="salesChart" width="400" height="300"></canvas>
                    </div>
                </div>
            </div>

            <!-- Latest Product Prices -->
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-chart-pie me-2"></i>Latest Product Prices
                        </h5>
                    </div>
                    <div class="card-body">
                        <canvas id="productChart" width="400" height="300"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const salesCategories = <?php echo json_encode($categories); ?>;
            const salesData = <?php echo json_encode($sales); ?>;
            const productNames = <?php echo json_encode($product_names); ?>;
            const productPrices = <?php echo json_encode($product_prices); ?>;

            // Wait a tiny delay to simulate chart rendering time
            setTimeout(() => {
                // Initialize Charts
                const ctxBar = document.getElementById('salesChart').getContext('2d');
                const ctxPie = document.getElementById('productChart').getContext('2d');

                new Chart(ctxBar, {
                    type: 'bar',
                    data: {
                        labels: salesCategories,
                        datasets: [{
                            label: 'Number of Products',
                            data: salesData,
                            backgroundColor: 'rgba(54, 162, 235, 0.7)',
                            borderColor: 'rgba(54, 162, 235, 1)',
                            borderWidth: 1
                        }]
                    },
                    options: {
                        scales: {
                            y: { beginAtZero: true }
                        }
                    }
                });

                new Chart(ctxPie, {
                    type: 'pie',
                    data: {
                        labels: productNames,
                        datasets: [{
                            label: 'Price',
                            data: productPrices,
                            backgroundColor: [
                                'rgba(255, 99, 132, 0.7)',
                                'rgba(54, 162, 235, 0.7)',
                                'rgba(255, 206, 86, 0.7)',
                                'rgba(75, 192, 192, 0.7)',
                                'rgba(153, 102, 255, 0.7)'
                            ]
                        }]
                    },
                    options: {
                        responsive: true,
                        plugins: { legend: { position: 'bottom' } }
                    }
                });

                // Hide loader and show dashboard
                const loader = document.getElementById('loader');
                const content = document.getElementById('main-content');
                loader.classList.add('fade-out');
                setTimeout(() => {
                    loader.style.display = 'none';
                    content.style.display = 'block';
                }, 500);
            }, 800); // simulate short loading delay
        });
    </script>
</body>
</html>
