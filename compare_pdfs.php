<?php

session_start();
include 'db_connect.php';

// Redirect if not logged in
if (!isset($_SESSION['teacher_id'])) {
    header("Location: homepage.php");
    exit();
}

$teacher_id = $_SESSION['teacher_id'];
$message = "";
$comparison_result = null;
$error_log = "";

// ✅ Fetch PDFs uploaded by this teacher
$query = "SELECT pdf_id, name, path FROM UploadedPDFs WHERE teacher_id = ? ORDER BY upload_time DESC";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$result = $stmt->get_result();

// ✅ Handle comparison form
if (isset($_POST['compare'])) {
    $resource_pdfs = $_POST['resources'] ?? [];
    $target_pdf    = $_POST['target'] ?? '';

    if (empty($resource_pdfs)) {
        $message = "<div class='bg-yellow-50 border border-yellow-200 text-yellow-800 px-4 py-3 rounded-lg text-center'>
                        <strong>⚠️ Warning:</strong> Please select at least one resource PDF.
                    </div>";
    } elseif (empty($target_pdf)) {
        $message = "<div class='bg-yellow-50 border border-yellow-200 text-yellow-800 px-4 py-3 rounded-lg text-center'>
                        <strong>⚠️ Warning:</strong> Please select a target PDF.
                    </div>";
    } else {
        // Normalize the target path
        $target_pdf = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $target_pdf);
        
        // Debug: Log the paths being checked
        $error_log .= "=== TARGET PDF DEBUG ===\n";
        $error_log .= "Target PDF received: " . $target_pdf . "\n";
        $error_log .= "Target PDF exists: " . (file_exists($target_pdf) ? "YES" : "NO") . "\n";
        $error_log .= "Target PDF is readable: " . (is_readable($target_pdf) ? "YES" : "NO") . "\n";
        $error_log .= "Target PDF realpath: " . realpath($target_pdf) . "\n\n";
        
        // Validate target PDF exists
        if (!file_exists($target_pdf)) {
            $message = "<div class='bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg text-center'>
                            <strong>❌ Error:</strong> Target PDF not found: " . htmlspecialchars(basename($target_pdf)) . "<br>
                            <small class='text-xs'>Full path checked: " . htmlspecialchars($target_pdf) . "</small>
                        </div>";
        } else {
            $target_real = realpath($target_pdf);
            
            // Validate all resource PDFs exist
            $valid_resources = [];
            $invalid_resources = [];
            
            $error_log .= "=== RESOURCE PDFs DEBUG ===\n";
            foreach ($resource_pdfs as $pdf) {
                // Normalize path
                $pdf = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $pdf);
                
                $error_log .= "Resource PDF: " . $pdf . "\n";
                $error_log .= "  - exists: " . (file_exists($pdf) ? "YES" : "NO") . "\n";
                $error_log .= "  - realpath: " . realpath($pdf) . "\n";
                
                if (file_exists($pdf)) {
                    $resource_real = realpath($pdf);
                    if ($resource_real) {
                        $valid_resources[] = $resource_real;
                        $error_log .= "  - ADDED to valid resources\n";
                    }
                } else {
                    $invalid_resources[] = basename($pdf);
                    $error_log .= "  - SKIPPED (not found)\n";
                }
                $error_log .= "\n";
            }

            if (!empty($invalid_resources)) {
                $message = "<div class='bg-yellow-50 border border-yellow-200 text-yellow-800 px-4 py-3 rounded-lg text-center'>
                                <strong>⚠️ Warning:</strong> Some resource PDFs were not found: " . 
                                htmlspecialchars(implode(', ', $invalid_resources)) . "
                            </div>";
            }

            if (!empty($valid_resources)) {
                // ✅ Python executable path - UPDATE THIS FOR YOUR SYSTEM
                // Try to detect Python automatically
                $python_paths = [
                    "C:\Users\User\AppData\Local\Programs\Python\Python313\python.exe",
                    "C:\\Program Files\\Python313\\python.exe",
                    "C:\\Program Files\\Python312\\python.exe",
                    "C:\\Program Files\\Python311\\python.exe",
                    "C:\\Python313\\python.exe",
                    "C:\\Python312\\python.exe",
                    "C:\\Python311\\python.exe",
                    "python",  // If Python is in PATH
                    "python3"  // Linux/Mac
                ];
                
                $python = null;
                foreach ($python_paths as $path) {
                    if ($path === "python" || $path === "python3") {
                        // Test if python is in PATH
                        exec("$path --version 2>&1", $output, $return_var);
                        if ($return_var === 0) {
                            $python = $path;
                            break;
                        }
                    } elseif (file_exists($path)) {
                        $python = "\"$path\"";
                        break;
                    }
                }
                
                if (!$python) {
                    $message = "<div class='bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg'>
                                    <strong>❌ Error:</strong> Python executable not found. Please install Python or update the path in compare_pdfs.php<br>
                                    <small>Searched locations: " . htmlspecialchars(implode(', ', $python_paths)) . "</small>
                                </div>";
                } else {
                    $error_log .= "=== PYTHON CONFIGURATION ===\n";
                    $error_log .= "Python executable: " . $python . "\n\n";
                    
                    // ✅ Python script path
                    $script_path = __DIR__ . DIRECTORY_SEPARATOR . "semantic_check.py";
                    $error_log .= "Script path: " . $script_path . "\n";
                    $error_log .= "Script exists: " . (file_exists($script_path) ? "YES" : "NO") . "\n\n";
                    
                    if (!file_exists($script_path)) {
                        $message = "<div class='bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg'>
                                        <strong>❌ Error:</strong> semantic_check.py not found in: " . htmlspecialchars(__DIR__) . "
                                    </div>";
                    } else {
                        // ✅ Build command with proper escaping for Windows
                        $script = escapeshellarg($script_path);
                        $target_arg = escapeshellarg($target_real);
                        $ref_args = implode(' ', array_map('escapeshellarg', $valid_resources));
                        
                        // Use 2>&1 to capture both stdout and stderr
                        $command = "$python $script $target_arg $ref_args 2>&1";
                        
                        $error_log .= "=== COMMAND EXECUTION ===\n";
                        $error_log .= "Command: " . $command . "\n\n";
                        
                        // Set working directory to script location
                        $old_dir = getcwd();
                        chdir(__DIR__);
                        
                        // ✅ Execute Python script
                        $output = shell_exec($command);
                        
                        // Restore working directory
                        chdir($old_dir);
                        
                        if ($output === null) {
                            $message = "<div class='bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg'>
                                            <strong>❌ Error:</strong> Failed to execute Python script. Possible causes:<br>
                                            <ul class='list-disc list-inside mt-2 text-sm'>
                                                <li>Python not installed correctly</li>
                                                <li>Missing Python libraries (install: pip install PyPDF2 sentence-transformers chromadb fpdf)</li>
                                                <li>Script execution permissions</li>
                                                <li>PHP shell_exec disabled on server</li>
                                            </ul>
                                        </div>";
                            $error_log .= "shell_exec returned NULL\n";
                        } else {
                            $error_log .= "=== PYTHON OUTPUT ===\n" . $output . "\n\n";
                            
                            // Check if output contains error indicators
                            if (stripos($output, 'error') !== false || 
                                stripos($output, 'traceback') !== false ||
                                stripos($output, 'exception') !== false ||
                                stripos($output, 'importerror') !== false ||
                                stripos($output, 'modulenotfounderror') !== false) {
                                
                                $message = "<div class='bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg'>
                                                <strong>❌ Python Error:</strong>
                                                <pre class='mt-2 text-xs bg-white p-3 rounded border overflow-auto max-h-60'>" . 
                                                htmlspecialchars($output) . "</pre>
                                                <div class='mt-3 text-sm'>
                                                    <strong>Common solutions:</strong>
                                                    <ul class='list-disc list-inside mt-1'>
                                                        <li>Install required libraries: <code class='bg-gray-200 px-1 rounded'>pip install PyPDF2 sentence-transformers chromadb fpdf</code></li>
                                                        <li>Check file permissions</li>
                                                        <li>Verify PDF files are not corrupted</li>
                                                    </ul>
                                                </div>
                                            </div>";
                            } else {
                                // Success - parse output for report files
                                $comparison_result = [
                                    'target' => basename($target_real),
                                    'resources' => array_map('basename', $valid_resources),
                                    'output' => $output,
                                    'timestamp' => date('Y-m-d H:i:s')
                                ];
                                
                                // Look for generated report files in the current directory
                                $report_files = [
                                    'turnitin' => 'plagiarism_report_turnitin.pdf',
                                    'detailed' => 'plagiarism_report_detailed.pdf',
                                    'json' => 'plagiarism_report_data.json'
                                ];
                                
                                $comparison_result['reports'] = [];
                                foreach ($report_files as $key => $filename) {
                                    $filepath = __DIR__ . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . $filename;
                                    if (file_exists($filepath)) {
                                        $comparison_result['reports'][$key] = $filename;
                                        $error_log .= "Report found: $filename\n";
                                    } else {
                                        $error_log .= "Report NOT found: $filename (looked in: $filepath)\n";
                                    }
                                }
                                
                                if (empty($comparison_result['reports'])) {
                                    $message = "<div class='bg-yellow-50 border border-yellow-200 text-yellow-800 px-4 py-3 rounded-lg'>
                                                    <strong>⚠️ Warning:</strong> Analysis completed but no report files were generated. Check the console output below for details.
                                                </div>";
                                } else {
                                    $message = "<div class='bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-lg text-center'>
                                                    <strong>✅ Success!</strong> Plagiarism analysis completed successfully. " . 
                                                    count($comparison_result['reports']) . " report(s) generated.
                                                </div>";
                                }
                            }
                        }
                    }
                }
            } else {
                $message = "<div class='bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-lg text-center'>
                                <strong>❌ Error:</strong> No valid resource PDFs found. Please check the file paths.
                            </div>";
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Compare PDFs - IntegrityCheck</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }
        
        .fade-in {
            animation: fadeIn 0.6s ease-out;
        }
        
        .slide-down {
            animation: slideDown 0.4s ease-out;
        }

        .select-box {
            transition: all 0.3s ease;
        }

        .select-box:focus {
            transform: scale(1.01);
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .result-card {
            transition: all 0.3s ease;
        }

        .result-card:hover {
            transform: translateX(5px);
        }
        
        .loading {
            animation: pulse 1.5s ease-in-out infinite;
        }
        
        #loadingOverlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            z-index: 9999;
            justify-content: center;
            align-items: center;
        }
        
        #loadingOverlay.active {
            display: flex;
        }
    </style>
