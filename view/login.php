<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>เข้าสู่ระบบ - STM Salary Slip</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://fastly.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" href="../assets/img/logo.png" type="image/x-icon">

    <style>
        :root {
            --primary-red: #c70000;
            --primary-red-dark: #a50000;
            --primary-red-light: #ff0000;
            --gradient-bg: linear-gradient(135deg, #ffffffff 0%, #bdbdbdff 100%);
            --card-shadow: 0 20px 40px rgba(0,0,0,0.1);
            --input-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }

        * {
            box-sizing: border-box;
        }

        body {
            background: #95d8e5;
            min-height: 100vh;
            font-family: 'Kanit', sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
            padding: 20px;
            position: relative;
            overflow-x: hidden;
        }

        /* Animated background particles */
        .bg-particles {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            overflow: hidden;
            z-index: 0;
        }

        .particle {
            position: absolute;
            background: rgba(255,255,255,0.1);
            border-radius: 50%;
            animation: float 15s infinite;
        }

        .particle:nth-child(1) { width: 80px; height: 80px; left: 10%; animation-delay: 0s; }
        .particle:nth-child(2) { width: 120px; height: 120px; left: 20%; animation-delay: 2s; }
        .particle:nth-child(3) { width: 60px; height: 60px; left: 60%; animation-delay: 4s; }
        .particle:nth-child(4) { width: 100px; height: 100px; left: 80%; animation-delay: 6s; }
        .particle:nth-child(5) { width: 40px; height: 40px; left: 40%; animation-delay: 8s; }

        @keyframes float {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            33% { transform: translateY(-30px) rotate(120deg); }
            66% { transform: translateY(30px) rotate(240deg); }
        }

        .login-container {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 450px;
        }

        .login-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 25px;
            box-shadow: var(--card-shadow);
            border: 1px solid rgba(255,255,255,0.2);
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .login-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 25px 50px rgba(0,0,0,0.15);
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary-red) 0%, var(--primary-red-dark) 100%);
            color: white;
            text-align: center;
            padding: 2rem;
            position: relative;
            overflow: hidden;
        }

        .card-header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255,255,255,0.1), transparent);
            animation: shine 3s infinite;
        }

        @keyframes shine {
            0% { transform: translateX(-100%) translateY(-100%) rotate(45deg); }
            100% { transform: translateX(100%) translateY(100%) rotate(45deg); }
        }

        .logo-container {
            position: relative;
            z-index: 2;
            margin-bottom: 1rem;
        }

        .logo-img {
            max-width: 300px;
            height: auto;
            display: block;
            margin: 0 auto;
            transition: transform 0.3s ease;
        }

        .logo-img:hover {
            transform: scale(1.1);
        }

        .card-title {
            font-size: 1.8rem;
            font-weight: 600;
            margin: 0;
            position: relative;
            z-index: 2;
        }

        .card-body {
            padding: 2.5rem 2rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
            position: relative;
        }

        .form-label {
            font-weight: 500;
            color: #555;
            margin-bottom: 0.5rem;
            font-size: 0.95rem;
        }

        .form-control {
            border: 2px solid #e1e5e9;
            border-radius: 12px;
            padding: 0.75rem 1rem;
            font-size: 1rem;
            transition: all 0.3s ease;
            box-shadow: var(--input-shadow);
        }

        .form-control:focus {
            border-color: var(--primary-red);
            box-shadow: 0 0 0 0.2rem rgba(199, 0, 0, 0.1);
            transform: translateY(-1px);
        }

        .input-group {
            position: relative;
        }

        .input-icon {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #999;
            cursor: pointer;
            z-index: 10;
            transition: color 0.3s ease;
        }

        .input-icon:hover {
            color: var(--primary-red);
        }

        .btn-login {
            background: linear-gradient(135deg, var(--primary-red-light) 0%, var(--primary-red) 100%);
            border: none;
            border-radius: 12px;
            padding: 1rem 2rem;
            font-size: 1.1rem;
            font-weight: 600;
            color: white;
            width: 100%;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .btn-login::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: left 0.5s ease;
        }

        .btn-login:hover::before {
            left: 100%;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(199, 0, 0, 0.3);
        }

        .btn-login:active {
            transform: translateY(0);
        }

        .loading {
            display: none;
        }

        .btn-login.loading {
            pointer-events: none;
        }

        .btn-login.loading .btn-text {
            opacity: 0;
        }

        .btn-login.loading .loading {
            display: inline-block;
        }

        .spinner {
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .remember-me {
            display: flex;
            align-items: center;
            margin: 1rem 0;
        }

        .form-check-input {
            margin-right: 0.5rem;
        }

        .form-check-label {
            color: #666;
            font-size: 0.9rem;
        }

        .footer {
            text-align: center;
            padding: 1rem;
            color: rgba(255,255,255,0.8);
            font-size: 0.85rem;
            position: absolute;
            bottom: 10px;
            left: 0;
            right: 0;
        }

        .footer a {
            color: rgba(255,255,255,0.9);
            text-decoration: none;
        }

        .footer a:hover {
            color: white;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            body {
                padding: 10px;
            }

            .login-card {
                border-radius: 20px;
            }

            .card-header {
                padding: 1.5rem;
            }

            .card-body {
                padding: 2rem 1.5rem;
            }

            .card-title {
                font-size: 1.5rem;
            }

            .logo-img {
                max-width: 60px;
            }
        }

        @media (max-width: 480px) {
            .card-body {
                padding: 1.5rem 1rem;
            }

            .card-header {
                padding: 1rem;
            }

            .btn-login {
                padding: 0.75rem 1.5rem;
                font-size: 1rem;
            }
        }

        /* Animation for form elements */
        .form-group {
            animation: slideInUp 0.6s ease;
            animation-fill-mode: both;
        }

        .form-group:nth-child(1) { animation-delay: 0.1s; }
        .form-group:nth-child(2) { animation-delay: 0.2s; }
        .form-group:nth-child(3) { animation-delay: 0.3s; }
        .btn-login { animation: slideInUp 0.6s ease 0.4s both; }

        @keyframes slideInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Card entrance animation */
        .login-card {
            animation: cardEntrance 0.8s ease;
        }

        @keyframes cardEntrance {
            from {
                opacity: 0;
                transform: scale(0.9) translateY(20px);
            }
            to {
                opacity: 1;
                transform: scale(1) translateY(0);
            }
        }


        /* ===== Snow Effect ===== */
        #snow-canvas {
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            pointer-events: none; /* ไม่บังการคลิก */
            z-index: 9999;
        }
    </style>
