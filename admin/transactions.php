<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

// Check if user is admin
$auth->checkRole('admin');

// Get filter parameters
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-30 days'));
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');
$category = isset($_GET['category']) ? $_GET['category'] : '';

// Build query - Join with stock table to get category
$query = "SELECT t.*, u.name as employee_name, s.category 
          FROM transactions t 
          LEFT JOIN users u ON t.user_id = u.id 
          LEFT JOIN stock s ON t.item_id = s.item_id 
          WHERE DATE(t.transaction_date) BETWEEN :date_from AND :date_to";

if(!empty($category)) {
    $query .= " AND s.category = :category";
}

$query .= " ORDER BY t.transaction_date DESC";

$stmt = $db->prepare($query);
$stmt->bindParam(':date_from', $date_from);
$stmt->bindParam(':date_to', $date_to);
if(!empty($category)) {
    $stmt->bindParam(':category', $category);
}
$stmt->execute();
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get totals
$total_sales = 0;
foreach($transactions as $trans) {
    $total_sales += $trans['total_amount'];
}

// Get categories for filter
$cat_query = "SELECT DISTINCT category FROM stock";
$cat_stmt = $db->prepare($cat_query);
$cat_stmt->execute();
$categories = $cat_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transaction History - Korean Mart POS</title>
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
        
        .summary-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        
        .summary-card:hover {
            transform: translateY(-5px);
        }
        
        .summary-value {
            font-size: 1.8rem;
            font-weight: bold;
            color: #667eea;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 10px 25px;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 2px 10px rgba(102,126,234,0.4);
        }
        
        .btn-secondary {
            background: #6c757d;
            border: none;
        }
        
        .btn-secondary:hover {
            transform: translateY(-2px);
            background: #5a6268;
        }
        
        .print-btn {
            margin-bottom: 0;
        }
        
        .table th {
            border-top: none;
            font-weight: 600;
            color: #495057;
        }
        
        .badge {
            padding: 5px 10px;
            font-weight: 500;
        }
        
        .main-content {
            padding: 0 20px 20px 20px;
        }
        
        /* Print Styles - Only print transaction records */
        @media print {
            /* Hide everything except the print-container */
            .header, 
            .nav-buttons, 
            .no-print, 
            .dataTables_filter, 
            .dataTables_length, 
            .dataTables_paginate,
            .print-btn,
            .summary-card,
            .card:first-of-type,
            .btn,
            footer,
            .navbar,
            .sidebar {
                display: none !important;
            }
            
            /* Show only the transaction table container */
            .print-container {
                display: block !important;
                margin: 0;
                padding: 0;
            }
            
            .print-container .card {
                box-shadow: none;
                border: 1px solid #ddd;
                margin: 0;
            }
            
            .print-container .card-header {
                background: #f8f9fa;
                border-bottom: 2px solid #000;
            }
            
            .print-container table {
                width: 100%;
                border-collapse: collapse;
            }
            
            .print-container th, 
            .print-container td {
                border: 1px solid #ddd;
                padding: 8px;
            }
            
            .print-container th {
                background-color: #f2f2f2;
                font-weight: bold;
            }
            
            body {
                background: white;
                margin: 0;
                padding: 0;
            }
            
            .main-content {
                padding: 0;
                margin: 0;
            }
            
            .container {
                max-width: 100%;
                padding: 0;
                margin: 0;
            }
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
                    <small>Transaction History</small>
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
            <!-- Navigation Buttons -->
            <div class="nav-buttons text-center no-print">
                <a href="dashboard.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
                <a href="employees.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-users"></i> Employee
                </a>
                <a href="transactions.php" class="btn btn-primary nav-btn" style="background: rgba(102,126,234,0.8);">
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
            
            <!-- Transaction Header -->
            <div class="d-flex justify-content-between align-items-center mb-4 no-print">
                <h3><i class="fas fa-history"></i> Transaction History</h3>
                <button onclick="printOnlyTransactions()" class="btn btn-secondary print-btn">
                    <i class="fas fa-print"></i> Print Transaction Records
                </button>
            </div>

            <!-- Summary Cards (Hidden when printing) -->
            <div class="row mb-4 no-print">
                <div class="col-md-3">
                    <div class="summary-card">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <small class="text-muted">Total Transactions</small>
                                <div class="summary-value"><?php echo count($transactions); ?></div>
                            </div>
                            <div class="text-primary">
                                <i class="fas fa-receipt fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="summary-card">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <small class="text-muted">Total Sales</small>
                                <div class="summary-value">₱<?php echo number_format($total_sales, 2); ?></div>
                            </div>
                            <div class="text-success">
                                <i class="fas fa-chart-line fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="summary-card">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <small class="text-muted">Date Range</small>
                                <div class="summary-value" style="font-size: 1.2rem;"><?php echo date('M d, Y', strtotime($date_from)); ?> - <?php echo date('M d, Y', strtotime($date_to)); ?></div>
                            </div>
                            <div class="text-info">
                                <i class="fas fa-calendar-alt fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="summary-card">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <small class="text-muted">Average Transaction</small>
                                <div class="summary-value">₱<?php echo count($transactions) > 0 ? number_format($total_sales / count($transactions), 2) : '0.00'; ?></div>
                            </div>
                            <div class="text-warning">
                                <i class="fas fa-calculator fa-2x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filter Form (Hidden when printing) -->
            <div class="card no-print">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-filter"></i> Filter Transactions</h5>
                </div>
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label><i class="fas fa-calendar-start"></i> Date From</label>
                            <input type="date" name="date_from" class="form-control" value="<?php echo $date_from; ?>">
                        </div>
                        <div class="col-md-3">
                            <label><i class="fas fa-calendar-end"></i> Date To</label>
                            <input type="date" name="date_to" class="form-control" value="<?php echo $date_to; ?>">
                        </div>
                        <div class="col-md-3">
                            <label><i class="fas fa-tags"></i> Category</label>
                            <select name="category" class="form-control">
                                <option value="">All Categories</option>
                                <?php foreach($categories as $cat): ?>
                                <option value="<?php echo $cat['category']; ?>" <?php echo $category == $cat['category'] ? 'selected' : ''; ?>>
                                    <?php echo ucfirst($cat['category']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label>&nbsp;</label>
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-search"></i> Apply Filter
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Transactions Table - This is what will be printed -->
            <div class="print-container" id="printArea">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-list"></i> Transaction Records</h5>
                        <small class="text-muted">Generated on: <?php echo date('F d, Y h:i A'); ?></small>
                        <br>
                        <small class="text-muted">Date Range: <?php echo date('M d, Y', strtotime($date_from)); ?> - <?php echo date('M d, Y', strtotime($date_to)); ?></small>
                        <?php if(!empty($category)): ?>
                        <br>
                        <small class="text-muted">Category: <?php echo ucfirst($category); ?></small>
                        <?php endif; ?>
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
                                        <th>Employee</th>
                                        <th>Date & Time</th>
                                     </tr>
                                </thead>
                                <tbody>
                                    <?php if(count($transactions) > 0): ?>
                                        <?php foreach($transactions as $trans): ?>
                                        <tr>
                                            <td><?php echo $trans['id']; ?></td>
                                            <td><?php echo htmlspecialchars($trans['itemname']); ?></td>
                                            <td><?php echo $trans['quantity']; ?></td>
                                            <td>₱<?php echo number_format($trans['itemvalue'], 2); ?></td>
                                            <td>₱<?php echo number_format($trans['total_amount'], 2); ?></td>
                                            <td><?php echo htmlspecialchars($trans['employee_name'] ?? 'System'); ?></td>
                                            <td><?php echo date('M d, Y h:i A', strtotime($trans['transaction_date'])); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="7" class="text-center text-muted">
                                                No transactions found for the selected period.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="table-active">
                                        <td colspan="4" class="text-end"><strong>Total Sales:</strong></td>
                                        <td colspan="3"><strong>₱<?php echo number_format($total_sales, 2); ?></strong></td>
                                    </tr>
                                    <tr class="table-active">
                                        <td colspan="4" class="text-end"><strong>Total Transactions:</strong></td>
                                        <td colspan="3"><strong><?php echo count($transactions); ?></strong></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Export Options -->
            <div class="row mt-3 no-print">
                <div class="col-md-12 text-center">
                    <button onclick="printOnlyTransactions()" class="btn btn-secondary">
                        <i class="fas fa-print"></i> Print Transaction Records
                    </button>
                    <button onclick="exportToExcel()" class="btn btn-success">
                        <i class="fas fa-file-excel"></i> Export to Excel
                    </button>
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
                order: [[6, 'desc']],
                pageLength: 25,
                responsive: true,
                language: {
                    search: "Search transactions:",
                    lengthMenu: "Show _MENU_ transactions per page",
                    info: "Showing _START_ to _END_ of _TOTAL_ transactions",
                    infoEmpty: "No transactions found",
                    zeroRecords: "No matching transactions found"
                },
                dom: 'Bfrtip',
                buttons: []
            });
        });
        
        function printOnlyTransactions() {
            // Get the print area content
            var printContent = document.getElementById('printArea').innerHTML;
            var originalContent = document.body.innerHTML;
            
            // Create a new window for printing
            var printWindow = window.open('', '_blank');
            printWindow.document.write('<html><head><title>Transaction Report</title>');
            printWindow.document.write('<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">');
            printWindow.document.write('<style>');
            printWindow.document.write('body { margin: 20px; font-family: Arial, sans-serif; }');
            printWindow.document.write('.card { border: 1px solid #ddd; }');
            printWindow.document.write('.card-header { background-color: #f8f9fa; border-bottom: 2px solid #000; }');
            printWindow.document.write('table { width: 100%; border-collapse: collapse; }');
            printWindow.document.write('th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }');
            printWindow.document.write('th { background-color: #f2f2f2; }');
            printWindow.document.write('.table-active { background-color: #f8f9fa; }');
            printWindow.document.write('@media print { body { margin: 0; } }');
            printWindow.document.write('</style>');
            printWindow.document.write('</head><body>');
            printWindow.document.write(printContent);
            printWindow.document.write('</body></html>');
            printWindow.document.close();
            
            // Wait for content to load then print
            printWindow.onload = function() {
                printWindow.print();
                printWindow.onafterprint = function() {
                    printWindow.close();
                };
            };
        }
        
        function exportToExcel() {
            // Simple export to CSV
            let table = document.getElementById('transactionsTable');
            let csv = [];
            let rows = table.querySelectorAll('tr');
            
            for (let row of rows) {
                let rowData = [];
                let cols = row.querySelectorAll('th, td');
                for (let col of cols) {
                    rowData.push('"' + col.innerText.replace(/"/g, '""') + '"');
                }
                csv.push(rowData.join(','));
            }
            
            let csvFile = new Blob([csv.join('\n')], {type: 'text/csv'});
            let downloadLink = document.createElement('a');
            downloadLink.download = 'transactions_report_' + new Date().toISOString().slice(0,19).replace(/:/g, '-') + '.csv';
            downloadLink.href = URL.createObjectURL(csvFile);
            downloadLink.click();
        }
    </script>
</body>
</html>