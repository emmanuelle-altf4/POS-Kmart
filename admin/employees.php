<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

// Check if user is admin
$auth->checkRole('admin');

// Handle status update
if(isset($_POST['update_status'])) {
    $user_id = $_POST['user_id'];
    $status = $_POST['status'];
    
    $query = "UPDATE users SET status = :status WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':status', $status);
    $stmt->bindParam(':id', $user_id);
    
    if($stmt->execute()) {
        $success = "Employee status updated successfully!";
    }
}

// Fetch all employees
$query = "SELECT * FROM users WHERE role = 'employee' ORDER BY created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Management - Korean Mart POS</title>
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
        }
        
        .card-header {
            background: white;
            border-bottom: 2px solid #f0f2f5;
            padding: 20px;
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
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <div class="container">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h2><i class="fas fa-store"></i> Korean Mart POS System</h2>
                    <small>Employee Management</small>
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
            <div class="nav-buttons text-center">
                <a href="dashboard.php" class="btn btn-primary nav-btn">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>
                <a href="employees.php" class="btn btn-primary nav-btn" style="background: rgba(102,126,234,0.8);">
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
            
            <!-- Employee Management Header -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h3><i class="fas fa-users"></i> Employee Management</h3>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addEmployeeModal">
                    <i class="fas fa-plus"></i> Add New Employee
                </button>
            </div>
            
            <?php if(isset($success)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <!-- Employees Table -->
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-list"></i> Employee List</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table id="employeesTable" class="table table-striped table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Name</th>
                                    <th>Username</th>
                                    <th>Email</th>
                                    <th>Status</th>
                                    <th>Time In</th>
                                    <th>Time Out</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($employees as $employee): ?>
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
                                        <form method="POST" style="display: inline-block;">
                                            <input type="hidden" name="user_id" value="<?php echo $employee['id']; ?>">
                                            <select name="status" onchange="this.form.submit()" class="form-select form-select-sm" style="width: auto;">
                                                <option value="pending" <?php echo $employee['status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                                <option value="approve" <?php echo $employee['status'] == 'approve' ? 'selected' : ''; ?>>Approve</option>
                                                <option value="decline" <?php echo $employee['status'] == 'decline' ? 'selected' : ''; ?>>Decline</option>
                                            </select>
                                            <input type="hidden" name="update_status" value="1">
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- Statistics Cards -->
            <div class="row mt-4">
                <div class="col-md-4">
                    <div class="card">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <small class="text-muted">Total Employees</small>
                                    <h3 class="mb-0"><?php echo count($employees); ?></h3>
                                </div>
                                <div class="text-primary">
                                    <i class="fas fa-users fa-3x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <small class="text-muted">Active Employees</small>
                                    <h3 class="mb-0">
                                        <?php 
                                        $active = array_filter($employees, function($emp) {
                                            return $emp['status'] == 'approve';
                                        });
                                        echo count($active);
                                        ?>
                                    </h3>
                                </div>
                                <div class="text-success">
                                    <i class="fas fa-check-circle fa-3x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <small class="text-muted">Pending Approval</small>
                                    <h3 class="mb-0">
                                        <?php 
                                        $pending = array_filter($employees, function($emp) {
                                            return $emp['status'] == 'pending';
                                        });
                                        echo count($pending);
                                        ?>
                                    </h3>
                                </div>
                                <div class="text-warning">
                                    <i class="fas fa-clock fa-3x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Add Employee Modal -->
    <div class="modal fade" id="addEmployeeModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-user-plus"></i> Add New Employee
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="add_employee.php">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label><i class="fas fa-user"></i> Full Name</label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label><i class="fas fa-user-tag"></i> Username</label>
                            <input type="text" name="username" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label><i class="fas fa-envelope"></i> Email</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label><i class="fas fa-lock"></i> Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Add Employee
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function() {
            $('#employeesTable').DataTable({
                order: [[0, 'desc']],
                pageLength: 25,
                responsive: true,
                language: {
                    search: "Search employees:",
                    lengthMenu: "Show _MENU_ employees per page",
                    info: "Showing _START_ to _END_ of _TOTAL_ employees"
                }
            });
        });
    </script>
</body>
</html>