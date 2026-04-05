<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

// Check if user is admin
$auth->checkRole('admin');

// Get all employees with their latest time records
$query = "SELECT u.id, u.name, u.username, u.email, u.status,
          (SELECT time_in FROM time_records WHERE user_id = u.id AND status = 'active' LIMIT 1) as current_time_in,
          (SELECT id FROM time_records WHERE user_id = u.id AND status = 'active' LIMIT 1) as active_record_id
          FROM users u 
          WHERE u.role = 'employee' 
          ORDER BY u.name";
$stmt = $db->prepare($query);
$stmt->execute();
$employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all time records for history
$time_records_query = "SELECT tr.*, u.name as employee_name 
                       FROM time_records tr 
                       LEFT JOIN users u ON tr.user_id = u.id 
                       ORDER BY tr.date DESC, tr.time_in DESC 
                       LIMIT 100";
$time_records_stmt = $db->prepare($time_records_query);
$time_records_stmt->execute();
$time_records = $time_records_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$today = date('Y-m-d');
$stats_query = "SELECT 
                    COUNT(DISTINCT user_id) as present_today,
                    COUNT(*) as total_records
                FROM time_records 
                WHERE date = :today AND status = 'active'";
$stats_stmt = $db->prepare($stats_query);
$stats_stmt->bindParam(':today', $today);
$stats_stmt->execute();
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

$total_employees = count($employees);
$present_today = $stats['present_today'] ?? 0;
$absent_today = $total_employees - $present_today;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Time Management - Korean Mart POS</title>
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
        
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-value {
            font-size: 1.8rem;
            font-weight: bold;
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
        
        .btn-danger {
            background: #dc3545;
            border: none;
        }
        
        .btn-danger:hover {
            transform: translateY(-2px);
            background: #c82333;
        }
        
        .badge {
            padding: 5px 10px;
            font-weight: 500;
        }
        
        .main-content {
            padding: 0 20px 20px 20px;
        }
        
        .time-record-item {
            border-left: 3px solid #667eea;
            margin-bottom: 10px;
            padding: 10px;
            background: #f8f9fa;
        }
        
        .attendance-card {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            transition: transform 0.3s;
            border-left: 4px solid #28a745;
        }
        
        .attendance-card:hover {
            transform: translateY(-3px);
        }
        
        .table th {
            border-top: none;
            font-weight: 600;
            color: #495057;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h2><i class="fas fa-store"></i> Korean Mart POS System</h2>
                    <small>Time Management & Attendance</small>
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
                <a href="dashboard.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
                <a href="employees.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-users"></i> Employee
                </a>
                <a href="transactions.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-history"></i> Transaction
                </a>
                <a href="timein.php" class="btn btn-primary nav-btn" style="background: rgba(102,126,234,0.8);">
                    <i class="fas fa-clock"></i> Time In/Out
                </a>
                <a href="menu.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-utensils"></i> Menu
                </a>
                <a href="../logout.php" class="btn btn-danger nav-btn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
            
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3><i class="fas fa-clock"></i> Time Management</h3>
                <div class="text-muted">
                    <i class="fas fa-calendar-check"></i> <?php echo date('F d, Y'); ?>
                </div>
            </div>
            
            <div class="row mb-4">
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <small class="text-muted">Total Employees</small>
                                <div class="stat-value"><?php echo $total_employees; ?></div>
                                <small>Active Staff Members</small>
                            </div>
                            <div class="text-primary">
                                <i class="fas fa-users fa-3x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <small class="text-muted">Present Today</small>
                                <div class="stat-value text-success"><?php echo $present_today; ?></div>
                                <small>Checked In Today</small>
                            </div>
                            <div class="text-success">
                                <i class="fas fa-check-circle fa-3x"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <small class="text-muted">Absent Today</small>
                                <div class="stat-value text-danger"><?php echo $absent_today; ?></div>
                                <small>Not Checked In</small>
                            </div>
                            <div class="text-danger">
                                <i class="fas fa-times-circle fa-3x"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Current Active Employees -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-user-check"></i> Currently Clocked In</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <?php 
                        $active_count = 0;
                        foreach($employees as $employee):
                            if($employee['current_time_in']):
                                $active_count++;
                        ?>
                        <div class="col-md-4">
                            <div class="attendance-card">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <strong><i class="fas fa-user"></i> <?php echo htmlspecialchars($employee['name']); ?></strong>
                                    </div>
                                    <span class="badge bg-success">Active</span>
                                </div>
                                <hr class="my-2">
                                <div>
                                    <i class="fas fa-clock text-primary"></i> 
                                    <strong>Time In:</strong> 
                                    <?php echo date('h:i A', strtotime($employee['current_time_in'])); ?>
                                </div>
                                <div class="mt-1">
                                    <i class="fas fa-envelope text-muted"></i> 
                                    <?php echo htmlspecialchars($employee['email']); ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; endforeach; ?>
                        
                        <?php if($active_count == 0): ?>
                        <div class="col-12">
                            <p class="text-center text-muted">No employees are currently clocked in.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- All Time Records History -->
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-history"></i> All Time Records History</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table id="timeRecordsTable" class="table table-striped table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Employee Name</th>
                                    <th>Date</th>
                                    <th>Time In</th>
                                    <th>Time Out</th>
                                    <th>Hours Worked</th>
                                    <th>Status</th>
                                </thead>
                            <tbody>
                                <?php foreach($time_records as $record): ?>
                                <tr>
                                    <td><?php echo $record['id']; ?></td>
                                    <td><?php echo htmlspecialchars($record['employee_name']); ?></td>
                                    <td><?php echo date('M d, Y', strtotime($record['date'])); ?></td>
                                    <td><?php echo date('h:i A', strtotime($record['time_in'])); ?></td>
                                    <td><?php echo $record['time_out'] ? date('h:i A', strtotime($record['time_out'])) : '-'; ?></td>
                                    <td><?php echo $record['hours_worked'] ? number_format($record['hours_worked'], 2) . ' hrs' : '-'; ?></td>
                                    <td>
                                        <span class="badge bg-<?php echo $record['status'] == 'active' ? 'warning' : 'success'; ?>">
                                            <?php echo ucfirst($record['status']); ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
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
            $('#timeRecordsTable').DataTable({
                order: [[2, 'desc']],
                pageLength: 25,
                responsive: true,
                language: {
                    search: "Search records:",
                    lengthMenu: "Show _MENU_ records per page",
                    info: "Showing _START_ to _END_ of _TOTAL_ records"
                }
            });
        });
    </script>
</body>
</html>