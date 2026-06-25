<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

// Check if user is logged in (assuming we have user authentication)
session_start();
// For now, we'll assume users are not logged in and show a login prompt
// In a real implementation, you'd check for authenticated users

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $supplier_id = intval($_POST['supplier_id']);
    $buyer_name = trim($_POST['buyer_name']);
    $buyer_email = trim($_POST['buyer_email']);
    $buyer_contact = trim($_POST['buyer_contact']);
    $message = trim($_POST['message']);

    if (empty($buyer_name) || empty($buyer_email) || empty($message)) {
        header("Location: message_supplier.php?supplier_id=$supplier_id&error=missing_fields");
        exit;
    }

    // For demo purposes, we'll store messages in the database
    // In a real system, you'd need user authentication
    $stmt = $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, message, created_at) VALUES (?, ?, ?, NOW())");
    $stmt->execute([0, $supplier_id, "From: $buyer_name ($buyer_email, $buyer_contact)\n\n$message"]);

    header("Location: message_supplier.php?supplier_id=$supplier_id&success=1");
    exit;
}

// Get supplier details
$supplier_id = intval($_GET['supplier_id'] ?? 0);
$supplier = $pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
$supplier->execute([$supplier_id]);
$supplier = $supplier->fetch(PDO::FETCH_ASSOC);

if (!$supplier) {
    die("Supplier not found");
}

// Get supplier products
$products = $pdo->prepare("
    SELECT sp.product, sp.price
    FROM supplier_products sp
    WHERE sp.supplier_id = ? AND sp.price > 0
    ORDER BY sp.product
");
$products->execute([$supplier_id]);
$products = $products->fetchAll(PDO::FETCH_ASSOC);

$success = isset($_GET['success']);
$error = $_GET['error'] ?? '';
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>💬 Contact Farmer | <?= htmlspecialchars($supplier['name']) ?></title>
    <link href="assets/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .supplier-header {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            padding: 2rem 0;
        }
        .message-form {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 2rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .product-list {
            background: white;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1rem;
        }
    </style>
</head>
<body>

<header class="supplier-header">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-2 text-center">
                <img src="assets/img/logo.png" alt="Logo" style="height: 60px; width: auto;">
            </div>
            <div class="col-lg-8 text-center">
                <h1>💬 Contact Farmer</h1>
                <h4><?= htmlspecialchars($supplier['name']) ?></h4>
                <p>📞 <?= htmlspecialchars($supplier['contact']) ?></p>
            </div>
            <div class="col-lg-2 text-center">
                <i class="fas fa-comments fa-3x opacity-75"></i>
            </div>
        </div>
    </div>
</header>

<main class="container mt-4">
    <div class="row">
        <div class="col-lg-8 mx-auto">
            <?php if ($success): ?>
                <div class="alert alert-success">
                    ✅ Message sent successfully! The farmer will contact you soon.
                </div>
            <?php endif; ?>

            <?php if ($error === 'missing_fields'): ?>
                <div class="alert alert-danger">
                    ❌ Please fill in all required fields.
                </div>
            <?php endif; ?>

            <!-- Supplier Products -->
            <div class="product-list mb-4">
                <h5>🥕 Available Products</h5>
                <div class="row">
                    <?php foreach ($products as $product): ?>
                        <div class="col-md-6 mb-2">
                            <strong><?= htmlspecialchars($product['product']) ?></strong> - ₱<?= number_format($product['price'], 2) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Direct Call Option -->
            <div class="alert alert-info mb-4">
                <h6 class="alert-heading">📞 Prefer to Call Directly?</h6>
                <p class="mb-2">For immediate inquiries, you can call the farmer directly:</p>
                <div class="d-flex align-items-center mb-2">
                    <strong id="phoneNumber" class="me-3 fs-5">📱 <?= htmlspecialchars($supplier['contact']) ?></strong>
                    <a href="tel:<?= htmlspecialchars($supplier['contact']) ?>" class="btn btn-success btn-sm me-2">
                        <i class="fas fa-phone me-1"></i>Call Now
                    </a>
                    <button onclick="copyPhoneNumber()" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-copy me-1"></i>Copy Number
                    </button>
                </div>
                <div class="border-top pt-2">
                    <small class="text-muted">
                        💡 <strong>Desktop Users:</strong> Click "Copy Number" then dial manually, or let Chrome select your calling app.<br>
                        📱 <strong>Mobile Users:</strong> Direct calls are great for urgent orders or quick questions about availability.
                    </small>
                </div>
            </div>

            <!-- Contact Form -->
            <div class="message-form">
                <h4>📝 Send Message to Farmer</h4>
                <form method="POST">
                    <input type="hidden" name="supplier_id" value="<?= $supplier_id ?>">

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Your Name *</label>
                            <input type="text" class="form-control" name="buyer_name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email *</label>
                            <input type="email" class="form-control" name="buyer_email" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Contact Number</label>
                        <input type="text" class="form-control" name="buyer_contact" placeholder="Phone number">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Message *</label>
                        <textarea class="form-control" name="message" rows="5" required placeholder="Tell the farmer what you're interested in buying, quantities needed, delivery preferences, etc."></textarea>
                    </div>

                    <button type="submit" class="btn btn-success btn-lg">
                        <i class="fas fa-paper-plane me-2"></i>Send Message
                    </button>
                </form>
            </div>

            <div class="text-center mt-4">
                <a href="recommendations.php" class="btn btn-outline-primary">
                    <i class="fas fa-arrow-left me-2"></i>Back to Recommendations
                </a>
            </div>
        </div>
    </div>
</main>

<script src="assets/js/jquery.min.js"></script>
<script src="assets/js/bootstrap.bundle.min.js"></script>
<script>
function copyPhoneNumber() {
    const phoneNumber = document.getElementById('phoneNumber').textContent.replace('📱 ', '');
    navigator.clipboard.writeText(phoneNumber).then(function() {
        // Show success feedback
        const button = event.target.closest('button');
        const originalText = button.innerHTML;
        button.innerHTML = '<i class="fas fa-check me-1"></i>Copied!';
        button.classList.remove('btn-outline-primary');
        button.classList.add('btn-success');

        setTimeout(function() {
            button.innerHTML = originalText;
            button.classList.remove('btn-success');
            button.classList.add('btn-outline-primary');
        }, 2000);
    }).catch(function(err) {
        alert('Failed to copy number. Please copy manually: ' + phoneNumber);
    });
}
</script>
</body>
</html>