</head>
<body>
<canvas id="snow-canvas"></canvas>


    <!-- Animated Background Particles -->
    <div class="bg-particles">
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
        <div class="particle"></div>
    </div>

    <div class="login-container">
        <div class="login-card">
            <div class="card-header">
                <div class="logo-container">
                    <img src="../assets/img/logo.png" 
                        alt="STM Logo" 
                        class="logo-img"
                        onerror="console.log('Logo not found:', this.src); this.style.display='none';">
                </div>
                <h4 class="card-title">เข้าสู่ระบบ</h4>
            </div>
            
            <div class="card-body">
                <form id="login" method="post">
                    <div class="form-group">
                        <label for="signin-email" class="form-label">
                            <i class="fas fa-envelope me-2"></i>อีเมลล์
                        </label>
                        <div class="input-group">
                            <input type="email" 
                                   class="form-control" 
                                   id="signin-email" 
                                   name="signin-email" 
                                   required 
                                   placeholder="example@email.com">
                            <i class="fas fa-at input-icon"></i>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="signin-password" class="form-label">
                            <i class="fas fa-lock me-2"></i>รหัสผ่าน
                        </label>
                        <div class="input-group">
                            <input type="password" 
                                   class="form-control" 
                                   id="signin-password" 
                                   name="signin-password" 
                                   required 
                                   placeholder="••••••••">
                            <i class="fas fa-eye input-icon" id="toggle-password"></i>
                        </div>
                    </div>

                    <div class="remember-me">
                        <input type="checkbox" class="form-check-input" id="remember" name="remember">
                        <label class="form-check-label" for="remember">
                            จดจำการเข้าสู่ระบบ
                        </label>
                    </div>

                    <button type="submit" class="btn btn-login" name="login">
                        <span class="btn-text">
                            <i class="fas fa-sign-in-alt me-2"></i>เข้าสู่ระบบ
                        </span>
                        <span class="loading">
                            <div class="spinner"></div>
                        </span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Footer Section -->
    <div class="footer">
        Made by <a href="#">WE.DEV</a>
    </div>

    <script>
    $(document).ready(function() {
        // Password toggle functionality
        $('#toggle-password').click(function() {
            const passwordField = $('#signin-password');
            const icon = $(this);
            
            if (passwordField.attr('type') === 'password') {
                passwordField.attr('type', 'text');
                icon.removeClass('fa-eye').addClass('fa-eye-slash');
            } else {
                passwordField.attr('type', 'password');
                icon.removeClass('fa-eye-slash').addClass('fa-eye');
            }
        });

        // Enhanced form validation
        function validateForm() {
            let isValid = true;
            const email = $('#signin-email').val().trim();
            const password = $('#signin-password').val();

            // Email validation
            if (!email) {
                showFieldError('#signin-email', 'กรุณากรอกอีเมลล์');
                isValid = false;
            } else if (!isValidEmail(email)) {
                showFieldError('#signin-email', 'รูปแบบอีเมลล์ไม่ถูกต้อง');
                isValid = false;
            } else {
                clearFieldError('#signin-email');
            }

            // Password validation
            if (!password) {
                showFieldError('#signin-password', 'กรุณากรอกรหัสผ่าน');
                isValid = false;
            } else if (password.length < 6) {
                showFieldError('#signin-password', 'รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษร');
                isValid = false;
            } else {
                clearFieldError('#signin-password');
            }

            return isValid;
        }

        function isValidEmail(email) {
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return emailRegex.test(email);
        }

        function showFieldError(fieldId, message) {
            $(fieldId).addClass('is-invalid');
            if (!$(fieldId).siblings('.invalid-feedback').length) {
                $(fieldId).after(`<div class="invalid-feedback">${message}</div>`);
            }
        }

        function clearFieldError(fieldId) {
            $(fieldId).removeClass('is-invalid');
            $(fieldId).siblings('.invalid-feedback').remove();
        }

        // Real-time validation
        $('#signin-email, #signin-password').on('input', function() {
            clearFieldError('#' + this.id);
        });

        // Login form submit with enhanced UX
        $('#login').submit(function(e) {
            e.preventDefault();

            if (!validateForm()) {
                return;
            }

            const loginBtn = $('.btn-login');
            const user_email = $('#signin-email').val().trim();
            const user_pass = $('#signin-password').val();
            const remember = $('#remember').is(':checked');

            // Show loading state
            loginBtn.addClass('loading').prop('disabled', true);

            $.ajax({
                url: '../function/fx_login.php',
                type: 'post',
                contentType: 'application/json',
                data: JSON.stringify({
                    user_email: user_email,
                    user_pass: user_pass,
                    remember: remember,
                    login: 1
                }),
                dataType: 'json',
                timeout: 10000, // 10 second timeout
                success: function(response) {
                    console.log('Login response:', response);
                    
                    if (response.success) {
                        // Store JWT token in localStorage for API calls
                        if (response.token) {
                            localStorage.setItem('stm_auth_token', response.token);
                            localStorage.setItem('stm_user_data', JSON.stringify(response.user));
                            localStorage.setItem('stm_token_expires', response.expires_in);
                        }

                        Swal.fire({
                            position: 'center',
                            icon: 'success',
                            title: response.message || 'เข้าสู่ระบบสำเร็จ!',
                            text: `ยินดีต้อนรับ ${response.user.name}`,
                            showConfirmButton: false,
                            timer: 2000,
                            timerProgressBar: true,
                            backdrop: true,
                            customClass: {
                                popup: 'animated bounceIn'
                            }
                        }).then(() => {
                            if (response.redirect) {
                                window.location.href = response.redirect;
                            } else {
                                window.location.reload();
                            }
                        });
                    } else {
                        Swal.fire({
                            position: 'center',
                            icon: 'error',
                            title: 'เข้าสู่ระบบไม่สำเร็จ',
                            text: response.message || 'กรุณาตรวจสอบข้อมูลและลองอีกครั้ง',
                            showConfirmButton: true,
                            confirmButtonText: 'ตกลง',
                            confirmButtonColor: '#c70000',
                            customClass: {
                                popup: 'animated shake'
                            }
                        });
                        $('#signin-password').val('').focus();
                    }
                },
                error: function(xhr, status, error) {
                    console.error('AJAX Error:', {
                        status: status,
                        error: error,
                        responseText: xhr.responseText
                    });

                    let errorMessage = 'เกิดข้อผิดพลาดในการเชื่อมต่อกับเซิร์ฟเวอร์';
                    
                    if (status === 'timeout') {
                        errorMessage = 'การเชื่อมต่อใช้เวลานานเกินไป กรุณาลองอีกครั้ง';
                    } else if (xhr.status === 404) {
                        errorMessage = 'ไม่พบไฟล์ระบบ กรุณาติดต่อผู้ดูแลระบบ';
                    } else if (xhr.status === 500) {
                        errorMessage = 'เกิดข้อผิดพลาดภายในเซิร์ฟเวอร์';
                    }

                    Swal.fire({
                        position: 'center',
                        icon: 'error',
                        title: 'เกิดข้อผิดพลาด',
                        text: errorMessage,
                        showConfirmButton: true,
                        confirmButtonText: 'ตกลง',
                        confirmButtonColor: '#c70000'
                    });
                },
                complete: function() {
                    // Hide loading state
                    loginBtn.removeClass('loading').prop('disabled', false);
                }
            });
        });

        // Add some interactive effects
        $('.form-control').on('focus', function() {
            $(this).parent().addClass('focused');
        }).on('blur', function() {
            $(this).parent().removeClass('focused');
        });

        // Keyboard shortcuts
        $(document).keydown(function(e) {
            if (e.ctrlKey && e.keyCode === 13) { // Ctrl + Enter
                $('#login').submit();
            }
        });
    });
    </script>

