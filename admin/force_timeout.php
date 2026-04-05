<?php
require_once '../config/database.php';
require_once '../includes/auth.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

$auth->checkRole('admin');

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $user_id = $_POST['user_id'];
    $current_time = date('Y-m-d H:i:s');
    
    $query = "UPDATE users SET timeout = :timeout WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':timeout', $current_time);
    $stmt->bindParam(':id', $user_id);
    
    $response = ['success' => $stmt->execute()];
    echo json_encode($response);
}
?>