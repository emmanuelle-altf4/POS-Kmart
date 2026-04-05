<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

// Get database connection
$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

// Check if user is admin
$auth->checkRole('admin');

// Start session if not started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Handle Add Product
if(isset($_POST['add_product'])) {
    $item_id = $_POST['item_id'];
    $itemname = $_POST['itemname'];
    $itemvalue = $_POST['itemvalue'];
    $quantity = $_POST['quantity'];
    $category = $_POST['category'];
    
    $query = "INSERT INTO stock (item_id, itemname, itemvalue, quantity, category) 
              VALUES (:item_id, :itemname, :itemvalue, :quantity, :category)";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':item_id', $item_id);
    $stmt->bindParam(':itemname', $itemname);
    $stmt->bindParam(':itemvalue', $itemvalue);
    $stmt->bindParam(':quantity', $quantity);
    $stmt->bindParam(':category', $category);
    
    if($stmt->execute()) {
        $success = "Product added successfully!";
    } else {
        $error = "Failed to add product!";
    }
}

// Handle Update Product
if(isset($_POST['update_product'])) {
    $id = $_POST['id'];
    $item_id = $_POST['item_id'];
    $itemname = $_POST['itemname'];
    $itemvalue = $_POST['itemvalue'];
    $quantity = $_POST['quantity'];
    $category = $_POST['category'];
    
    $query = "UPDATE stock SET item_id = :item_id, itemname = :itemname, itemvalue = :itemvalue, 
              quantity = :quantity, category = :category WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $id);
    $stmt->bindParam(':item_id', $item_id);
    $stmt->bindParam(':itemname', $itemname);
    $stmt->bindParam(':itemvalue', $itemvalue);
    $stmt->bindParam(':quantity', $quantity);
    $stmt->bindParam(':category', $category);
    
    if($stmt->execute()) {
        $success = "Product updated successfully!";
    } else {
        $error = "Failed to update product!";
    }
}

// Handle Delete Product
if(isset($_GET['delete'])) {
    $id = $_GET['delete'];
    
    // Check if product exists in transactions
    $check_query = "SELECT COUNT(*) as count FROM transactions WHERE item_id = (SELECT item_id FROM stock WHERE id = :id)";
    $check_stmt = $db->prepare($check_query);
    $check_stmt->bindParam(':id', $id);
    $check_stmt->execute();
    $check_result = $check_stmt->fetch(PDO::FETCH_ASSOC);
    
    if($check_result['count'] > 0) {
        $error = "Cannot delete product with existing transactions!";
    } else {
        $query = "DELETE FROM stock WHERE id = :id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $id);
        
        if($stmt->execute()) {
            $success = "Product deleted successfully!";
        } else {
            $error = "Failed to delete product!";
        }
    }
}

// Handle Add to Cart (for orders)
if(isset($_POST['add_to_order'])) {
    $item_id = $_POST['item_id'];
    $itemname = $_POST['itemname'];
    $itemvalue = $_POST['itemvalue'];
    $quantity = $_POST['quantity'];
    $stock_id = $_POST['stock_id'];
    
    // Check stock availability
    $stock_query = "SELECT quantity FROM stock WHERE id = :id";
    $stock_stmt = $db->prepare($stock_query);
    $stock_stmt->bindParam(':id', $stock_id);
    $stock_stmt->execute();
    $stock = $stock_stmt->fetch(PDO::FETCH_ASSOC);
    
    if($stock['quantity'] >= $quantity) {
        if(!isset($_SESSION['order_cart'])) {
            $_SESSION['order_cart'] = [];
        }
        
        $found = false;
        foreach($_SESSION['order_cart'] as &$item) {
            if($item['stock_id'] == $stock_id) {
                $item['quantity'] += $quantity;
                $found = true;
                break;
            }
        }
        
        if(!$found) {
            $_SESSION['order_cart'][] = [
                'stock_id' => $stock_id,
                'item_id' => $item_id,
                'itemname' => $itemname,
                'itemvalue' => $itemvalue,
                'quantity' => $quantity
            ];
        }
        $order_success = "Item added to order!";
    } else {
        $order_error = "Insufficient stock! Only " . $stock['quantity'] . " left.";
    }
}

// Handle Remove from Order Cart
if(isset($_GET['remove_order'])) {
    $index = $_GET['remove_order'];
    unset($_SESSION['order_cart'][$index]);
    $_SESSION['order_cart'] = array_values($_SESSION['order_cart']);
    header("Location: menu.php");
    exit();
}

