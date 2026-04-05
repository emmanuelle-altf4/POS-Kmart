<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

// Get database connection
$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

// Check if user is admin
$auth->checkRole('admin');

// Get statistics for dashboard
$stats = [];

// Total employees
$query = "SELECT COUNT(*) as total FROM users WHERE role = 'employee'";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['total_employees'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Total products
$query = "SELECT COUNT(*) as total FROM stock";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['total_products'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Today's transactions
$query = "SELECT COUNT(*) as total, SUM(total_amount) as sales FROM transactions WHERE DATE(transaction_date) = CURDATE()";
$stmt = $db->prepare($query);
$stmt->execute();
$today_data = $stmt->fetch(PDO::FETCH_ASSOC);
$stats['today_transactions'] = $today_data['total'] ?? 0;
$stats['today_sales'] = $today_data['sales'] ?? 0;

// Pending employees
$query = "SELECT COUNT(*) as total FROM users WHERE status = 'pending' AND role = 'employee'";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['pending_employees'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Korean Mart POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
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
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.3s;
            cursor: pointer;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.15);
        }
        
        .stat-icon {
            font-size: 2rem;
            color: #667eea;
        }
        
        .stat-value {
            font-size: 1.8rem;
            font-weight: bold;
            margin: 10px 0;
        }
        
        .section-title {
            border-left: 4px solid #667eea;
            padding-left: 15px;
            margin: 20px 0;
        }
        
        .category-card {
            background: white;
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .category-card:hover {
            transform: translateY(-5px);
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .category-card i {
            font-size: 2rem;
            margin-bottom: 10px;
        }
        
        .category-card h6 {
            margin: 0;
        }
        
        .logout-btn {
            background: #dc3545;
            color: white;
            border: none;
        }
        
        .logout-btn:hover {
            background: #c82333;
            transform: translateY(-2px);
        }
        
        .main-content {
            padding: 0 20px 20px 20px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 2px 10px rgba(102,126,234,0.4);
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
                    <small>Administrator Dashboard</small>
                </div>
                <div class="col-md-6 user-info">
                    <p><i class="fas fa-user-circle"></i> Welcome, <?php echo $_SESSION['name']; ?></p>
                    <small><i class="fas fa-calendar-alt"></i> <?php echo date('F d, Y'); ?></small>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="main-content">
        <div class="container">
           
            <div class="nav-buttons text-center">
                <a href="employees.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-users"></i> Employee
                </a>
                <a href="transactions.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-history"></i> Transaction
                </a>
                <a href="timein.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-clock"></i> Add Time In
                </a>
                <a href="menu.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-utensils"></i> Menu
                </a>
                <a href="../logout.php" class="btn btn-danger nav-btn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
            
         
            <div class="row">
                <div class="col-md-3">
                    <div class="stat-card" onclick="location.href='employees.php'">
                        <div class="d-flex justify-content-between">
                            <div>
                                <small class="text-muted">Total Employees</small>
                                <div class="stat-value"><?php echo $stats['total_employees']; ?></div>
                                <small>Active Staff Members</small>
                            </div>
                            <div class="stat-icon">
                                <i class="fas fa-users"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3">
                    <div class="stat-card" onclick="location.href='transactions.php'">
                        <div class="d-flex justify-content-between">
                            <div>
                                <small class="text-muted">Today's Transactions</small>
                                <div class="stat-value"><?php echo $stats['today_transactions']; ?></div>
                                <small>₱<?php echo number_format($stats['today_sales'], 2); ?> Sales</small>
                            </div>
                            <div class="stat-icon">
                                <i class="fas fa-receipt"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3">
                    <div class="stat-card" onclick="location.href='menu.php'">
                        <div class="d-flex justify-content-between">
                            <div>
                                <small class="text-muted">Total Products</small>
                                <div class="stat-value"><?php echo $stats['total_products']; ?></div>
                                <small>In Stock</small>
                            </div>
                            <div class="stat-icon">
                                <i class="fas fa-boxes"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-3">
                    <div class="stat-card" onclick="location.href='employees.php'">
                        <div class="d-flex justify-content-between">
                            <div>
                                <small class="text-muted">Pending Approval</small>
                                <div class="stat-value"><?php echo $stats['pending_employees']; ?></div>
                                <small>Employees Waiting</small>
                            </div>
                            <div class="stat-icon">
                                <i class="fas fa-clock"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Display Users Table (Employee List) -->
            <div class="section-title">
                <h4><i class="fas fa-users"></i> Employee List</h4>
            </div>
            
            <div class="card mb-4">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Name</th>
                                    <th>Username</th>
                                    <th>Email</th>
                                    <th>Status</th>
                                    <th>Time In</th>
                                    <th>Time Out</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $emp_query = "SELECT * FROM users WHERE role = 'employee' ORDER BY created_at DESC LIMIT 5";
                                $emp_stmt = $db->prepare($emp_query);
                                $emp_stmt->execute();
                                $employees = $emp_stmt->fetchAll(PDO::FETCH_ASSOC);
                                
                                foreach($employees as $employee):
                                ?>
                                <tr>
                                    <td><?php echo $employee['id']; ?></td>
                                    <td><?php echo htmlspecialchars($employee['name']); ?></td>
                                    <td><?php echo htmlspecialchars($employee['username']); ?></td>
                                    <td><?php echo htmlspecialchars($employee['email']); ?></td>
                                    <td>
                                        <span class="badge bg-<?php 
                                            echo $employee['status'] == 'approve' ? 'success' : 
                                                ($employee['status'] == 'pending' ? 'warning' : 'danger'); 
                                        ?>">
                                            <?php echo ucfirst($employee['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo $employee['timein'] ? date('M d, h:i A', strtotime($employee['timein'])) : '-'; ?></td>
                                    <td><?php echo $employee['timeout'] ? date('M d, h:i A', strtotime($employee['timeout'])) : '-'; ?></td>
                                    <td>
                                        <a href="employees.php" class="btn btn-sm btn-primary">Manage</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- Stock Table (Display Products) -->
            <div class="section-title">
                <h4><i class="fas fa-boxes"></i> Stock Inventory</h4>
            </div>
            
            <div class="card mb-4">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Item Code</th>
                                    <th>Item Name</th>
                                    <th>Category</th>
                                    <th>Price</th>
                                    <th>Quantity</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $stock_query = "SELECT * FROM stock ORDER BY category, itemname LIMIT 5";
                                $stock_stmt = $db->prepare($stock_query);
                                $stock_stmt->execute();
                                $stocks = $stock_stmt->fetchAll(PDO::FETCH_ASSOC);
                                
                                foreach($stocks as $stock):
                                    $stock_class = '';
                                    if($stock['quantity'] >= 50) {
                                        $stock_class = 'success';
                                        $stock_text = 'High Stock';
                                    } elseif($stock['quantity'] >= 10) {
                                        $stock_class = 'warning';
                                        $stock_text = 'Medium Stock';
                                    } else {
                                        $stock_class = 'danger';
                                        $stock_text = 'Low Stock';
                                    }
                                ?>
                                <tr>
                                    <td><?php echo $stock['id']; ?></td>
                                    <td><code><?php echo htmlspecialchars($stock['item_id']); ?></code></td>
                                    <td><?php echo htmlspecialchars($stock['itemname']); ?></td>
                                    <td><?php echo ucfirst($stock['category']); ?></td>
                                    <td>₱<?php echo number_format($stock['itemvalue'], 2); ?></td>
                                    <td><?php echo $stock['quantity']; ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo $stock_class; ?>">
                                            <?php echo $stock_text; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="menu.php" class="btn btn-sm btn-primary">Edit Stock</a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="text-center mt-3">
                        <a href="menu.php" class="btn btn-primary">View All Products & Edit Stocks</a>
                    </div>
                </div>
            </div>
            
            <!-- Category Buttons (Quick Filter) -->
            <div class="section-title">
                <h4><i class="fas fa-tags"></i> Categories</h4>
            </div>
            
            <div class="row text-center mb-4">
                <div class="col-md-2">
                    <div class="category-card" onclick="location.href='menu.php?category=noodle'">
                        <i class="fas fa-utensils"></i>
                        <h6>Noodles</h6>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="category-card" onclick="location.href='menu.php?category=drinks'">
                        <i class="fas fa-wine-bottle"></i>
                        <h6>Drinks</h6>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="category-card" onclick="location.href='menu.php?category=meals'">
                        <i class="fas fa-utensil-spoon"></i>
                        <h6>Meals</h6>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="category-card" onclick="location.href='menu.php?category=snack'">
                        <i class="fas fa-cookie-bite"></i>
                        <h6>Snacks</h6>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="category-card" onclick="location.href='menu.php?category=meat'">
                        <i class="fas fa-drumstick-bite"></i>
                        <h6>Meat</h6>
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="category-card" onclick="location.href='menu.php'">
                        <i class="fas fa-list"></i>
                        <h6>All Items</h6>
                    </div>
                </div>
            </div>
            
            <!-- Recent Transactions -->
            <div class="section-title">
                <h4><i class="fas fa-history"></i> Recent Transactions</h4>
            </div>
            
            <div class="card">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Item Name</th>
                                    <th>Quantity</th>
                                    <th>Unit Price</th>
                                    <th>Total</th>
                                    <th>Date</th>
                                    <th>Employee</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $trans_query = "SELECT t.*, u.name as employee_name 
                                               FROM transactions t 
                                               LEFT JOIN users u ON t.user_id = u.id 
                                               ORDER BY t.transaction_date DESC 
                                               LIMIT 5";
                                $trans_stmt = $db->prepare($trans_query);
                                $trans_stmt->execute();
                                $transactions = $trans_stmt->fetchAll(PDO::FETCH_ASSOC);
                                
                                foreach($transactions as $trans):
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($trans['itemname']); ?></td>
                                    <td><?php echo $trans['quantity']; ?></td>
                                    <td>₱<?php echo number_format($trans['itemvalue'], 2); ?></td>
                                    <td>₱<?php echo number_format($trans['total_amount'], 2); ?></td>
                                    <td><?php echo date('M d, h:i A', strtotime($trans['transaction_date'])); ?></td>
                                    <td><?php echo htmlspecialchars($trans['employee_name'] ?? 'System'); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="text-center mt-3">
                        <a href="transactions.php" class="btn btn-primary">View All Transactions</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>