<script>
/* ===== Snow Falling Effect ===== */
const canvas = document.getElementById('snow-canvas');
const ctx = canvas.getContext('2d');

let width, height;
let snowflakes = [];

function resizeCanvas() {
    width = canvas.width = window.innerWidth;
    height = canvas.height = window.innerHeight;
}
window.addEventListener('resize', resizeCanvas);
resizeCanvas();

function createSnowflakes(count = 80) {
    snowflakes = [];
    for (let i = 0; i < count; i++) {
        snowflakes.push({
            x: Math.random() * width,
            y: Math.random() * height,
            r: Math.random() * 3 + 1,
            d: Math.random() * 1 + 0.5,
            vx: Math.random() * 0.5 - 0.25
        });
    }
}

function drawSnow() {
    ctx.clearRect(0, 0, width, height);
    ctx.fillStyle = 'rgba(255,255,255,0.9)';
    ctx.beginPath();

    for (let f of snowflakes) {
        ctx.moveTo(f.x, f.y);
        ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
    }

    ctx.fill();
    updateSnow();
}

function updateSnow() {
    for (let f of snowflakes) {
        f.y += f.d;
        f.x += f.vx;

        if (f.y > height) {
            f.y = -5;
            f.x = Math.random() * width;
        }
        if (f.x > width) f.x = 0;
        if (f.x < 0) f.x = width;
    }
}

function animateSnow() {
    drawSnow();
    requestAnimationFrame(animateSnow);
}

// ===== Start =====
createSnowflakes(90);
animateSnow();
</script>

</body>
</html>