// Handle Process Order (Checkout)
if(isset($_POST['process_order'])) {
    if(empty($_SESSION['order_cart'])) {
        $order_error = "No items in order!";
    } else {
        // Start transaction
        $db->beginTransaction();
        try {
            foreach($_SESSION['order_cart'] as $item) {
                // Update stock
                $update_stock = "UPDATE stock SET quantity = quantity - :quantity WHERE id = :id";
                $update_stmt = $db->prepare($update_stock);
                $update_stmt->bindParam(':quantity', $item['quantity']);
                $update_stmt->bindParam(':id', $item['stock_id']);
                $update_stmt->execute();
                
                // Record transaction
                $insert_trans = "INSERT INTO transactions (item_id, itemname, itemvalue, quantity, total_amount, user_id) 
                               VALUES (:item_id, :itemname, :itemvalue, :quantity, :total, :user_id)";
                $trans_stmt = $db->prepare($insert_trans);
                $trans_total = $item['itemvalue'] * $item['quantity'];
                $trans_stmt->bindParam(':item_id', $item['item_id']);
                $trans_stmt->bindParam(':itemname', $item['itemname']);
                $trans_stmt->bindParam(':itemvalue', $item['itemvalue']);
                $trans_stmt->bindParam(':quantity', $item['quantity']);
                $trans_stmt->bindParam(':total', $trans_total);
                $trans_stmt->bindParam(':user_id', $_SESSION['user_id']);
                $trans_stmt->execute();
            }
            
            $db->commit();
            $_SESSION['order_cart'] = [];
            $order_success = "Order processed successfully!";
        } catch(Exception $e) {
            $db->rollBack();
            $order_error = "Order failed! " . $e->getMessage();
        }
    }
}

// Get category filter
$category_filter = isset($_GET['category']) ? $_GET['category'] : '';

// Fetch products
$query = "SELECT * FROM stock";
if(!empty($category_filter)) {
    $query .= " WHERE category = :category";
}
$query .= " ORDER BY category, itemname";

$stmt = $db->prepare($query);
if(!empty($category_filter)) {
    $stmt->bindParam(':category', $category_filter);
}
$stmt->execute();
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate order total
$order_total = 0;
if(isset($_SESSION['order_cart'])) {
    foreach($_SESSION['order_cart'] as $item) {
        $order_total += $item['itemvalue'] * $item['quantity'];
    }
}

// Fetch recent transactions
$trans_query = "SELECT t.*, u.name as employee_name 
                FROM transactions t 
                LEFT JOIN users u ON t.user_id = u.id 
                ORDER BY t.transaction_date DESC 
                LIMIT 10";
$trans_stmt = $db->prepare($trans_query);
$trans_stmt->execute();
$recent_transactions = $trans_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get transaction statistics
$stats_query = "SELECT 
                    COUNT(*) as total_transactions,
                    SUM(total_amount) as total_sales,
                    DATE(transaction_date) as date
                FROM transactions 
                WHERE DATE(transaction_date) = CURDATE()";
