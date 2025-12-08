<?php
session_start();
include 'db_connect.php';

// Check if user is logged in
if (!isset($_SESSION['teacher_id'])) {
    header("Location: homepage.php");
    exit();
}

if (isset($_POST['update_profile'])) {
    $teacher_id = $_SESSION['teacher_id'];
    $name = trim($_POST['name']);
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $new_password = trim($_POST['new_password']);
    $confirm_password = trim($_POST['confirm_password']);
    
    // Validation
    if (empty($name) || empty($username) || empty($email)) {
        echo "<script>alert('Name, Username, and Email are required!'); window.location.href='teacher_welcome.php';</script>";
        exit();
    }
    
    // Check if username already exists (excluding current user)
    $checkUsernameQuery = "SELECT teacher_id FROM Teachers WHERE username = ? AND teacher_id != ?";
    $checkUsernameStmt = $conn->prepare($checkUsernameQuery);
    $checkUsernameStmt->bind_param("si", $username, $teacher_id);
    $checkUsernameStmt->execute();
    $usernameResult = $checkUsernameStmt->get_result();
    
    if ($usernameResult->num_rows > 0) {
        echo "<script>alert('Username already taken! Please choose a different username.'); window.location.href='teacher_welcome.php';</script>";
        exit();
    }
    
    // Check if email already exists (excluding current user)
    $checkEmailQuery = "SELECT teacher_id FROM Teachers WHERE email = ? AND teacher_id != ?";
    $checkEmailStmt = $conn->prepare($checkEmailQuery);
    $checkEmailStmt->bind_param("si", $email, $teacher_id);
    $checkEmailStmt->execute();
    $emailResult = $checkEmailStmt->get_result();
    
    if ($emailResult->num_rows > 0) {
        echo "<script>alert('Email already in use! Please use a different email.'); window.location.href='teacher_welcome.php';</script>";
        exit();
    }
    
    // Handle password update
    if (!empty($new_password)) {
        // Check if passwords match
        if ($new_password !== $confirm_password) {
            echo "<script>alert('Passwords do not match!'); window.location.href='teacher_welcome.php';</script>";
            exit();
        }
        
        // Password strength validation
        if (strlen($new_password) < 6) {
            echo "<script>alert('Password must be at least 6 characters long!'); window.location.href='teacher_welcome.php';</script>";
            exit();
        }
        
        // Hash the new password
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        
        // Update with new password
        $updateQuery = "UPDATE Teachers SET name = ?, username = ?, email = ?, password = ? WHERE teacher_id = ?";
        $updateStmt = $conn->prepare($updateQuery);
        $updateStmt->bind_param("ssssi", $name, $username, $email, $hashed_password, $teacher_id);
    } else {
        // Update without changing password
        $updateQuery = "UPDATE Teachers SET name = ?, username = ?, email = ? WHERE teacher_id = ?";
        $updateStmt = $conn->prepare($updateQuery);
        $updateStmt->bind_param("sssi", $name, $username, $email, $teacher_id);
    }
    
    if ($updateStmt->execute()) {
        // Update session variables
        $_SESSION['name'] = $name;
        $_SESSION['username'] = $username;
        
        echo "<script>alert('Profile updated successfully!'); window.location.href='teacher_welcome.php';</script>";
    } else {
        echo "<script>alert('Failed to update profile! Please try again.'); window.location.href='teacher_welcome.php';</script>";
    }
} else {
    header("Location: teacher_welcome.php");
    exit();
}
?>