</head>
<body class="bg-gray-50 min-h-screen">
    
    <!-- Loading Overlay -->
    <div id="loadingOverlay">
        <div class="bg-white rounded-xl p-8 text-center shadow-2xl">
            <div class="loading mb-4">
                <svg class="w-16 h-16 text-blue-600 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
            </div>
            <h3 class="text-xl font-bold text-gray-800 mb-2">Analyzing Documents...</h3>
            <p class="text-gray-600 text-sm">This may take a few minutes depending on file size</p>
            <div class="mt-4 flex items-center justify-center gap-2">
                <div class="w-2 h-2 bg-blue-600 rounded-full animate-bounce" style="animation-delay: 0s"></div>
                <div class="w-2 h-2 bg-blue-600 rounded-full animate-bounce" style="animation-delay: 0.2s"></div>
                <div class="w-2 h-2 bg-blue-600 rounded-full animate-bounce" style="animation-delay: 0.4s"></div>
            </div>
        </div>
    </div>
    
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
                    <div class="flex items-center gap-3 px-4 py-2 bg-gray-100 rounded-lg">
                        <svg class="w-5 h-5 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                        </svg>
                        <span class="text-sm font-medium text-gray-700"><?= htmlspecialchars($_SESSION['name']) ?></span>
                    </div>
                    <a href="teacher_welcome.php" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-lg font-medium transition flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path>
                        </svg>
                        Dashboard
                    </a>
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

    <!-- Main Content -->
    <div class="max-w-7xl mx-auto px-6 py-8">
        
        <!-- Page Header -->
        <div class="fade-in mb-8">
            <div class="flex items-center gap-3 mb-4">
                <a href="teacher_welcome.php" class="p-2 hover:bg-gray-200 rounded-lg transition">
                    <svg class="w-6 h-6 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                </a>
                <div>
                    <h2 class="text-3xl font-bold text-gray-800 mb-2">🔍 Compare Documents</h2>
                    <p class="text-gray-600">Advanced plagiarism detection using semantic analysis</p>
                </div>
            </div>
        </div>

        <!-- Info Banner -->
        <div class="bg-blue-50 border border-blue-200 rounded-xl p-6 mb-8 fade-in">
            <div class="flex items-start gap-4">
                <div class="bg-blue-100 p-3 rounded-lg">
                    <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div>
                    <h3 class="text-lg font-semibold text-blue-900 mb-2">How it works</h3>
                    <ul class="text-blue-800 space-y-1 text-sm">
                        <li>• Select one or more <strong>Resource PDFs</strong> (reference documents to check against)</li>
                        <li>• Select one <strong>Target PDF</strong> (the document to analyze for plagiarism)</li>
                        <li>• Our AI-powered system uses semantic analysis to detect similarities</li>
                        <li>• Results include Turnitin-style reports with color-coded highlighting</li>
                        <li>• Hold <kbd class="px-2 py-1 bg-blue-200 rounded text-xs">Ctrl</kbd> (Windows) or <kbd class="px-2 py-1 bg-blue-200 rounded text-xs">Cmd</kbd> (Mac) to select multiple resources</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Message Display -->
        <?php if (!empty($message)): ?>
            <div class="mb-8 slide-down">
                <?= $message ?>
            </div>
        <?php endif; ?>

        <!-- Comparison Form -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-8 fade-in">
            <form method="POST" class="space-y-8" id="compareForm">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    
                    <!-- Multiple Resource PDFs -->
                    <div>
                        <div class="flex items-center gap-3 mb-4">
                            <div class="bg-purple-100 p-2 rounded-lg">
                                <svg class="w-6 h-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                </svg>
                            </div>
                            <div>
                                <label class="block text-lg font-semibold text-gray-800">Resource PDFs</label>
                                <p class="text-sm text-gray-600">Reference documents (select multiple)</p>
                            </div>
                        </div>
                        
                        <select name="resources[]" id="resourceSelect" class="select-box w-full px-4 py-3 border-2 border-gray-300 rounded-lg focus:border-blue-500 focus:outline-none transition text-gray-700" multiple size="10" required>
                            <?php
                            mysqli_data_seek($result, 0);
                            while ($row = $result->fetch_assoc()) {
                                // Use the path directly from database
                                $pdf_path = $row['path'];
                                $pdf_name = htmlspecialchars($row['name']);
                                echo "<option value='" . htmlspecialchars($pdf_path) . "' class='py-2'>📄 $pdf_name</option>";
                            }
                            ?>
                        </select>
                        
                        <div class="mt-3 bg-purple-50 border border-purple-200 rounded-lg p-3">
                            <p class="text-xs text-purple-800">
                                <strong>💡 Tip:</strong> Hold <kbd class="px-2 py-1 bg-purple-200 rounded text-xs font-mono">Ctrl</kbd> or <kbd class="px-2 py-1 bg-purple-200 rounded text-xs font-mono">Cmd</kbd> and click to select multiple files
                            </p>
                        </div>
                        
                        <div id="selectedResources" class="mt-3 text-sm text-gray-600"></div>
                    </div>

                    <!-- Single Target PDF -->
                    <div>
                        <div class="flex items-center gap-3 mb-4">
                            <div class="bg-green-100 p-2 rounded-lg">
                                <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path>
                                </svg>
                            </div>
                            <div>
                                <label class="block text-lg font-semibold text-gray-800">Target PDF</label>
                                <p class="text-sm text-gray-600">Document to analyze for plagiarism</p>
                            </div>
                        </div>
                        
                        <select name="target" id="targetSelect" class="select-box w-full px-4 py-3 border-2 border-gray-300 rounded-lg focus:border-blue-500 focus:outline-none transition text-gray-700" required>
                            <option value="">-- Choose Target PDF --</option>
                            <?php
                            mysqli_data_seek($result, 0);
                            while ($row = $result->fetch_assoc()) {
                                $pdf_path = $row['path'];
                                $pdf_name = htmlspecialchars($row['name']);
                                echo "<option value='" . htmlspecialchars($pdf_path) . "' class='py-2'>🎯 $pdf_name</option>";
                            }
                            ?>
                        </select>
                        
                        <div class="mt-3 bg-green-50 border border-green-200 rounded-lg p-3">
                            <p class="text-xs text-green-800">
                                <strong>🎯 Target:</strong> This document will be checked for plagiarism against all selected resources
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Submit Button -->
                <div class="flex justify-center pt-4">
                    <button type="submit" name="compare" id="compareBtn" class="px-8 py-4 bg-gradient-to-r from-blue-600 to-blue-700 hover:from-blue-700 hover:to-blue-800 text-white rounded-lg font-semibold transition duration-200 shadow-lg hover:shadow-xl flex items-center gap-3 text-lg">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path>
                        </svg>
                        <span id="btnText">Start Plagiarism Analysis</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- ========================================================================
             RESULTS DISPLAY SECTION - THIS IS THE NEW PART
             ======================================================================== -->
        
        <?php if ($comparison_result && !empty($comparison_result['reports'])): ?>
            <div class="mt-8 fade-in">
                <div class="bg-gradient-to-r from-green-50 to-blue-50 rounded-xl shadow-lg border-2 border-green-200 overflow-hidden">
                    <!-- Header -->
                    <div class="bg-gradient-to-r from-green-600 to-blue-600 px-8 py-6">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-4">
                                <div class="bg-white p-3 rounded-lg shadow-lg">
                                    <svg class="w-8 h-8 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-2xl font-bold text-white">Analysis Complete!</h3>
                                    <p class="text-green-100 text-sm mt-1">Generated on <?= $comparison_result['timestamp'] ?></p>
                                </div>
                            </div>
                            <div class="bg-white px-4 py-2 rounded-lg shadow-lg">
                                <p class="text-sm text-gray-600">Reports Generated</p>
                                <p class="text-3xl font-bold text-green-600"><?= count($comparison_result['reports']) ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Content -->
                    <div class="p-8">
                        <!-- Analysis Summary -->
                        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 mb-6">
                            <h4 class="text-lg font-semibold text-gray-800 mb-4 flex items-center gap-2">
                                <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                </svg>
                                Analysis Summary
                            </h4>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="bg-blue-50 rounded-lg p-4 border border-blue-200">
                                    <p class="text-sm text-blue-600 font-medium mb-1">Target Document</p>
                                    <p class="text-gray-800 font-semibold">📄 <?= htmlspecialchars($comparison_result['target']) ?></p>
                                </div>
                                <div class="bg-purple-50 rounded-lg p-4 border border-purple-200">
                                    <p class="text-sm text-purple-600 font-medium mb-1">Reference Documents</p>
                                    <p class="text-gray-800 font-semibold">📚 <?= count($comparison_result['resources']) ?> file(s)</p>
                                </div>
                            </div>
                        </div>

                        <!-- Available Reports -->
                        <div class="space-y-4">
                            <h4 class="text-lg font-semibold text-gray-800 mb-4 flex items-center gap-2">
                                <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                                </svg>
                                Available Reports
                            </h4>

                            <?php if (isset($comparison_result['reports']['turnitin'])): ?>
                                <div class="result-card bg-white rounded-lg shadow-sm border-2 border-red-200 hover:border-red-400 p-6 transition">
                                    <div class="flex items-start justify-between">
                                        <div class="flex items-start gap-4 flex-1">
                                            <div class="bg-red-100 p-3 rounded-lg">
                                                <svg class="w-8 h-8 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                                </svg>
                                            </div>
                                            <div class="flex-1">
                                                <h5 class="text-xl font-bold text-gray-800 mb-2">Turnitin-Style Report</h5>
                                                <p class="text-gray-600 text-sm mb-3">Clean, color-coded plagiarism report with similarity highlighting</p>
                                                <div class="flex flex-wrap gap-2">
                                                    <span class="inline-flex items-center gap-1 px-3 py-1 bg-red-100 text-red-700 rounded-full text-xs font-medium">
                                                        <span class="w-2 h-2 bg-red-500 rounded-full"></span>
                                                        Similarity Score
                                                    </span>
                                                    <span class="inline-flex items-center gap-1 px-3 py-1 bg-yellow-100 text-yellow-700 rounded-full text-xs font-medium">
                                                        <span class="w-2 h-2 bg-yellow-500 rounded-full"></span>
                                                        Color Coded
                                                    </span>
                                                    <span class="inline-flex items-center gap-1 px-3 py-1 bg-green-100 text-green-700 rounded-full text-xs font-medium">
                                                        <span class="w-2 h-2 bg-green-500 rounded-full"></span>
                                                        Professional
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="flex flex-col gap-2">
                                            <a href="uploads/<?= htmlspecialchars($comparison_result['reports']['turnitin']) ?>" 
                                               target="_blank"
                                               class="px-6 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-medium transition flex items-center gap-2 whitespace-nowrap">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                                </svg>
                                                View Report
                                            </a>
                                            <a href="uploads/<?= htmlspecialchars($comparison_result['reports']['turnitin']) ?>" 
                                               download
                                               class="px-6 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg font-medium transition flex items-center gap-2 whitespace-nowrap">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                                                </svg>
                                                Download
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (isset($comparison_result['reports']['detailed'])): ?>
                                <div class="result-card bg-white rounded-lg shadow-sm border-2 border-blue-200 hover:border-blue-400 p-6 transition">
                                    <div class="flex items-start justify-between">
                                        <div class="flex items-start gap-4 flex-1">
                                            <div class="bg-blue-100 p-3 rounded-lg">
                                                <svg class="w-8 h-8 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                                </svg>
                                            </div>
                                            <div class="flex-1">
                                                <h5 class="text-xl font-bold text-gray-800 mb-2">Detailed Analysis Report</h5>
                                                <p class="text-gray-600 text-sm mb-3">Comprehensive breakdown with match locations, sources, and confidence scores</p>
                                                <div class="flex flex-wrap gap-2">
                                                    <span class="inline-flex items-center gap-1 px-3 py-1 bg-blue-100 text-blue-700 rounded-full text-xs font-medium">
                                                        <span class="w-2 h-2 bg-blue-500 rounded-full"></span>
                                                        Match Details
                                                    </span>
                                                    <span class="inline-flex items-center gap-1 px-3 py-1 bg-purple-100 text-purple-700 rounded-full text-xs font-medium">
                                                        <span class="w-2 h-2 bg-purple-500 rounded-full"></span>
                                                        Source Citations
                                                    </span>
                                                    <span class="inline-flex items-center gap-1 px-3 py-1 bg-indigo-100 text-indigo-700 rounded-full text-xs font-medium">
                                                        <span class="w-2 h-2 bg-indigo-500 rounded-full"></span>
                                                        Confidence Scores
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="flex flex-col gap-2">
                                            <a href="uploads/<?= htmlspecialchars($comparison_result['reports']['detailed']) ?>" 
                                               target="_blank"
                                               class="px-6 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-medium transition flex items-center gap-2 whitespace-nowrap">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                                </svg>
                                                View Report
                                            </a>
                                            <a href="uploads/<?= htmlspecialchars($comparison_result['reports']['detailed']) ?>" 
                                               download
                                               class="px-6 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg font-medium transition flex items-center gap-2 whitespace-nowrap">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                                                </svg>
                                                Download
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (isset($comparison_result['reports']['json'])): ?>
                                <div class="result-card bg-white rounded-lg shadow-sm border-2 border-gray-200 hover:border-gray-400 p-6 transition">
                                    <div class="flex items-start justify-between">
                                        <div class="flex items-start gap-4 flex-1">
                                            <div class="bg-gray-100 p-3 rounded-lg">
                                                <svg class="w-8 h-8 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"></path>
                                                </svg>
                                            </div>
                                            <div class="flex-1">
                                                <h5 class="text-xl font-bold text-gray-800 mb-2">JSON Data Export</h5>
                                                <p class="text-gray-600 text-sm mb-3">Raw analysis data in JSON format for further processing or integration</p>
                                                <div class="flex flex-wrap gap-2">
                                                    <span class="inline-flex items-center gap-1 px-3 py-1 bg-gray-100 text-gray-700 rounded-full text-xs font-medium">
                                                        <span class="w-2 h-2 bg-gray-500 rounded-full"></span>
                                                        Machine Readable
                                                    </span>
                                                    <span class="inline-flex items-center gap-1 px-3 py-1 bg-gray-100 text-gray-700 rounded-full text-xs font-medium">
                                                        <span class="w-2 h-2 bg-gray-500 rounded-full"></span>
                                                        API Ready
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="flex flex-col gap-2">
                                            <a href="uploads/<?= htmlspecialchars($comparison_result['reports']['json']) ?>" 
                                               download
                                               class="px-6 py-2 bg-gray-600 hover:bg-gray-700 text-white rounded-lg font-medium transition flex items-center gap-2 whitespace-nowrap">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                                                </svg>
                                                Download JSON
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Console Output (Collapsible) -->
                        <?php if (!empty($comparison_result['output'])): ?>
                            <div class="mt-6">
                                <button onclick="toggleConsole()" class="w-full bg-gray-100 hover:bg-gray-200 rounded-lg p-4 transition flex items-center justify-between group">
                                    <div class="flex items-center gap-3">
                                        <svg class="w-5 h-5 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                        </svg>
                                        <span class="font-semibold text-gray-700">View Console Output</span>
                                    </div>
                                    <svg id="consoleChevron" class="w-5 h-5 text-gray-600 transform transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                    </svg>
                                </button>
                                <div id="consoleOutput" class="hidden mt-2 bg-gray-900 text-green-400 rounded-lg p-6 font-mono text-sm overflow-auto max-h-96">
                                    <pre class="whitespace-pre-wrap"><?= htmlspecialchars($comparison_result['output']) ?></pre>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Action Buttons -->
                        <div class="mt-6 flex gap-4 justify-center pt-4 border-t border-gray-200">
                            <button onclick="window.location.reload()" class="px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-medium transition flex items-center gap-2">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                                </svg>
                                New Analysis
                            </button>
                            <a href="teacher_welcome.php" class="px-6 py-3 bg-gray-600 hover:bg-gray-700 text-white rounded-lg font-medium transition flex items-center gap-2">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path>
                                </svg>
                                Back to Dashboard
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <script>
                function toggleConsole() {
                    const output = document.getElementById('consoleOutput');
                    const chevron = document.getElementById('consoleChevron');
                    
                    if (output.classList.contains('hidden')) {
                        output.classList.remove('hidden');
                        chevron.style.transform = 'rotate(180deg)';
                    } else {
                        output.classList.add('hidden');
                        chevron.style.transform = 'rotate(0deg)';
                    }
                }
            </script>
        <?php endif; ?>

    </div>

    <!-- JavaScript for form handling -->
    <script>
        // Show loading overlay when form is submitted
        document.getElementById('compareForm').addEventListener('submit', function() {
            document.getElementById('loadingOverlay').classList.add('active');
        });
        
        // Update resource selection counter
        document.getElementById('resourceSelect').addEventListener('change', function() {
            const selected = this.selectedOptions.length;
            const display = document.getElementById('selectedResources');
            if (selected > 0) {
                display.innerHTML = `<strong>${selected}</strong> resource document${selected > 1 ? 's' : ''} selected`;
                display.classList.add('text-purple-700', 'font-medium');
            } else {
                display.innerHTML = '';
            }
        });
    </script>

</body>
</html>