$stats_stmt = $db->prepare($stats_query);
$stats_stmt->execute();
$today_stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menu & Order Management - Korean Mart POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <style>
        body {
            background: #f0f2f5;
        }
        
        /* Header Styles */
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 0;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .header h2 {
            margin: 0;
            font-weight: bold;
        }
        
        .user-info {
            text-align: right;
        }
        
        .user-info p {
            margin: 0;
            font-size: 1.1rem;
        }
        
        .user-info small {
            opacity: 0.9;
        }
        
        /* Navigation Buttons */
        .nav-buttons {
            background: white;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 30px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .nav-btn {
            padding: 12px 25px;
            margin: 0 10px;
            border-radius: 8px;
            transition: all 0.3s;
            font-weight: 500;
        }
        
        .nav-btn:hover {
            transform: translateY(-2px);
        }
        
        /* Card Styles */
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .card-header {
            background: white;
            border-bottom: 2px solid #f0f2f5;
            padding: 15px 20px;
        }
        
        .stat-box {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            margin-bottom: 20px;
            transition: transform 0.3s;
        }
        
        .stat-box:hover {
            transform: translateY(-5px);
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
        }
        
        .stock-badge {
            padding: 5px 10px;
            border-radius: 5px;
            font-weight: bold;
        }
        
        .stock-high {
            background-color: #d4edda;
            color: #155724;
        }
        
        .stock-medium {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .stock-low {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .btn-add-order {
            position: fixed;
            bottom: 30px;
            right: 30px;
            z-index: 1000;
            border-radius: 50%;
            width: 60px;
            height: 60px;
            font-size: 24px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.3);
        }
        
        .transaction-item {
            border-left: 3px solid #667eea;
            margin-bottom: 10px;
            padding: 10px;
            background: #f8f9fa;
            transition: transform 0.2s;
        }
        
        .transaction-item:hover {
            transform: translateX(5px);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 2px 10px rgba(102,126,234,0.4);
        }
        
        .main-content {
            padding: 0 20px 20px 20px;
        }
        
        .order-total {
            font-size: 1.5rem;
            font-weight: bold;
            color: #28a745;
        }
        
        .category-btn {
            margin: 5px;
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h2><i class="fas fa-store"></i> Korean Mart POS System</h2>
                    <small>Menu & Order Management</small>
                </div>
                <div class="col-md-6 user-info">
                    <p><i class="fas fa-user-circle"></i> Welcome, <?php echo isset($_SESSION['name']) ? $_SESSION['name'] : 'Admin'; ?></p>
                    <small><i class="fas fa-calendar-alt"></i> <?php echo date('F d, Y'); ?></small>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <div class="container">
            <!-- Navigation Buttons -->
            <div class="nav-buttons text-center">
                <a href="dashboard.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
                <a href="employees.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-users"></i> Employee
                </a>
                <a href="transactions.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-history"></i> Transaction
                </a>
                <a href="timein.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-clock"></i> Add Time In
                </a>
                <a href="menu.php" class="btn btn-primary nav-btn" style="background: rgba(102,126,234,0.8);">
                    <i class="fas fa-utensils"></i> Menu
                </a>
                <a href="../logout.php" class="btn btn-danger nav-btn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
            
            <!-- Page Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3><i class="fas fa-utensils"></i> Menu & Order Management</h3>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addProductModal">
                    <i class="fas fa-plus"></i> Add New Product
                </button>
            </div>
            
            <?php if(isset($success)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if(isset($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle"></i> <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <!-- Today's Sales Statistics -->
            <div class="row mb-4">
                <div class="col-md-4">
                    <div class="stat-box">
                        <i class="fas fa-chart-line fa-2x mb-2"></i>
                        <div class="stat-number">₱<?php echo number_format($today_stats['total_sales'] ?? 0, 2); ?></div>
                        <div>Today's Sales</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-box">
                        <i class="fas fa-receipt fa-2x mb-2"></i>
                        <div class="stat-number"><?php echo $today_stats['total_transactions'] ?? 0; ?></div>
                        <div>Today's Transactions</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-box">
                        <i class="fas fa-boxes fa-2x mb-2"></i>
                        <div class="stat-number"><?php echo count($products); ?></div>
                        <div>Total Products</div>
                    </div>
                </div>
            </div>
            
            <!-- Category Filter Buttons -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-tags"></i> Filter by Category</h5>
                </div>
                <div class="card-body">
                    <div class="btn-group flex-wrap" role="group">
                        <a href="menu.php" class="btn btn-outline-primary category-btn <?php echo empty($category_filter) ? 'active' : ''; ?>">
                            <i class="fas fa-list"></i> All
                        </a>
                        <a href="menu.php?category=noodle" class="btn btn-outline-primary category-btn <?php echo $category_filter == 'noodle' ? 'active' : ''; ?>">
                            <i class="fas fa-utensils"></i> Noodles
                        </a>
                        <a href="menu.php?category=drinks" class="btn btn-outline-primary category-btn <?php echo $category_filter == 'drinks' ? 'active' : ''; ?>">
                            <i class="fas fa-wine-bottle"></i> Drinks
                        </a>
                        <a href="menu.php?category=meals" class="btn btn-outline-primary category-btn <?php echo $category_filter == 'meals' ? 'active' : ''; ?>">
                            <i class="fas fa-utensil-spoon"></i> Meals
                        </a>
                        <a href="menu.php?category=snack" class="btn btn-outline-primary category-btn <?php echo $category_filter == 'snack' ? 'active' : ''; ?>">
                            <i class="fas fa-cookie-bite"></i> Snacks
                        </a>
                        <a href="menu.php?category=meat" class="btn btn-outline-primary category-btn <?php echo $category_filter == 'meat' ? 'active' : ''; ?>">
                            <i class="fas fa-drumstick-bite"></i> Meat
                        </a>
                    </div>
                </div>
            </div>
            
            <div class="row">
                <!-- Products Table Section -->
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-boxes"></i> Product Inventory</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="productsTable" class="table table-striped table-hover">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Item Code</th>
                                            <th>Item Name</th>
                                            <th>Category</th>
                                            <th>Price</th>
                                            <th>Quantity</th>
                                            <th>Stock Status</th>
                                            <th>Actions</th>
                                         </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach($products as $product): 
                                            $stock_class = '';
                                            if($product['quantity'] >= 50) {
                                                $stock_class = 'stock-high';
                                                $stock_text = 'High Stock';
                                            } elseif($product['quantity'] >= 10) {
                                                $stock_class = 'stock-medium';
                                                $stock_text = 'Medium Stock';
                                            } else {
                                                $stock_class = 'stock-low';
                                                $stock_text = 'Low Stock!';
                                            }
                                        ?>
                                        <tr>
                                            <td><?php echo $product['id']; ?></td>
                                            <td><code><?php echo htmlspecialchars($product['item_id']); ?></code></td>
                                            <td><?php echo htmlspecialchars($product['itemname']); ?></td>
                                            <td><?php echo ucfirst($product['category']); ?></td>
                                            <td>₱<?php echo number_format($product['itemvalue'], 2); ?></td>
                                            <td><?php echo $product['quantity']; ?></td>
                                            <td>
                                                <span class="stock-badge <?php echo $stock_class; ?>">
                                                    <?php echo $stock_text; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-success" onclick="openOrderModal(<?php echo htmlspecialchars(json_encode($product)); ?>)">
                                                    <i class="fas fa-shopping-cart"></i> Add Order
                                                </button>
                                                <button class="btn btn-sm btn-warning" onclick="editProduct(<?php echo htmlspecialchars(json_encode($product)); ?>)">
                                                    <i class="fas fa-edit"></i> Edit
                                                </button>
                                                <a href="?delete=<?php echo $product['id']; ?>" 
                                                   class="btn btn-sm btn-danger" 
                                                   onclick="return confirm('Are you sure you want to delete this product?')">
                                                    <i class="fas fa-trash"></i> Delete
                                                </a>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Right Sidebar with Transactions and Stats -->
                <div class="col-lg-4">
                    <!-- Recent Transactions -->
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="fas fa-history"></i> Recent Transactions</h5>
                            <a href="transactions.php" class="btn btn-sm btn-primary">View All</a>
                        </div>
                        <div class="card-body" style="max-height: 400px; overflow-y: auto;">
                            <?php if(empty($recent_transactions)): ?>
                                <p class="text-center text-muted">No transactions yet.</p>
                            <?php else: ?>
                                <?php foreach($recent_transactions as $trans): ?>
                                <div class="transaction-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <strong><?php echo htmlspecialchars($trans['itemname']); ?></strong>
                                            <br>
                                            <small class="text-muted">
                                                <i class="fas fa-user"></i> <?php echo htmlspecialchars($trans['employee_name'] ?? 'System'); ?>
                                                <br>
                                                <i class="fas fa-clock"></i> <?php echo date('M d, h:i A', strtotime($trans['transaction_date'])); ?>
                                            </small>
                                        </div>
                                        <div class="text-end">
                                            <span class="badge bg-success">₱<?php echo number_format($trans['total_amount'], 2); ?></span>
                                            <br>
                                            <small><?php echo $trans['quantity']; ?> pcs</small>
                                        </div>
                                    </div>
                                    <div class="mt-2">
                                        <small class="text-muted">
                                            Price: ₱<?php echo number_format($trans['itemvalue'], 2); ?> x <?php echo $trans['quantity']; ?>
                                        </small>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Quick Stats Card -->
                    <div class="card mt-3">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-chart-bar"></i> Quick Stats</h5>
                        </div>
                        <div class="card-body">
                            <?php
                            // Get top selling products
                            $top_query = "SELECT itemname, SUM(quantity) as total_sold, SUM(total_amount) as revenue 
                                         FROM transactions 
                                         WHERE DATE(transaction_date) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                                         GROUP BY itemname 
                                         ORDER BY total_sold DESC 
                                         LIMIT 5";
                            $top_stmt = $db->prepare($top_query);
                            $top_stmt->execute();
                            $top_products = $top_stmt->fetchAll(PDO::FETCH_ASSOC);
                            ?>
                            
                            <h6>Top Selling Products (Last 7 Days)</h6>
                            <?php if(empty($top_products)): ?>
                                <p class="text-muted small">No data available</p>
                            <?php else: ?>
                                <?php foreach($top_products as $top): ?>
                                <div class="mb-2">
                                    <div class="d-flex justify-content-between">
                                        <span><?php echo htmlspecialchars($top['itemname']); ?></span>
                                        <span class="badge bg-primary"><?php echo $top['total_sold']; ?> sold</span>
                                    </div>
                                    <div class="progress" style="height: 5px;">
                                        <div class="progress-bar" style="width: <?php echo min(100, ($top['total_sold'] / $top_products[0]['total_sold']) * 100); ?>%"></div>
                                    </div>
                                    <small class="text-muted">₱<?php echo number_format($top['revenue'], 2); ?></small>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            
                            <hr>
                            
                            <h6>Inventory Alert</h6>
                            <?php
                            $low_stock_query = "SELECT COUNT(*) as low_count FROM stock WHERE quantity < 10";
                            $low_stmt = $db->prepare($low_stock_query);
                            $low_stmt->execute();
                            $low_stock = $low_stmt->fetch(PDO::FETCH_ASSOC);
                            ?>
                            <div class="alert <?php echo $low_stock['low_count'] > 0 ? 'alert-warning' : 'alert-success'; ?>">
                                <i class="fas fa-exclamation-triangle"></i>
                                <?php if($low_stock['low_count'] > 0): ?>
                                    <strong><?php echo $low_stock['low_count']; ?></strong> product(s) running low on stock!
                                <?php else: ?>
                                    All products have sufficient stock!
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Floating Add Order Button -->
    <button class="btn btn-danger btn-add-order" data-bs-toggle="modal" data-bs-target="#orderCartModal">
        <i class="fas fa-shopping-cart"></i>
        <?php if(isset($_SESSION['order_cart']) && count($_SESSION['order_cart']) > 0): ?>
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                <?php echo count($_SESSION['order_cart']); ?>
            </span>
        <?php endif; ?>
    </button>
    
    <!-- Add Product Modal -->
    <div class="modal fade" id="addProductModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-plus-circle"></i> Add New Product</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label><i class="fas fa-barcode"></i> Item Code</label>
                            <input type="text" name="item_id" class="form-control" required placeholder="e.g., KIM-001">
                            <small class="text-muted">Unique identifier for the product</small>
                        </div>
                        <div class="mb-3">
                            <label><i class="fas fa-tag"></i> Item Name</label>
                            <input type="text" name="itemname" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label><i class="fas fa-folder"></i> Category</label>
                            <select name="category" class="form-control" required>
                                <option value="">Select Category</option>
                                <option value="noodle">Noodle</option>
                                <option value="drinks">Drinks</option>
                                <option value="meals">Meals</option>
                                <option value="snack">Snack</option>
                                <option value="meat">Meat</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label><i class="fas fa-money-bill"></i> Price (₱)</label>
                            <input type="number" step="0.01" name="itemvalue" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label><i class="fas fa-cubes"></i> Initial Quantity</label>
                            <input type="number" name="quantity" class="form-control" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="add_product" class="btn btn-primary">Add Product</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Edit Product Modal -->
    <div class="modal fade" id="editProductModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit"></i> Edit Product</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="id" id="edit_id">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label><i class="fas fa-barcode"></i> Item Code</label>
                            <input type="text" name="item_id" id="edit_item_id" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label><i class="fas fa-tag"></i> Item Name</label>
                            <input type="text" name="itemname" id="edit_itemname" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label><i class="fas fa-folder"></i> Category</label>
                            <select name="category" id="edit_category" class="form-control" required>
                                <option value="noodle">Noodle</option>
                                <option value="drinks">Drinks</option>
                                <option value="meals">Meals</option>
                                <option value="snack">Snack</option>
                                <option value="meat">Meat</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label><i class="fas fa-money-bill"></i> Price (₱)</label>
                            <input type="number" step="0.01" name="itemvalue" id="edit_itemvalue" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label><i class="fas fa-cubes"></i> Quantity</label>
                            <input type="number" name="quantity" id="edit_quantity" class="form-control" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_product" class="btn btn-primary">Update Product</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Order Modal (Add to Order) -->
    <div class="modal fade" id="orderModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-shopping-cart"></i> Add to Order</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <input type="hidden" name="add_to_order" value="1">
                    <input type="hidden" name="stock_id" id="order_stock_id">
                    <input type="hidden" name="item_id" id="order_item_id">
                    <input type="hidden" name="itemname" id="order_itemname">
                    <input type="hidden" name="itemvalue" id="order_itemvalue">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label><i class="fas fa-box"></i> Product</label>
                            <input type="text" id="order_product_name" class="form-control" readonly>
                        </div>
                        <div class="mb-3">
                            <label><i class="fas fa-money-bill"></i> Price (₱)</label>
                            <input type="text" id="order_product_price" class="form-control" readonly>
                        </div>
                        <div class="mb-3">
                            <label><i class="fas fa-warehouse"></i> Available Stock</label>
                            <input type="text" id="order_stock_available" class="form-control" readonly>
                        </div>
                        <div class="mb-3">
                            <label><i class="fas fa-sort-amount-up"></i> Quantity</label>
                            <input type="number" name="quantity" id="order_quantity" class="form-control" required min="1" value="1">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">Add to Order</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Order Cart Modal -->
    <div class="modal fade" id="orderCartModal" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-shopping-cart"></i> Current Order
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php if(isset($order_success)): ?>
                        <div class="alert alert-success"><?php echo $order_success; ?></div>
                    <?php endif; ?>
                    <?php if(isset($order_error)): ?>
                        <div class="alert alert-danger"><?php echo $order_error; ?></div>
                    <?php endif; ?>
                    
                    <?php if(empty($_SESSION['order_cart'])): ?>
                        <p class="text-center text-muted">No items in order. Click "Add Order" on products to add items.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Item</th>
                                        <th>Price</th>
                                        <th>Quantity</th>
                                        <th>Subtotal</th>
                                        <th>Action</th>
                                     </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($_SESSION['order_cart'] as $index => $item): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($item['itemname']); ?></td>
                                        <td>₱<?php echo number_format($item['itemvalue'], 2); ?></td>
                                        <td><?php echo $item['quantity']; ?></td>
                                        <td>₱<?php echo number_format($item['itemvalue'] * $item['quantity'], 2); ?></td>
                                        <td>
                                            <a href="?remove_order=<?php echo $index; ?>" class="btn btn-sm btn-danger">
                                                <i class="fas fa-trash"></i> Remove
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="table-active">
                                        <td colspan="3" class="text-end"><strong>Total:</strong></td>
                                        <td colspan="2"><strong class="order-total">₱<?php echo number_format($order_total, 2); ?></strong></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        
                        <form method="POST">
                            <div class="d-grid gap-2">
                                <button type="submit" name="process_order" class="btn btn-success btn-lg" onclick="return confirm('Process this order? This will update stock and record transaction.')">
                                    <i class="fas fa-check-circle"></i> Process Order
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function() {
            $('#productsTable').DataTable({
                order: [[4, 'asc']],
                pageLength: 25,
                responsive: true,
                language: {
                    search: "Search products:",
                    lengthMenu: "Show _MENU_ products per page",
                    info: "Showing _START_ to _END_ of _TOTAL_ products"
                }
            });
        });
        
        function editProduct(product) {
            $('#edit_id').val(product.id);
            $('#edit_item_id').val(product.item_id);
            $('#edit_itemname').val(product.itemname);
            $('#edit_category').val(product.category);
            $('#edit_itemvalue').val(product.itemvalue);
            $('#edit_quantity').val(product.quantity);
            $('#editProductModal').modal('show');
        }
        
        function openOrderModal(product) {
            $('#order_stock_id').val(product.id);
            $('#order_item_id').val(product.item_id);
            $('#order_itemname').val(product.itemname);
            $('#order_itemvalue').val(product.itemvalue);
            $('#order_product_name').val(product.itemname);
            $('#order_product_price').val('₱' + parseFloat(product.itemvalue).toFixed(2));
            $('#order_stock_available').val(product.quantity + ' units available');
            $('#order_quantity').val(1).attr('max', product.quantity);
            $('#orderModal').modal('show');
        }
        
        // Validate quantity on input
        $('#order_quantity').on('input', function() {
            var max = parseInt($(this).attr('max'));
            var val = parseInt($(this).val());
            if(val > max) {
                $(this).val(max);
                alert('Maximum quantity is ' + max);
            }
            if(val < 1) {
                $(this).val(1);
            }
        });
    </script>
</body>
</html>