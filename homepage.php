<?php
session_start();
include 'db_connect.php';

if (isset($_POST['login'])) {
    $username = $_POST['username'];
    $password = $_POST['password'];
    
    $sql = "SELECT * FROM Teachers WHERE username = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        
        if (password_verify($password, $row['password'])) {
            $_SESSION['teacher_id'] = $row['teacher_id'];
            $_SESSION['name'] = $row['name'];
            $_SESSION['username'] = $row['username'];
            header("Location: teacher_welcome.php");
            exit();
        } else {
            $error_message = "Invalid password!";
        }
    } else {
        $error_message = "Username not found!";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Login - IntegrityCheck</title>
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
            .login-box {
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
        
        .toggle-password {
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .toggle-password:hover {
            color: #3b82f6;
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
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                    </div>
                    <h2 class="text-2xl sm:text-3xl lg:text-4xl font-bold text-white mb-3 sm:mb-4 main-heading">Want to find out plagiarism?</h2>
                    <p class="text-blue-100 text-base sm:text-lg">Our checker is here to help you maintain academic integrity with advanced detection technology.</p>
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
                                <h3 class="text-white font-semibold text-base sm:text-lg mb-1 feature-title">Comprehensive Database</h3>
                                <p class="text-blue-100 text-sm">Scan against billions of web pages and academic sources</p>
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
                                <h3 class="text-white font-semibold text-base sm:text-lg mb-1 feature-title">Instant Results</h3>
                                <p class="text-blue-100 text-sm">Get detailed similarity reports in seconds</p>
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
                                <h3 class="text-white font-semibold text-base sm:text-lg mb-1 feature-title">Detailed Analytics</h3>
                                <p class="text-blue-100 text-sm">Track and manage all your submissions in one place</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Side - Login Form -->
        <div class="w-full lg:w-1/2 bg-gray-50 p-6 sm:p-8 lg:p-12 flex items-center justify-center slide-right right-section">
            <div class="w-full max-w-md login-box">
                <div class="text-center mb-6 sm:mb-8">
                    <h2 class="text-2xl sm:text-3xl font-bold text-gray-800 mb-2">Welcome!</h2>
                    <p class="text-sm sm:text-base text-gray-600">Sign in to access your teacher dashboard</p>
                </div>

                <!-- Error Message -->
                <?php if (isset($error_message)): ?>
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg mb-6">
                    <div class="flex items-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <p class="text-sm"><?php echo htmlspecialchars($error_message); ?></p>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Login Form -->
                <form method="POST" class="space-y-5 sm:space-y-6">
                    <!-- Username Field -->
                    <div>
                        <label for="username" class="block text-sm font-medium text-gray-700 mb-2">Username</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path>
                                </svg>
                            </span>
                            <input 
                                type="text" 
                                id="username" 
                                name="username" 
                                required 
                                class="w-full pl-10 pr-4 py-2.5 sm:py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none transition text-sm sm:text-base" 
                                placeholder="Enter your username"
                                value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>"
                            >
                        </div>
                    </div>

                    <!-- Password Field -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label for="password" class="block text-sm font-medium text-gray-700">Password</label>
                            <a href="forgot_password.php" class="text-sm text-blue-600 hover:text-blue-700 font-medium transition">
                                Forgot Password?
                            </a>
                        </div>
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
                                class="w-full pl-10 pr-12 py-2.5 sm:py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent outline-none transition text-sm sm:text-base" 
                                placeholder="Enter your password"
                            >
                            <button 
                                type="button" 
                                onclick="togglePassword()" 
                                class="absolute inset-y-0 right-0 flex items-center pr-3 toggle-password">
                                <svg id="eyeIcon" class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <button 
                        type="submit" 
                        name="login" 
                        class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2.5 sm:py-3 rounded-lg transition duration-200 shadow-lg hover:shadow-xl text-sm sm:text-base">
                        Sign In
                    </button>
                </form>

                <!-- Divider -->
                <div class="mt-6 sm:mt-8 relative">
                    <div class="absolute inset-0 flex items-center">
                        <div class="w-full border-t border-gray-300"></div>
                    </div>
                    <div class="relative flex justify-center text-sm">
                        <span class="px-4 bg-gray-50 text-gray-500">Don't have an account?</span>
                    </div>
                </div>

                <!-- Register Link -->
                <div class="mt-5 sm:mt-6">
                    <a href="register.php" class="block w-full text-center px-4 py-2.5 sm:py-3 border-2 border-gray-300 rounded-lg font-medium text-gray-700 hover:bg-gray-100 hover:border-gray-400 transition text-sm sm:text-base">
                        Create New Account
                    </a>
                </div>

                <!-- Secure Login Badge -->
                <div class="mt-5 sm:mt-6 flex items-center justify-center gap-2 text-gray-500 text-xs sm:text-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path>
                    </svg>
                    <span>Secure Login</span>
                </div>
            </div>
        </div>
    </div>

    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const eyeIcon = document.getElementById('eyeIcon');
            
            if (passwordInput.type === 'password') {
                // Show password - change to eye-slash icon
                passwordInput.type = 'text';
                eyeIcon.innerHTML = `
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"></path>
                `;
            } else {
                // Hide password - change to regular eye icon
                passwordInput.type = 'password';
                eyeIcon.innerHTML = `
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                `;
            }
        }
    </script>
</body>
</html>