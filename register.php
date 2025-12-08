<?php
include 'db_connect.php';

$name = $username = $email = '';
$success_message = $error_message = '';

if (isset($_POST['register'])) {
    // Collect & sanitize form inputs
    $name = trim($_POST['name']);
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $email = trim($_POST['email']);
    $status = 'active'; // Default status

    // Validation (simple checks)
    if ($name == '' || $username == '' || $password == '' || $email == '') {
        $error_message = "All fields are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Please enter a valid email address.";
    } else {
        // Check if username or email already exists
        $stmt = $conn->prepare("SELECT 1 FROM Teachers WHERE username = ? OR email = ?");
        $stmt->bind_param("ss", $username, $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $error_message = "Username or email already exists.";
        } else {
            // Insert the new teacher into the database
            $stmt = $conn->prepare("INSERT INTO Teachers (name, username, password, email, status) VALUES (?, ?, ?, ?, ?)");
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt->bind_param("sssss", $name, $username, $hashed_password, $email, $status);
            if ($stmt->execute()) {
                // After successful registration, redirect to account creation confirmation
                $success_message = "Your account has been created successfully!";
                header("Location: account_created.php");
                exit();
            } else {
                $error_message = "Error creating account. Please try again.";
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
    <title>Create Account - IntegrityCheck</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes slideInLeft {
            from { opacity: 0; transform: translateX(-30px); }
            to { opacity: 1; transform: translateX(0); }
        }
        @keyframes slideInRight {
            from { opacity: 0; transform: translateX(30px); }
            to { opacity: 1; transform: translateX(0); }
        }
        .fade-in {
            animation: fadeIn 0.6s ease-out;
        }
        .slide-left {
            animation: slideInLeft 0.8s ease-out;
        }
        .slide-right {
            animation: slideInRight 0.8s ease-out;
        }
        body {
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .feature-item {
            transition: all 0.3s ease;
        }
        .feature-item:hover {
            transform: translateX(10px);
            background-color: rgba(255, 255, 255, 0.1);
        }
        
        /* Responsive adjustments */
        @media (max-width: 1024px) {
            .main-container {
                flex-direction: column;
                overflow-y: auto;
            }
            .left-section {
                width: 100% !important;
                min-height: auto;
                padding: 2rem 1.5rem;
            }
            .right-section {
                width: 100% !important;
                min-height: auto;
                padding: 2rem 1.5rem;
            }
            .feature-box {
                max-width: 100%;
            }
            .register-box {
                max-width: 100%;
            }
        }
        
        @media (max-width: 640px) {
            .header-content {
                padding: 0.75rem 1rem;
            }
            .header-title {
                font-size: 1.125rem;
            }
            .main-heading {
                font-size: 1.875rem;
            }
            .feature-item {
                padding: 1rem;
            }
            .feature-title {
                font-size: 1rem;
            }
        }
    </style>
</head>
<body class="min-h-screen">
    <!-- Header -->
    <header class="bg-gray-800 border-b border-gray-700 shadow-lg">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 py-3 header-content">
            <div class="flex items-center gap-3">
                <div class="bg-blue-500 p-2 rounded-lg flex-shrink-0">
                    <svg class="w-5 h-5 sm:w-6 sm:h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div>
                    <h1 class="text-lg sm:text-xl font-bold text-white header-title">IntegrityCheck</h1>
                    <p class="text-xs text-gray-400">Advanced Plagiarism Detection</p>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content - Split Screen -->
    <div class="flex main-container" style="min-height: calc(100vh - 64px);">
        <!-- Left Side - Features Section -->
        <div class="w-full lg:w-1/2 bg-gradient-to-br from-blue-600 to-blue-800 p-6 sm:p-8 lg:p-12 flex flex-col justify-center slide-left left-section">
            <div class="max-w-xl mx-auto w-full feature-box">
                <div class="mb-6 sm:mb-8">
                    <div class="bg-blue-500 w-12 h-12 sm:w-16 sm:h-16 rounded-2xl flex items-center justify-center mb-4 sm:mb-6">
                        <svg class="w-8 h-8 sm:w-10 sm:h-10 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path>
                        </svg>
                    </div>
                    <h2 class="text-2xl sm:text-3xl lg:text-4xl font-bold text-white mb-3 sm:mb-4 main-heading">Join IntegrityCheck</h2>
                    <p class="text-blue-100 text-base sm:text-lg">Create your account and start maintaining academic integrity with our advanced plagiarism detection tools.</p>
                </div>

                <!-- Features List -->
                <div class="space-y-3 sm:space-y-4">
                    <div class="feature-item bg-blue-700 bg-opacity-50 rounded-xl p-4 sm:p-5 backdrop-blur-sm">
                        <div class="flex items-start gap-3 sm:gap-4">
                            <div class="bg-blue-500 rounded-lg p-2 mt-1 flex-shrink-0">
                                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-white font-semibold text-base sm:text-lg mb-1 feature-title">Free to Use</h3>
                                <p class="text-blue-100 text-sm">No hidden fees or subscriptions required</p>
                            </div>
                        </div>
                    </div>

                    <div class="feature-item bg-blue-700 bg-opacity-50 rounded-xl p-4 sm:p-5 backdrop-blur-sm">
                        <div class="flex items-start gap-3 sm:gap-4">
                            <div class="bg-blue-500 rounded-lg p-2 mt-1 flex-shrink-0">
                                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-white font-semibold text-base sm:text-lg mb-1 feature-title">Unlimited Uploads</h3>
                                <p class="text-blue-100 text-sm">Upload and compare as many documents as you need</p>
                            </div>
                        </div>
                    </div>

                    <div class="feature-item bg-blue-700 bg-opacity-50 rounded-xl p-4 sm:p-5 backdrop-blur-sm">
                        <div class="flex items-start gap-3 sm:gap-4">
                            <div class="bg-blue-500 rounded-lg p-2 mt-1 flex-shrink-0">
                                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-white font-semibold text-base sm:text-lg mb-1 feature-title">Secure & Private</h3>
                                <p class="text-blue-100 text-sm">Your documents are encrypted and kept confidential</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Side - Registration Form -->
        <div class="w-full lg:w-1/2 bg-gray-50 p-6 sm:p-8 lg:p-12 flex items-center justify-center slide-right right-section overflow-y-auto">
            <div class="w-full max-w-md register-box">
                <div class="text-center mb-6 sm:mb-8">
                    <h2 class="text-2xl sm:text-3xl font-bold text-gray-800 mb-2">Create Your Account</h2>
                    <p class="text-sm sm:text-base text-gray-600">Join us and start checking for plagiarism</p>
                </div>

                <!-- Error Message -->
                <?php if (!empty($error_message)): ?>
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg mb-6">
                    <div class="flex items-center gap-2">
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <p class="text-sm font-medium"><?php echo htmlspecialchars($error_message); ?></p>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Success Message -->
                <?php if (!empty($success_message)): ?>
                <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-lg mb-6">
                    <div class="flex items-center gap-2">
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <p class="text-sm font-medium"><?php echo htmlspecialchars($success_message); ?></p>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Registration Form -->
                <form method="POST" class="space-y-4 sm:space-y-5">
                    <!-- Full Name Field -->
                    <div>
                        <label for="name" class="block text-sm font-medium text-gray-700 mb-2">Full Name</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                </svg>
                            </span>
                            <input 
                                type="text" 
                                id="name" 
                                name="name" 
                                required 
                                class="w-full pl-10 pr-4 py-2.5 sm:py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none transition text-sm sm:text-base" 
                                placeholder="Enter your full name"
                                value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>"
                            >
                        </div>
                    </div>

                    <!-- Username Field -->
                    <div>
                        <label for="username" class="block text-sm font-medium text-gray-700 mb-2">Username</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"></path>
                                </svg>
                            </span>
                            <input 
                                type="text" 
                                id="username" 
                                name="username" 
                                required 
                                class="w-full pl-10 pr-4 py-2.5 sm:py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none transition text-sm sm:text-base" 
                                placeholder="Choose a username"
                                value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>"
                            >
                        </div>
                    </div>

                    <!-- Email Field -->
                    <div>
                        <label for="email" class="block text-sm font-medium text-gray-700 mb-2">Email Address</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                </svg>
                            </span>
                            <input 
                                type="email" 
                                id="email" 
                                name="email" 
                                required 
                                class="w-full pl-10 pr-4 py-2.5 sm:py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none transition text-sm sm:text-base" 
                                placeholder="Enter your email"
                                value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>"
                            >
                        </div>
                    </div>

                    <!-- Password Field -->
                    <div>
                        <label for="password" class="block text-sm font-medium text-gray-700 mb-2">Password</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                                </svg>
                            </span>
                            <input 
                                type="password" 
                                id="password" 
                                name="password" 
                                required 
                                class="w-full pl-10 pr-4 py-2.5 sm:py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none transition text-sm sm:text-base" 
                                placeholder="Create a secure password"
                            >
                        </div>
                        <p class="mt-2 text-xs text-gray-500">Use 8 or more characters with a mix of letters, numbers & symbols</p>
                    </div>

                    <!-- Submit Button -->
                    <button 
                        type="submit" 
                        name="register" 
                        class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2.5 sm:py-3 rounded-lg transition duration-200 shadow-lg hover:shadow-xl flex items-center justify-center gap-2 text-sm sm:text-base">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"></path>
                        </svg>
                        Create Account
                    </button>
                </form>

                <!-- Terms Notice -->
                <p class="mt-5 sm:mt-6 text-center text-xs text-gray-500">
                    By creating an account, you agree to our 
                    <a href="#" class="text-blue-600 hover:text-blue-700">Terms of Service</a> and 
                    <a href="#" class="text-blue-600 hover:text-blue-700">Privacy Policy</a>
                </p>
            </div>
        </div>
    </div>
</body>
</html>