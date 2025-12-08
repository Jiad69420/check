<?php
session_start();
include 'db_connect.php';

// Check if user is logged in
if (!isset($_SESSION['UserID'])) {
    header("Location: homepage.php");
    exit();
}

// Get the logged-in user's UserID from session
$user_id = $_SESSION['UserID'];

// Fetch the account details for the logged-in user
$sql = "SELECT Users.UserID, Users.FirstName, Users.LastName, UserEmails.Email 
        FROM Users 
        JOIN UserEmails ON Users.UserID = UserEmails.UserID 
        WHERE Users.UserID = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

// Fetch the second email if it exists
$sql_email = "SELECT Email FROM UserEmails WHERE UserID = ? LIMIT 1, 1";
$stmt_email = $conn->prepare($sql_email);
$stmt_email->bind_param("i", $user_id);
$stmt_email->execute();
$result_email = $stmt_email->get_result();
$second_email = $result_email->num_rows > 0 ? $result_email->fetch_assoc()['Email'] : 'Not provided';

// Fetch the phone numbers
$sql_phone = "SELECT Phone FROM UserPhones WHERE UserID = ?";
$stmt_phone = $conn->prepare($sql_phone);
$stmt_phone->bind_param("i", $user_id);
$stmt_phone->execute();
$result_phone = $stmt_phone->get_result();
$phones = [];
while ($row = $result_phone->fetch_assoc()) {
    $phones[] = $row['Phone'];
}

// Check if user details are found
if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
} else {
    // If no result, redirect to login page
    header("Location: homepage.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Details - Lost and Found</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        /* Clean gradient background matching other pages */
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* Main container styling */
        .account-container {
            max-width: 800px;
            margin: 0 auto;
            padding: 2rem;
        }

        /* Navigation buttons - fixed at top right */
        .nav-buttons {
            position: fixed;
            top: 1rem;
            right: 1rem;
            z-index: 1000;
        }

        .nav-btn {
            background: white;
            color: #333;
            border: none;
            border-radius: 25px;
            padding: 0.5rem 1rem;
            margin: 0.2rem;
            font-size: 0.9rem;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .nav-btn:hover {
            background: #f8f9fa;
            transform: translateY(-1px);
            color: #333;
        }

        /* Header card */
        .account-header {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        .account-header h3 {
            color: #333;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .account-header p {
            color: #666;
            margin: 0;
        }

        /* Account details card */
        .details-card {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }

        /* Custom table styling */
        .account-table {
            margin-bottom: 0;
        }

        .account-table th {
            background: #f8f9fa;
            color: #495057;
            font-weight: 600;
            padding: 1rem;
            border: none;
            width: 30%;
        }

        .account-table td {
            padding: 1rem;
            border: none;
            color: #6c757d;
        }

        .account-table tr {
            border-bottom: 1px solid #e9ecef;
        }

        .account-table tr:last-child {
            border-bottom: none;
        }

        /* Action buttons */
        .action-buttons {
            background: white;
            border-radius: 15px;
            padding: 2rem;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .btn-action {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            border-radius: 10px;
            padding: 0.75rem 2rem;
            font-weight: 500;
            color: white;
            margin: 0.5rem;
            text-decoration: none;
            display: inline-block;
            transition: all 0.3s ease;
        }

        .btn-action:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
            color: white;
        }

        .btn-secondary-action {
            background: #6c757d;
            border: none;
            border-radius: 10px;
            padding: 0.75rem 2rem;
            font-weight: 500;
            color: white;
            margin: 0.5rem;
            text-decoration: none;
            display: inline-block;
            transition: all 0.3s ease;
        }

        .btn-secondary-action:hover {
            background: #5a6268;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(108, 117, 125, 0.4);
            color: white;
        }

        /* User ID highlight */
        .user-id-highlight {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.9rem;
        }

        /* Status indicators */
        .status-active {
            color: #28a745;
            font-weight: 600;
        }

        .status-not-provided {
            color: #6c757d;
            font-style: italic;
        }

        /* Responsive design */
        @media (max-width: 768px) {
            .account-container {
                padding: 1rem;
            }
            
            .nav-buttons {
                position: relative;
                top: 0;
                right: 0;
                text-align: center;
                margin-bottom: 1rem;
            }
            
            .account-header, .details-card, .action-buttons {
                padding: 1.5rem;
            }
            
            .account-table th,
            .account-table td {
                padding: 0.75rem;
                font-size: 0.9rem;
            }
            
            .btn-action,
            .btn-secondary-action {
                display: block;
                width: 100%;
                margin: 0.5rem 0;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation buttons -->
    <div class="nav-buttons">
        <a href="postpage.php" class="btn nav-btn">Dashboard</a>
        <a href="see_messages.php" class="btn nav-btn">Messages</a>
        <a href="about.php" class="btn nav-btn">About</a>
        <a href="logout.php" class="btn nav-btn">Logout</a>
    </div>

    <div class="account-container">
        <!-- Account header -->
        <div class="account-header">
            <h3>My Account Details</h3>
            <p>View and manage your profile information</p>
        </div>

        <!-- Account details card -->
        <div class="details-card">
            <table class="table account-table">
                <tr>
                    <th>👤 User ID</th>
                    <td><span class="user-id-highlight"><?= htmlspecialchars($row['UserID']) ?></span></td>
                </tr>
                <tr>
                    <th>📝 First Name</th>
                    <td><?= htmlspecialchars($row['FirstName']) ?></td>
                </tr>
                <tr>
                    <th>📝 Last Name</th>
                    <td><?= htmlspecialchars($row['LastName']) ?></td>
                </tr>
                <tr>
                    <th>📧 Primary Email</th>
                    <td><?= htmlspecialchars($row['Email']) ?></td>
                </tr>
                <tr>
                    <th>📧 Secondary Email</th>
                    <td class="<?= $second_email === 'Not provided' ? 'status-not-provided' : '' ?>">
                        <?= htmlspecialchars($second_email) ?>
                    </td>
                </tr>
                <tr>
                    <th>📱 Primary Phone</th>
                    <td class="<?= !isset($phones[0]) ? 'status-not-provided' : '' ?>">
                        <?= isset($phones[0]) ? htmlspecialchars($phones[0]) : 'Not provided' ?>
                    </td>
                </tr>
                <tr>
                    <th>📱 Secondary Phone</th>
                    <td class="<?= !isset($phones[1]) ? 'status-not-provided' : '' ?>">
                        <?= isset($phones[1]) ? htmlspecialchars($phones[1]) : 'Not provided' ?>
                    </td>
                </tr>
                <tr>
                    <th>✅ Account Status</th>
                    <td><span class="status-active">Active</span></td>
                </tr>
            </table>
        </div>

        <!-- Action buttons -->
        <div class="action-buttons">
            <a href="update_account.php" class="btn-action">
                ✏️ Update Account Information
            </a>
            <a href="postpage.php" class="btn-secondary-action">
                🏠 Back to Dashboard
            </a>
        </div>
    </div>

    <!-- Bootstrap 5 JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>