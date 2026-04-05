<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

// Check if user is logged in
if(!$auth->isLoggedIn()) {
    header("Location: ../login.php");
    exit();
}

// Check if employee is approved
if($_SESSION['role'] != 'employee') {
    header("Location: ../admin/dashboard.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$today = date('Y-m-d');

// Check if employee has timed in today and get record ID
$check_query = "SELECT tr.*, u.timein as old_timein, u.timeout as old_timeout 
                FROM time_records tr 
                LEFT JOIN users u ON u.id = tr.user_id
                WHERE tr.user_id = :id AND tr.date = :today AND tr.status = 'active'";
$check_stmt = $db->prepare($check_query);
$check_stmt->bindParam(':id', $user_id);
$check_stmt->bindParam(':today', $today);
$check_stmt->execute();
$active_record = $check_stmt->fetch(PDO::FETCH_ASSOC);

$timed_in = ($active_record && $active_record['status'] == 'active');

// Handle Auto Time In
if(isset($_POST['timein'])) {
    $current_time = date('Y-m-d H:i:s');
    $current_date = date('Y-m-d');
    
    // Check if already timed in today
    $check_exists = "SELECT id FROM time_records WHERE user_id = :user_id AND date = :date AND status = 'active'";
    $check_exists_stmt = $db->prepare($check_exists);
    $check_exists_stmt->bindParam(':user_id', $user_id);
    $check_exists_stmt->bindParam(':date', $current_date);
    $check_exists_stmt->execute();
    
    if($check_exists_stmt->rowCount() == 0) {
        // Insert time record
        $insert_query = "INSERT INTO time_records (user_id, time_in, date, status) 
                        VALUES (:user_id, :time_in, :date, 'active')";
        $insert_stmt = $db->prepare($insert_query);
        $insert_stmt->bindParam(':user_id', $user_id);
        $insert_stmt->bindParam(':time_in', $current_time);
        $insert_stmt->bindParam(':date', $current_date);
        
        if($insert_stmt->execute()) {
            // Also update users table for backward compatibility
            $update_user = "UPDATE users SET timein = :timein WHERE id = :id";
            $update_stmt = $db->prepare($update_user);
            $update_stmt->bindParam(':timein', $current_time);
            $update_stmt->bindParam(':id', $user_id);
            $update_stmt->execute();
            
            header("Location: dashboard.php");
            exit();
        }
    }
}

// Handle Auto Time Out
if(isset($_POST['timeout'])) {
    $current_time = date('Y-m-d H:i:s');
    $current_date = date('Y-m-d');
    
    // Get active time record
    $get_record = "SELECT id, time_in FROM time_records 
                   WHERE user_id = :user_id AND date = :date AND status = 'active'";
    $get_stmt = $db->prepare($get_record);
    $get_stmt->bindParam(':user_id', $user_id);
    $get_stmt->bindParam(':date', $current_date);
    $get_stmt->execute();
    $record = $get_stmt->fetch(PDO::FETCH_ASSOC);
    
    if($record) {
        // Calculate hours worked
        $time_in = new DateTime($record['time_in']);
        $time_out = new DateTime($current_time);
        $interval = $time_in->diff($time_out);
        $hours_worked = $interval->h + ($interval->i / 60);
        
        // Update time record
        $update_record = "UPDATE time_records 
                         SET time_out = :time_out, hours_worked = :hours_worked, status = 'completed' 
                         WHERE id = :id";
        $update_stmt = $db->prepare($update_record);
        $update_stmt->bindParam(':time_out', $current_time);
        $update_stmt->bindParam(':hours_worked', $hours_worked);
        $update_stmt->bindParam(':id', $record['id']);
        
        if($update_stmt->execute()) {
            // Update users table for backward compatibility
            $update_user = "UPDATE users SET timeout = :timeout WHERE id = :id";
            $update_user_stmt = $db->prepare($update_user);
            $update_user_stmt->bindParam(':timeout', $current_time);
            $update_user_stmt->bindParam(':id', $user_id);
            $update_user_stmt->execute();
            
            header("Location: dashboard.php");
            exit();
        }
    }
}

// Handle Add to Order
session_start();
if(!isset($_SESSION['employee_cart'])) {
    $_SESSION['employee_cart'] = [];
}

if(isset($_POST['add_to_order'])) {
    $item_id = $_POST['item_id'];
    $itemname = $_POST['itemname'];
    $itemvalue = $_POST['itemvalue'];
    $quantity = $_POST['quantity'];
    $stock_id = $_POST['stock_id'];
    
    // Check stock
    $stock_query = "SELECT quantity FROM stock WHERE id = :id";
    $stock_stmt = $db->prepare($stock_query);
    $stock_stmt->bindParam(':id', $stock_id);
    $stock_stmt->execute();
    $stock = $stock_stmt->fetch(PDO::FETCH_ASSOC);
    
    if($stock['quantity'] >= $quantity) {
        $found = false;
        foreach($_SESSION['employee_cart'] as &$item) {
            if($item['stock_id'] == $stock_id) {
                $item['quantity'] += $quantity;
                $found = true;
                break;
            }
        }
        if(!$found) {
            $_SESSION['employee_cart'][] = [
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

// Handle Remove from Cart
if(isset($_GET['remove'])) {
    $index = $_GET['remove'];
    unset($_SESSION['employee_cart'][$index]);
    $_SESSION['employee_cart'] = array_values($_SESSION['employee_cart']);
    header("Location: dashboard.php");
    exit();
}

// Handle Checkout/Process Order
if(isset($_POST['checkout'])) {
    if(empty($_SESSION['employee_cart'])) {
        $order_error = "No items in order!";
    } else {
        $db->beginTransaction();
        try {
            foreach($_SESSION['employee_cart'] as $item) {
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
            $_SESSION['employee_cart'] = [];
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
$query = "SELECT * FROM stock WHERE quantity > 0";
if(!empty($category_filter)) {
    $query .= " AND category = :category";
}
$query .= " ORDER BY category, itemname";

$stmt = $db->prepare($query);
if(!empty($category_filter)) {
    $stmt->bindParam(':category', $category_filter);
}
$stmt->execute();
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate cart total
$cart_total = 0;
if(isset($_SESSION['employee_cart'])) {
    foreach($_SESSION['employee_cart'] as $item) {
        $cart_total += $item['itemvalue'] * $item['quantity'];
    }
}

// Fetch employee's recent transactions
$trans_query = "SELECT t.*, u.name as employee_name 
                FROM transactions t 
                LEFT JOIN users u ON t.user_id = u.id 
                WHERE t.user_id = :user_id
                ORDER BY t.transaction_date DESC 
                LIMIT 10";
$trans_stmt = $db->prepare($trans_query);
$trans_stmt->bindParam(':user_id', $user_id);
$trans_stmt->execute();
$recent_transactions = $trans_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get employee's time records history
$time_records_query = "SELECT * FROM time_records 
                       WHERE user_id = :user_id 
                       ORDER BY date DESC 
                       LIMIT 10";
$time_records_stmt = $db->prepare($time_records_query);
$time_records_stmt->bindParam(':user_id', $user_id);
$time_records_stmt->execute();
$time_records = $time_records_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get transaction statistics for employee
$stats_query = "SELECT 
                    COUNT(*) as total_transactions,
                    SUM(total_amount) as total_sales
                FROM transactions 
                WHERE user_id = :user_id 
                AND DATE(transaction_date) = CURDATE()";
$stats_stmt = $db->prepare($stats_query);
$stats_stmt->bindParam(':user_id', $user_id);
$stats_stmt->execute();
$today_stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Dashboard - Korean Mart POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <style>
        body {
            background: #f0f2f5;
        }
        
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
        
        .time-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .btn-time {
            padding: 10px 30px;
            font-size: 1.1rem;
        }
        
        .product-card {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            transition: transform 0.3s;
            cursor: pointer;
        }
        
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        
        .product-price {
            color: #667eea;
            font-size: 1.2rem;
            font-weight: bold;
        }
        
        .cart-item {
            background: #f8f9fa;
            padding: 10px;
            margin-bottom: 10px;
            border-radius: 5px;
        }
        
        .order-total {
            font-size: 1.5rem;
            font-weight: bold;
            color: #28a745;
        }
        
        .category-btn {
            margin: 5px;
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
        
        .stock-badge {
            padding: 5px 10px;
            border-radius: 5px;
            font-weight: bold;
        }
        
        .stock-low {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .time-record-item {
            border-left: 3px solid #28a745;
            margin-bottom: 10px;
            padding: 10px;
            background: #f8f9fa;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h2><i class="fas fa-store"></i> Korean Mart POS System</h2>
                    <small>Employee Dashboard</small>
                </div>
                <div class="col-md-6 user-info">
                    <p><i class="fas fa-user-circle"></i> Welcome, <?php echo $_SESSION['name']; ?></p>
                    <small><i class="fas fa-calendar-alt"></i> <?php echo date('F d, Y'); ?></small>
                </div>
            </div>
        </div>
    </div>
    
    <div class="main-content">
        <div class="container">
            <div class="nav-buttons text-center">
                <a href="dashboard.php" class="btn btn-primary nav-btn" style="background: rgba(102,126,234,0.8);">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
                <a href="#transactions" class="btn btn-primary nav-btn" onclick="document.getElementById('transactions').scrollIntoView({behavior: 'smooth'})">
                    <i class="fas fa-history"></i> Transaction
                </a>
                <a href="#menu" class="btn btn-primary nav-btn" onclick="document.getElementById('menu').scrollIntoView({behavior: 'smooth'})">
                    <i class="fas fa-utensils"></i> Menu
                </a>
                <a href="#timehistory" class="btn btn-primary nav-btn" onclick="document.getElementById('timehistory').scrollIntoView({behavior: 'smooth'})">
                    <i class="fas fa-clock"></i> Time History
                </a>
                <a href="../logout.php" class="btn btn-danger nav-btn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
            
            <div class="row">
                <div class="col-md-12">
                    <div class="time-card">
                        <?php if(!$timed_in): ?>
                            <h4><i class="fas fa-clock"></i> Start Your Shift</h4>
                            <p>Click the button below to record your time in</p>
                            <form method="POST" style="display: inline;">
                                <button type="submit" name="timein" class="btn btn-success btn-time">
                                    <i class="fas fa-sign-in-alt"></i> Auto Time In
                                </button>
                            </form>
                        <?php else: ?>
                            <h4><i class="fas fa-check-circle"></i> Currently Clocked In</h4>
                            <p>Time In: <strong><?php echo date('h:i A', strtotime($active_record['time_in'])); ?></strong></p>
                            <form method="POST" style="display: inline;">
                                <button type="submit" name="timeout" class="btn btn-danger btn-time">
                                    <i class="fas fa-sign-out-alt"></i> Auto Time Out
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <?php if($timed_in): ?>
                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="stat-box">
                            <i class="fas fa-chart-line fa-2x mb-2"></i>
                            <div class="stat-number">₱<?php echo number_format($today_stats['total_sales'] ?? 0, 2); ?></div>
                            <div>Today's Sales</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="stat-box">
                            <i class="fas fa-receipt fa-2x mb-2"></i>
                            <div class="stat-number"><?php echo $today_stats['total_transactions'] ?? 0; ?></div>
                            <div>Today's Transactions</div>
                        </div>
                    </div>
                </div>
                
                <div id="menu" class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-tags"></i> Categories</h5>
                    </div>
                    <div class="card-body">
                        <div class="btn-group flex-wrap" role="group">
                            <a href="dashboard.php" class="btn btn-outline-primary category-btn <?php echo empty($category_filter) ? 'active' : ''; ?>">
                                <i class="fas fa-list"></i> All Items
                            </a>
                            <a href="dashboard.php?category=noodle" class="btn btn-outline-primary category-btn <?php echo $category_filter == 'noodle' ? 'active' : ''; ?>">
                                <i class="fas fa-utensils"></i> Noodles
                            </a>
                            <a href="dashboard.php?category=drinks" class="btn btn-outline-primary category-btn <?php echo $category_filter == 'drinks' ? 'active' : ''; ?>">
                                <i class="fas fa-wine-bottle"></i> Drinks
                            </a>
                            <a href="dashboard.php?category=meals" class="btn btn-outline-primary category-btn <?php echo $category_filter == 'meals' ? 'active' : ''; ?>">
                                <i class="fas fa-utensil-spoon"></i> Meals
                            </a>
                            <a href="dashboard.php?category=snack" class="btn btn-outline-primary category-btn <?php echo $category_filter == 'snack' ? 'active' : ''; ?>">
                                <i class="fas fa-cookie-bite"></i> Snacks
                            </a>
                            <a href="dashboard.php?category=meat" class="btn btn-outline-primary category-btn <?php echo $category_filter == 'meat' ? 'active' : ''; ?>">
                                <i class="fas fa-drumstick-bite"></i> Meat
                            </a>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="col-lg-8">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-utensils"></i> Menu Items</h5>
                            </div>
                            <div class="card-body">
                                <?php if(isset($order_success)): ?>
                                    <div class="alert alert-success"><?php echo $order_success; ?></div>
                                <?php endif; ?>
                                <?php if(isset($order_error)): ?>
                                    <div class="alert alert-danger"><?php echo $order_error; ?></div>
                                <?php endif; ?>
                                
                                <div class="row">
                                    <?php foreach($products as $product): ?>
                                    <div class="col-md-4">
                                        <div class="product-card" onclick="openOrderModal(<?php echo htmlspecialchars(json_encode($product)); ?>)">
                                            <h6><?php echo htmlspecialchars($product['itemname']); ?></h6>
                                            <p class="product-price">₱<?php echo number_format($product['itemvalue'], 2); ?></p>
                                            <small class="text-muted">Stock: <?php echo $product['quantity']; ?></small>
                                            <?php if($product['quantity'] < 10): ?>
                                                <br><small class="stock-badge stock-low">Low Stock!</small>
                                            <?php endif; ?>
                                            <input type="number" id="qty_<?php echo $product['id']; ?>" class="form-control form-control-sm mt-2" placeholder="Qty" value="1" min="1" max="<?php echo $product['quantity']; ?>" onclick="event.stopPropagation()">
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-lg-4">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-shopping-cart"></i> Current Order</h5>
                            </div>
                            <div class="card-body">
                                <?php if(empty($_SESSION['employee_cart'])): ?>
                                    <p class="text-center text-muted">Cart is empty</p>
                                <?php else: ?>
                                    <?php foreach($_SESSION['employee_cart'] as $index => $item): ?>
                                    <div class="cart-item">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <strong><?php echo htmlspecialchars($item['itemname']); ?></strong><br>
                                                ₱<?php echo number_format($item['itemvalue'], 2); ?> x <?php echo $item['quantity']; ?>
                                                = ₱<?php echo number_format($item['itemvalue'] * $item['quantity'], 2); ?>
                                            </div>
                                            <a href="?remove=<?php echo $index; ?>" class="btn btn-sm btn-danger">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                    
                                    <hr>
                                    <div class="text-center">
                                        <h5>Total: <span class="order-total">₱<?php echo number_format($cart_total, 2); ?></span></h5>
                                        <form method="POST">
                                            <button type="submit" name="checkout" class="btn btn-success w-100 mt-3" onclick="return confirm('Confirm checkout? This will update stock and record transaction.')">
                                                <i class="fas fa-check-circle"></i> Process Order
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div id="transactions" class="card mt-4">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-history"></i> My Transaction History</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="transactionsTable" class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Item Name</th>
                                        <th>Quantity</th>
                                        <th>Unit Price</th>
                                        <th>Total Amount</th>
                                        <th>Date & Time</th>
                                    </thead>
                                <tbody>
                                    <?php if(count($recent_transactions) > 0): ?>
                                        <?php foreach($recent_transactions as $trans): ?>
                                        <tr>
                                            <td><?php echo $trans['id']; ?></td>
                                            <td><?php echo htmlspecialchars($trans['itemname']); ?></td>
                                            <td><?php echo $trans['quantity']; ?></td>
                                            <td>₱<?php echo number_format($trans['itemvalue'], 2); ?></td>
                                            <td>₱<?php echo number_format($trans['total_amount'], 2); ?></td>
                                            <td><?php echo date('M d, Y h:i A', strtotime($trans['transaction_date'])); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted">
                                                <i class="fas fa-inbox fa-2x mb-2"></i><br>
                                                No transactions yet.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                
                <div id="timehistory" class="card mt-4">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-clock"></i> My Time Records History</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="timeRecordsTable" class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Date</th>
                                        <th>Time In</th>
                                        <th>Time Out</th>
                                        <th>Hours Worked</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(count($time_records) > 0): ?>
                                        <?php foreach($time_records as $record): ?>
                                        <tr>
                                            <td><?php echo $record['id']; ?></td>
                                            <td><?php echo date('M d, Y', strtotime($record['date'])); ?></td>
                                            <td><?php echo date('h:i A', strtotime($record['time_in'])); ?></td>
                                            <td><?php echo $record['time_out'] ? date('h:i A', strtotime($record['time_out'])) : 'Not yet'; ?></td>
                                            <td><?php echo $record['hours_worked'] ? number_format($record['hours_worked'], 2) . ' hrs' : '-'; ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $record['status'] == 'active' ? 'warning' : 'success'; ?>">
                                                    <?php echo ucfirst($record['status']); ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted">
                                                <i class="fas fa-clock fa-2x mb-2"></i><br>
                                                No time records yet. Please time in to start.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <?php if($timed_in && !empty($_SESSION['employee_cart'])): ?>
    <button class="btn btn-danger btn-add-order" data-bs-toggle="modal" data-bs-target="#orderCartModal">
        <i class="fas fa-shopping-cart"></i>
        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
            <?php echo count($_SESSION['employee_cart']); ?>
        </span>
    </button>
    <?php endif; ?>
    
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
                    <?php if(empty($_SESSION['employee_cart'])): ?>
                        <p class="text-center text-muted">No items in order.</p>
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
                                    <?php foreach($_SESSION['employee_cart'] as $index => $item): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($item['itemname']); ?></td>
                                        <td>₱<?php echo number_format($item['itemvalue'], 2); ?></td>
                                        <td><?php echo $item['quantity']; ?></td>
                                        <td>₱<?php echo number_format($item['itemvalue'] * $item['quantity'], 2); ?></td>
                                        <td>
                                            <a href="?remove=<?php echo $index; ?>" class="btn btn-sm btn-danger">
                                                <i class="fas fa-trash"></i> Remove
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="table-active">
                                        <td colspan="3" class="text-end"><strong>Total:</strong>比<td colspan="2"><strong class="order-total">₱<?php echo number_format($cart_total, 2); ?></strong>比
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        
                        <form method="POST">
                            <div class="d-grid gap-2">
                                <button type="submit" name="checkout" class="btn btn-success btn-lg" onclick="return confirm('Process this order? This will update stock and record transaction.')">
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
            $('#transactionsTable').DataTable({
                order: [[5, 'desc']],
                pageLength: 10,
                responsive: true,
                language: {
                    search: "Search transactions:",
                    lengthMenu: "Show _MENU_ transactions per page",
                    info: "Showing _START_ to _END_ of _TOTAL_ transactions"
                }
            });
            
            $('#timeRecordsTable').DataTable({
                order: [[1, 'desc']],
                pageLength: 10,
                responsive: true,
                language: {
                    search: "Search time records:",
                    lengthMenu: "Show _MENU_ records per page"
                }
            });
        });
        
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