<?php
// admin/delete_patient.php
session_start();
require_once '../config/database.php';

// Optional: Ensure only authorized admins can perform this action
// if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
//     header("Access Denied: 403");
//     exit;
// }

if (isset($_GET['id'])) {
    $patientId = $_GET['id'];

    try {
        // Prepare statement to delete the user from the database
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'patient'");
        $stmt->execute([$patientId]);

        // Redirect back to admin dashboard with success status
        header("Location: dashboard.php?msg=patient_deleted");
        exit;
    } catch (\PDOException $e) {
        echo "Error deleting record: " . $e->getMessage();
    }
} else {
    header("Location: dashboard.php");
    exit;
}
?>