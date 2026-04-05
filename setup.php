<?php
//for data
require_once 'config/database.php';

$database = new Database();
$db = $database->getConnection();

//autorun to
$sql = "
-- Users table
CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    role ENUM('admin', 'employee') DEFAULT 'employee',
    status ENUM('pending', 'approve', 'decline') DEFAULT 'pending',
    timein DATETIME NULL,
    timeout DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Stock table
CREATE TABLE IF NOT EXISTS stock (
    id INT PRIMARY KEY AUTO_INCREMENT,
    item_id VARCHAR(50) UNIQUE NOT NULL,
    itemname VARCHAR(100) NOT NULL,
    itemvalue DECIMAL(10,2) NOT NULL,
    quantity INT NOT NULL DEFAULT 0,
    category ENUM('noodle', 'drinks', 'meals', 'snack', 'meat') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Transactions table
CREATE TABLE IF NOT EXISTS transactions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    item_id VARCHAR(50),
    itemname VARCHAR(100) NOT NULL,
    itemvalue DECIMAL(10,2) NOT NULL,
    quantity INT NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL,
    transaction_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    user_id INT,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (item_id) REFERENCES stock(item_id) ON DELETE SET NULL
);
";

try {
    // Execute multiple queries
    $db->exec($sql);
    echo "Tables created successfully!<br>";
    
    // Check if admin exists
    $check = "SELECT COUNT(*) as count FROM users WHERE username = 'admin'";
    $stmt = $db->prepare($check);
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if($result['count'] == 0) {
        // Create admin user
        $password = password_hash('admin123', PASSWORD_DEFAULT);
        $insert = "INSERT INTO users (name, username, password, email, role, status) 
                   VALUES ('Administrator', 'admin', :password, 'admin@koreanmart.com', 'admin', 'approve')";
        $stmt = $db->prepare($insert);
        $stmt->bindParam(':password', $password);
        
        if($stmt->execute()) {
            echo "Admin user created successfully!<br>";
            echo "Username: admin<br>";
            echo "Password: admin123<br>";
        } else {
            echo "Failed to create admin user.<br>";
        }
    } else {
        echo "Admin user already exists.<br>";
    }
    
    // Insert sample products
    $sample_products = [
        ['KIM-001', 'Shin Ramyun', 85.00, 50, 'noodle'],
        ['KIM-002', 'Kimchi Ramyun', 90.00, 45, 'noodle'],
        ['KIM-003', 'Jjapaghetti', 95.00, 40, 'noodle'],
        ['KIM-004', 'Coca Cola', 45.00, 100, 'drinks'],
        ['KIM-005', 'Sprite', 45.00, 100, 'drinks'],
        ['KIM-006', 'Bibimbap', 150.00, 30, 'meals'],
        ['KIM-007', 'Kimchi Fried Rice', 120.00, 35, 'meals'],
        ['KIM-008', 'Honey Butter Chips', 65.00, 60, 'snack'],
        ['KIM-009', 'Pork Belly', 250.00, 25, 'meat'],
        ['KIM-010', 'Korean BBQ Beef', 300.00, 20, 'meat']
    ];
    
    $check_products = "SELECT COUNT(*) as count FROM stock";
    $stmt = $db->prepare($check_products);
    $stmt->execute();
    $product_count = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if($product_count['count'] == 0) {
        $insert_product = "INSERT INTO stock (item_id, itemname, itemvalue, quantity, category) 
                          VALUES (:item_id, :itemname, :itemvalue, :quantity, :category)";
        $stmt = $db->prepare($insert_product);
        
        foreach($sample_products as $product) {
            $stmt->bindParam(':item_id', $product[0]);
            $stmt->bindParam(':itemname', $product[1]);
            $stmt->bindParam(':itemvalue', $product[2]);
            $stmt->bindParam(':quantity', $product[3]);
            $stmt->bindParam(':category', $product[4]);
            $stmt->execute();
        }
        echo "Sample products added successfully!<br>";
    } else {
        echo "Products already exist.<br>";
    }
    
    echo "<br><strong>Setup completed! You can now <a href='login.php'>login to your POS system</a></strong>";
    
} catch(PDOException $e) {
    echo "Error: " . $e->getMessage() . "<br>";
    echo "Please make sure the database 'korean_mart' exists. If not, create it first.";
}
?>