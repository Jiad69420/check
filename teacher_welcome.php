<?php
session_start();
include 'db_connect.php';

if (!isset($_SESSION['teacher_id'])) {
    header("Location: homepage.php");
    exit();
}

$teacher_id = $_SESSION['teacher_id'];

/* -------------------------------
   🗑️ Handle PDF Deletion
--------------------------------*/
if (isset($_POST['delete_pdf'])) {
    $pdf_id = $_POST['pdf_id'];
    
    // First, get the file path
    $getPathQuery = "SELECT path FROM UploadedPDFs WHERE pdf_id = ? AND teacher_id = ?";
    $getPathStmt = $conn->prepare($getPathQuery);
    $getPathStmt->bind_param("ii", $pdf_id, $teacher_id);
    $getPathStmt->execute();
    $pathResult = $getPathStmt->get_result()->fetch_assoc();
    
    if ($pathResult) {
        $filePath = $pathResult['path'];
        
        // Delete from database
        $deleteQuery = "DELETE FROM UploadedPDFs WHERE pdf_id = ? AND teacher_id = ?";
        $deleteStmt = $conn->prepare($deleteQuery);
        $deleteStmt->bind_param("ii", $pdf_id, $teacher_id);
        
        if ($deleteStmt->execute()) {
            // Delete physical file
            if (file_exists($filePath)) {
                unlink($filePath);
            }
            echo "<script>alert('PDF deleted successfully!'); window.location.href='teacher_welcome.php';</script>";
        } else {
            echo "<script>alert('Failed to delete PDF!'); window.location.href='teacher_welcome.php';</script>";
        }
    }
}

/* -------------------------------
   📤 Handle Multiple PDF Uploads
--------------------------------*/
if (isset($_POST['upload_pdf'])) {
    $uploadDir = "uploads/";

    // Create folder if not exists
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $successCount = 0;
    $errorCount = 0;

    // Loop through multiple uploaded files
    foreach ($_FILES['pdf_files']['name'] as $key => $name) {
        $tmpName = $_FILES['pdf_files']['tmp_name'][$key];
        $error   = $_FILES['pdf_files']['error'][$key];
        $size    = $_FILES['pdf_files']['size'][$key];

        if ($error === 0 && $size > 0) {
            $fileExt = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($fileExt === "pdf") {
                $newName = uniqid() . "_" . basename($name);
                $targetPath = $uploadDir . $newName;

                if (move_uploaded_file($tmpName, $targetPath)) {
                    // Calculate file hash for duplicate detection
                    $fileHash = md5_file($targetPath);
                    
                    // Insert record in DB with additional fields
                    $query = "INSERT INTO UploadedPDFs (teacher_id, name, original_name, path, file_size, file_hash, upload_time, status)
                              VALUES (?, ?, ?, ?, ?, ?, NOW(), 'active')";
                    $stmt = $conn->prepare($query);
                    $stmt->bind_param("isssis", $teacher_id, $name, $name, $targetPath, $size, $fileHash);
                    
                    if ($stmt->execute()) {
                        $successCount++;
                    } else {
                        $errorCount++;
                    }
                } else {
                    $errorCount++;
                }
            }
        }
    }

    echo "<script>alert('Upload complete! Success: $successCount, Failed: $errorCount'); window.location.href='teacher_welcome.php';</script>";
}

/* -------------------------------
   📄 Fetch Teacher Details
--------------------------------*/
$teacherQuery = "SELECT * FROM Teachers WHERE teacher_id = ?";
$teacherStmt = $conn->prepare($teacherQuery);
$teacherStmt->bind_param("i", $teacher_id);
$teacherStmt->execute();
$teacherData = $teacherStmt->get_result()->fetch_assoc();

/* -------------------------------
   📊 Fetch Statistics
--------------------------------*/
// Total PDFs (only active ones)
$totalQuery = "SELECT COUNT(*) as total FROM UploadedPDFs WHERE teacher_id = ? AND (status = 'active' OR status IS NULL)";
$totalStmt = $conn->prepare($totalQuery);
$totalStmt->bind_param("i", $teacher_id);
$totalStmt->execute();
$totalResult = $totalStmt->get_result()->fetch_assoc();
$totalPDFs = $totalResult['total'];

// Total Comparisons
$comparisonQuery = "SELECT COUNT(*) as total FROM Comparisons WHERE teacher_id = ?";
$comparisonStmt = $conn->prepare($comparisonQuery);
$comparisonStmt->bind_param("i", $teacher_id);
$comparisonStmt->execute();
$comparisonResult = $comparisonStmt->get_result()->fetch_assoc();
$totalComparisons = $comparisonResult['total'];

/* -------------------------------
   📄 Fetch Uploaded PDFs
--------------------------------*/
$query = "SELECT * FROM UploadedPDFs WHERE teacher_id = ? AND (status = 'active' OR status IS NULL) ORDER BY upload_time DESC";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Dashboard - IntegrityCheck</title>
    <script src="https://cdn.tailwindcss.com"></script>
    
    <!-- DataTables CSS -->
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.11.5/css/jquery.dataTables.min.css">
    
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    
    <!-- DataTables JS -->
    <script type="text/javascript" charset="utf8" src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>

    <style>
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .fade-in {
            animation: fadeIn 0.6s ease-out;
        }
        
        /* DataTables Custom Styling */
        .dataTables_wrapper .dataTables_length select,
        .dataTables_wrapper .dataTables_filter input {
            border: 1px solid #e5e7eb;
            border-radius: 0.5rem;
            padding: 0.5rem;
        }
        
        .dataTables_wrapper .dataTables_paginate .paginate_button {
            border-radius: 0.375rem;
            padding: 0.5rem 1rem;
            margin: 0 0.25rem;
        }
        
        .dataTables_wrapper .dataTables_paginate .paginate_button.current {
            background: #3b82f6 !important;
            color: white !important;
            border: none;
        }

        .upload-area {
            border: 2px dashed #cbd5e1;
            transition: all 0.3s ease;
        }
        
        .upload-area:hover {
            border-color: #3b82f6;
            background-color: #eff6ff;
        }

        .stat-card {
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 9999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0, 0, 0, 0.5);
            animation: fadeIn 0.3s ease;
        }

        .modal-content {
            background-color: #fff;
            margin: 5% auto;
            padding: 0;
            border-radius: 1rem;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .close-modal {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            transition: color 0.3s;
        }

        .close-modal:hover,
        .close-modal:focus {
            color: #000;
        }
    </style>

    <script>
        $(document).ready(function() {
            $('#pdfTable').DataTable({
                "pageLength": 10,
                "order": [[1, "desc"]],
                "language": {
                    "lengthMenu": "Show _MENU_ entries",
                    "search": "Search:",
                    "info": "Showing _START_ to _END_ of _TOTAL_ entries",
                    "paginate": {
                        "previous": "Previous",
                        "next": "Next"
                    }
                }
            });
        });

        // Modal Functions
        function openProfileModal() {
            console.log('Opening profile modal');
            document.getElementById('profileModal').style.display = 'block';
            document.getElementById('viewMode').style.display = 'block';
            document.getElementById('editMode').style.display = 'none';
        }

        function closeProfileModal() {
            console.log('Closing profile modal');
            document.getElementById('profileModal').style.display = 'none';
            cancelEdit();
        }

        function enableEditMode() {
            console.log('Enabling edit mode');
            document.getElementById('viewMode').style.display = 'none';
            document.getElementById('editMode').style.display = 'block';
        }

        function cancelEdit() {
            console.log('Canceling edit');
            document.getElementById('editMode').style.display = 'none';
            document.getElementById('viewMode').style.display = 'block';
        }

        // Delete Confirmation
        function confirmDelete(pdfId, fileName) {
            if (confirm('Are you sure you want to delete "' + fileName + '"? This action cannot be undone.')) {
                document.getElementById('delete_pdf_id').value = pdfId;
                document.getElementById('deleteForm').submit();
            }
        }

        // Validate PDF count before comparing
        function validateCompare() {
            const totalPDFs = <?= $totalPDFs ?>;
            if (totalPDFs < 2) {
                alert('Please upload at least 2 PDF files before comparing documents.');
                return false;
            }
            window.location.href = 'compare_pdfs.php';
            return false;
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('profileModal');
            if (event.target == modal) {
                modal.style.display = 'none';
            }
        }
    </script>
</head>
<body class="bg-gray-50 min-h-screen">
    
    <!-- Hidden Delete Form -->
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="delete_pdf" value="1">
        <input type="hidden" id="delete_pdf_id" name="pdf_id" value="">
    </form>

    <!-- Header -->
    <header class="bg-white border-b border-gray-200 shadow-sm sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-6 py-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="bg-blue-500 p-2 rounded-lg">
                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-xl font-bold text-gray-800">IntegrityCheck</h1>
                        <p class="text-xs text-gray-500">Advanced Plagiarism Detection</p>
                    </div>
                </div>
                
                <div class="flex items-center gap-4">
                    <button onclick="openProfileModal()" class="flex items-center gap-3 px-4 py-2 bg-gray-100 hover:bg-gray-200 rounded-lg transition cursor-pointer">
                        <svg class="w-5 h-5 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                        </svg>
                        <span class="text-sm font-medium text-gray-700"><?= htmlspecialchars($_SESSION['name']) ?></span>
                    </button>
                    <a href="homepage.php" class="px-4 py-2 bg-red-500 hover:bg-red-600 text-white rounded-lg font-medium transition flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                        </svg>
                        Logout
                    </a>
                </div>
            </div>
        </div>
    </header>

    <!-- Profile Modal -->
    <div id="profileModal" class="modal">
        <div class="modal-content" style="max-width: 600px;">
            <!-- Modal Header -->
            <div class="bg-gradient-to-r from-blue-500 to-blue-600 p-6 rounded-t-xl">
                <div class="flex items-center justify-between">
                    <h2 class="text-2xl font-bold text-white">Profile Details</h2>
                    <span class="close-modal text-white" onclick="closeProfileModal()">&times;</span>
                </div>
            </div>

            <!-- Modal Body -->
            <div class="p-6">
                <div class="flex flex-col items-center mb-6">
                    <div class="bg-blue-100 p-6 rounded-full mb-4">
                        <svg class="w-16 h-16 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                        </svg>
                    </div>
                    <h3 class="text-xl font-bold text-gray-800"><?= htmlspecialchars($teacherData['name']) ?></h3>
                    <p class="text-sm text-gray-500">Teacher Account</p>
                </div>

                <!-- View Mode -->
                <div id="viewMode" class="space-y-4">
                    <div class="flex items-start gap-3 p-4 bg-blue-50 rounded-lg">
                        <div class="bg-blue-100 p-2 rounded-lg">
                            <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                            </svg>
                        </div>
                        <div class="flex-1">
                            <p class="text-xs text-gray-500 font-medium">Full Name</p>
                            <p class="text-sm font-semibold text-gray-800"><?= htmlspecialchars($teacherData['name']) ?></p>
                        </div>
                    </div>

                    <div class="flex items-start gap-3 p-4 bg-purple-50 rounded-lg">
                        <div class="bg-purple-100 p-2 rounded-lg">
                            <svg class="w-5 h-5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                            </svg>
                        </div>
                        <div class="flex-1">
                            <p class="text-xs text-gray-500 font-medium">Username</p>
                            <p class="text-sm font-semibold text-gray-800"><?= htmlspecialchars($teacherData['username']) ?></p>
                        </div>
                    </div>

                    <div class="flex items-start gap-3 p-4 bg-green-50 rounded-lg">
                        <div class="bg-green-100 p-2 rounded-lg">
                            <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                            </svg>
                        </div>
                        <div class="flex-1">
                            <p class="text-xs text-gray-500 font-medium">Email Address</p>
                            <p class="text-sm font-semibold text-gray-800"><?= htmlspecialchars($teacherData['email']) ?></p>
                        </div>
                    </div>

                    <div class="flex items-start gap-3 p-4 bg-red-50 rounded-lg">
                        <div class="bg-red-100 p-2 rounded-lg">
                            <svg class="w-5 h-5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                            </svg>
                        </div>
                        <div class="flex-1">
                            <p class="text-xs text-gray-500 font-medium">Password</p>
                            <p class="text-sm font-semibold text-gray-800">••••••••</p>
                        </div>
                    </div>

                    <div class="flex items-start gap-3 p-4 bg-indigo-50 rounded-lg">
                        <div class="bg-indigo-100 p-2 rounded-lg">
                            <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path>
                            </svg>
                        </div>
                        <div class="flex-1">
                            <p class="text-xs text-gray-500 font-medium">Teacher ID</p>
                            <p class="text-sm font-semibold text-gray-800">#<?= htmlspecialchars($teacherData['teacher_id']) ?></p>
                        </div>
                    </div>

                    <div class="flex gap-3 mt-6">
                        <button onclick="enableEditMode()" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 rounded-lg transition flex items-center justify-center gap-2">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                            </svg>
                            Edit Profile
                        </button>
                        <button onclick="closeProfileModal()" class="flex-1 bg-gray-200 hover:bg-gray-300 text-gray-800 font-semibold py-3 rounded-lg transition">
                            Close
                        </button>
                    </div>
                </div>

                <!-- Edit Mode -->
                <div id="editMode" style="display: none;">
                    <form method="POST" action="update_profile.php" class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Full Name</label>
                            <input type="text" name="name" value="<?= htmlspecialchars($teacherData['name']) ?>" required class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Username</label>
                            <input type="text" name="username" value="<?= htmlspecialchars($teacherData['username']) ?>" required class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Email Address</label>
                            <input type="email" name="email" value="<?= htmlspecialchars($teacherData['email']) ?>" required class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">New Password (Leave blank to keep current)</label>
                            <input type="password" name="new_password" placeholder="Enter new password" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Confirm New Password</label>
                            <input type="password" name="confirm_password" placeholder="Confirm new password" class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none">
                        </div>

                        <div class="flex gap-3 mt-6">
                            <button type="submit" name="update_profile" class="flex-1 bg-green-600 hover:bg-green-700 text-white font-semibold py-3 rounded-lg transition flex items-center justify-center gap-2">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                                Save Changes
                            </button>
                            <button type="button" onclick="cancelEdit()" class="flex-1 bg-gray-200 hover:bg-gray-300 text-gray-800 font-semibold py-3 rounded-lg transition">
                                Cancel
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="max-w-7xl mx-auto px-6 py-8">
        
        <!-- Welcome Section -->
        <div class="fade-in mb-8">
            <h2 class="text-3xl font-bold text-gray-800 mb-2">Welcome back, <?= htmlspecialchars($_SESSION['name']) ?>!</h2>
            <p class="text-gray-600">Manage and analyze your uploaded documents</p>
        </div>

        <!-- Statistics Cards -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8 fade-in">
            
            <div class="stat-card bg-gradient-to-br from-blue-500 to-blue-600 rounded-xl p-6 text-white">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-blue-100 text-sm font-medium mb-1">Total Documents</p>
                        <h3 class="text-3xl font-bold"><?= $totalPDFs ?></h3>
                    </div>
                    <div class="bg-white bg-opacity-20 p-3 rounded-lg">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                    </div>
                </div>
            </div>

            <div class="stat-card bg-gradient-to-br from-green-500 to-green-600 rounded-xl p-6 text-white">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-green-100 text-sm font-medium mb-1">Total Comparisons</p>
                        <h3 class="text-3xl font-bold"><?= $totalComparisons ?></h3>
                    </div>
                    <div class="bg-white bg-opacity-20 p-3 rounded-lg">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                        </svg>
                    </div>
                </div>
            </div>

            <div class="stat-card bg-gradient-to-br from-purple-500 to-purple-600 rounded-xl p-6 text-white">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-purple-100 text-sm font-medium mb-1">Account Status</p>
                        <h3 class="text-2xl font-bold">Active</h3>
                    </div>
                    <div class="bg-white bg-opacity-20 p-3 rounded-lg">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                </div>
            </div>
        </div>

        <!-- Upload Section -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 mb-8 fade-in">
            <div class="flex items-center gap-3 mb-4">
                <div class="bg-blue-100 p-2 rounded-lg">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path>
                    </svg>
                </div>
                <div>
                    <h3 class="text-xl font-bold text-gray-800">Upload New Documents</h3>
                    <p class="text-sm text-gray-600">Select one or multiple PDF files to upload</p>
                </div>
            </div>
            
            <form method="POST" enctype="multipart/form-data">
                <div class="upload-area rounded-lg p-8 text-center mb-4">
                    <svg class="w-12 h-12 text-gray-400 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path>
                    </svg>
                    <label for="pdf_files" class="cursor-pointer">
                        <span class="text-blue-600 font-medium hover:text-blue-700">Click to upload</span>
                        <span class="text-gray-600"> or drag and drop</span>
                    </label>
                    <p class="text-xs text-gray-500 mt-2">PDF files only (multiple files supported)</p>
                    <input type="file" id="pdf_files" name="pdf_files[]" class="hidden" accept=".pdf" multiple required onchange="displayFileNames(this)">
                </div>
                
                <div id="fileList" class="mb-4 text-sm text-gray-600"></div>
                
                <button type="submit" name="upload_pdf" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 rounded-lg transition duration-200 flex items-center justify-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path>
                    </svg>
                    Upload Documents
                </button>
            </form>
        </div>

        <!-- Uploaded PDFs Table -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 fade-in">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center gap-3">
                    <div class="bg-green-100 p-2 rounded-lg">
                        <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-xl font-bold text-gray-800">Your Uploaded Documents</h3>
                        <p class="text-sm text-gray-600">View and manage all your PDF files</p>
                    </div>
                </div>
                
                <button onclick="validateCompare()" class="px-6 py-3 bg-green-600 hover:bg-green-700 text-white rounded-lg font-medium transition flex items-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path>
                    </svg>
                    Compare Documents
                </button>
            </div>
            
            <div class="overflow-x-auto">
                <table id="pdfTable" class="display w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">File Name</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Uploaded At</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Action</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <tr class="hover:bg-gray-50 transition">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="flex-shrink-0 h-10 w-10 bg-red-100 rounded-lg flex items-center justify-center">
                                            <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                                            </svg>
                                        </div>
                                        <div class="ml-4">
                                            <div class="text-sm font-medium text-gray-900"><?= htmlspecialchars($row['name']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="text-sm text-gray-600"><?= htmlspecialchars($row['upload_time']) ?></span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <a href="<?= htmlspecialchars($row['path']) ?>" target="_blank" class="inline-flex items-center px-4 py-2 bg-blue-100 hover:bg-blue-200 text-blue-700 rounded-lg font-medium transition text-sm gap-2">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                            </svg>
                                            View
                                        </a>
                                        <button onclick="confirmDelete(<?= $row['pdf_id'] ?>, '<?= htmlspecialchars($row['name'], ENT_QUOTES) ?>')" class="inline-flex items-center px-4 py-2 bg-red-100 hover:bg-red-200 text-red-700 rounded-lg font-medium transition text-sm gap-2">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                            </svg>
                                            Delete
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        function displayFileNames(input) {
            const fileList = document.getElementById('fileList');
            if (input.files.length > 0) {
                let fileNames = '<p class="font-medium mb-2">Selected files (' + input.files.length + '):</p><ul class="list-disc list-inside max-h-40 overflow-y-auto">';
                for (let i = 0; i < input.files.length; i++) {
                    fileNames += '<li>' + input.files[i].name + '</li>';
                }
                fileNames += '</ul>';
                fileList.innerHTML = fileNames;
            } else {
                fileList.innerHTML = '';
            }
        }
    </script>
</body>
</html>