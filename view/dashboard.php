<?php
require_once('../config/auth_middleware.php');
requireLogin(999); // Admin only

$current_user = getCurrentUser();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - STM Salary Slip</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" href="../assets/img/logo.png" type="image/x-icon">
    
    <style>
        :root {
            --primary-red: #c70000;
            --primary-red-dark: #a50000;
            --sidebar-bg: #2c3e50;
            --sidebar-hover: #34495e;
        }

        body {
            font-family: 'Kanit', sans-serif;
            background-color: #f8f9fa;
        }

        .sidebar {
            min-height: 100vh;
            background: linear-gradient(180deg, var(--sidebar-bg) 0%, #34495e 100%);
            position: fixed;
            top: 0;
            left: 0;
            width: 250px;
            z-index: 1000;
            transition: all 0.3s ease;
        }

        .sidebar.collapsed {
            width: 80px;
        }

        .sidebar-header {
            padding: 1rem;
            background: rgba(0,0,0,0.1);
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .sidebar-brand {
            color: white;
            text-decoration: none;
            font-weight: 600;
            font-size: 1.2rem;
        }

        .sidebar-nav {
            padding: 1rem 0;
        }

        .nav-item {
            margin-bottom: 0.5rem;
        }

        .nav-link {
            color: rgba(255,255,255,0.8);
            padding: 0.75rem 1rem;
            border-radius: 0;
            transition: all 0.3s ease;
            border-left: 3px solid transparent;
        }

        .nav-link:hover,
        .nav-link.active {
            color: white;
            background: var(--sidebar-hover);
            border-left-color: var(--primary-red);
        }

        .nav-link i {
            width: 20px;
            margin-right: 10px;
        }

        .main-content {
            margin-left: 250px;
            transition: margin-left 0.3s ease;
        }

        .main-content.expanded {
            margin-left: 80px;
        }

        .top-navbar {
            background: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            padding: 1rem 2rem;
            margin-bottom: 2rem;
        }

        .toggle-sidebar {
            background: none;
            border: none;
            color: #666;
            font-size: 1.2rem;
            cursor: pointer;
        }

        .card {
            border: none;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            border-radius: 12px;
            transition: transform 0.3s ease;
        }

        .card:hover {
            transform: translateY(-2px);
        }

        .stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .stats-card.red {
            background: linear-gradient(135deg, var(--primary-red) 0%, var(--primary-red-dark) 100%);
        }

        .stats-card.green {
            background: linear-gradient(135deg, #56ab2f 0%, #a8e6cf 100%);
        }

        .stats-card.orange {
            background: linear-gradient(135deg, #ff7b7b 0%, #ff9a8b 100%);
        }

        .chart-container {
            position: relative;
            height: 300px;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <nav class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <a href="#" class="sidebar-brand">
                <i class="fas fa-chart-line me-2"></i>
                <span class="brand-text">STM Admin</span>
            </a>
        </div>
        
        <div class="sidebar-nav">
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a href="#" class="nav-link active">
                        <i class="fas fa-tachometer-alt"></i>
                        <span class="nav-text">Dashboard</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="fas fa-users"></i>
                        <span class="nav-text">จัดการผู้ใช้</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span class="nav-text">ใบเงินเดือน</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="fas fa-building"></i>
                        <span class="nav-text">แผนก</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="fas fa-chart-bar"></i>
                        <span class="nav-text">รายงาน</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="fas fa-history"></i>
                        <span class="nav-text">ประวัติการใช้งาน</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="#" class="nav-link">
                        <i class="fas fa-cog"></i>
                        <span class="nav-text">ตั้งค่า</span>
                    </a>
                </li>
            </ul>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="main-content" id="main-content">
        <!-- Top Navbar -->
        <div class="top-navbar d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center">
                <button class="toggle-sidebar me-3" id="toggle-sidebar">
                    <i class="fas fa-bars"></i>
                </button>
                <h4 class="mb-0">Dashboard</h4>
            </div>
            
            <div class="dropdown">
                <button class="btn btn-link dropdown-toggle" type="button" data-bs-toggle="dropdown">
                    <i class="fas fa-user-circle me-2"></i>
                    <?php echo htmlspecialchars($current_user['firstname'] . ' ' . $current_user['lastname']); ?>
                </button>
                <ul class="dropdown-menu">
                    <li><a class="dropdown-item" href="#"><i class="fas fa-user me-2"></i>โปรไฟล์</a></li>
                    <li><a class="dropdown-item" href="#"><i class="fas fa-cog me-2"></i>ตั้งค่า</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="#" onclick="logout()"><i class="fas fa-sign-out-alt me-2"></i>ออกจากระบบ</a></li>
                </ul>
            </div>
        </div>

        <!-- Content -->
        <div class="container-fluid">
            <!-- Stats Cards -->
            <div class="row mb-4">
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="card stats-card">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-1">ผู้ใช้ทั้งหมด</h6>
                                    <h2 class="mb-0" id="total-users">-</h2>
                                </div>
                                <i class="fas fa-users fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="card stats-card red">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-1">ผู้ใช้ออนไลน์</h6>
                                    <h2 class="mb-0" id="online-users">-</h2>
                                </div>
                                <i class="fas fa-circle fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="card stats-card green">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-1">ใบเงินเดือนเดือนนี้</h6>
                                    <h2 class="mb-0" id="monthly-slips">-</h2>
                                </div>
                                <i class="fas fa-file-invoice-dollar fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="col-lg-3 col-md-6 mb-3">
                    <div class="card stats-card orange">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-1">การเข้าถึงวันนี้</h6>
                                    <h2 class="mb-0" id="daily-access">-</h2>
                                </div>
                                <i class="fas fa-eye fa-2x opacity-75"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Charts and Tables Row -->
            <div class="row">
                <!-- Login Activity Chart -->
                <div class="col-lg-8 mb-4">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">การเข้าใช้งานรายวัน (7 วันที่ผ่านมา)</h5>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="loginChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Recent Activities -->
                <div class="col-lg-4 mb-4">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">กิจกรรมล่าสุด</h5>
                        </div>
                        <div class="card-body p-0">
                            <div class="list-group list-group-flush" id="recent-activities">
                                <!-- Activities will be loaded here -->
                                <div class="text-center p-3">
                                    <div class="spinner-border spinner-border-sm" role="status"></div>
                                    <div class="mt-2">กำลังโหลด...</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Active Sessions Table -->
            <div class="row">
                <div class="col-12 mb-4">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">ผู้ใช้งานออนไลน์</h5>
                            <button class="btn btn-sm btn-outline-primary" onclick="refreshActiveSessions()">
                                <i class="fas fa-sync-alt"></i> รีเฟรช
                            </button>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover" id="active-sessions-table">
                                    <thead>
                                        <tr>
                                            <th>ผู้ใช้</th>
                                            <th>แผนก</th>
                                            <th>IP Address</th>
                                            <th>Browser</th>
                                            <th>เข้าสู่ระบบเมื่อ</th>
                                            <th>กิจกรรมล่าสุด</th>
                                            <th>สถานะ</th>
                                            <th>จัดการ</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <!-- Data will be loaded here -->
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- System Stats -->
            <div class="row">
                <div class="col-lg-6 mb-4">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">สถิติการใช้งานตามแผนก</h5>
                        </div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="departmentChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6 mb-4">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">ข้อมูลระบบ</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-6">
                                    <div class="border-end">
                                        <h6 class="text-muted">ข้อมูลฐานข้อมูล</h6>
                                        <p class="mb-1">ตาราง Users: <span class="fw-bold" id="db-users">-</span></p>
                                        <p class="mb-1">บันทึก Logs: <span class="fw-bold" id="db-logs">-</span></p>
                                        <p class="mb-1">Active Sessions: <span class="fw-bold" id="db-sessions">-</span></p>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <h6 class="text-muted">ประสิทธิภาพ</h6>
                                    <p class="mb-1">เวลาตอบสนองเฉลี่ย: <span class="fw-bold" id="avg-response">-</span></p>
                                    <p class="mb-1">การใช้งานหน่วยความจำ: <span class="fw-bold" id="memory-usage">-</span></p>
                                    <p class="mb-1">สถานะเซิร์ฟเวอร์: <span class="badge bg-success" id="server-status">ปกติ</span></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="../js/jwt_manager.js"></script>

    <script>
    $(document).ready(function() {
        // Sidebar toggle
        $('#toggle-sidebar').click(function() {
            $('#sidebar').toggleClass('collapsed');
            $('#main-content').toggleClass('expanded');
        });

        // Initialize dashboard
        loadDashboardData();
        initializeCharts();
        
        // Auto refresh every 30 seconds
        setInterval(function() {
            loadDashboardData();
            refreshActiveSessions();
        }, 30000);
    });

    // Load dashboard statistics with JWT
    async function loadDashboardData() {
        try {
            const response = await jwtManager.apiCall('../api/dashboard_stats.php', {
                method: 'GET'
            });
            
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            
            const data = await response.json();
            
            if (data.success) {
                $('#total-users').text(data.stats.total_users || 0);
                $('#online-users').text(data.stats.online_users || 0);
                $('#monthly-slips').text(data.stats.monthly_slips || 0);
                $('#daily-access').text(data.stats.daily_access || 0);
                
                $('#db-users').text(data.system.db_users || 0);
                $('#db-logs').text(data.system.db_logs || 0);
                $('#db-sessions').text(data.system.db_sessions || 0);
                
                $('#avg-response').text((data.system.avg_response || 0) + ' ms');
                $('#memory-usage').text((data.system.memory_usage || 0) + ' MB');
                
                updateLoginChart(data.chart_data.login_activity);
                updateDepartmentChart(data.chart_data.department_stats);
                loadRecentActivities(data.recent_activities);
            } else {
                console.error('Dashboard data load failed:', data.message);
            }
        } catch (error) {
            console.error('Failed to load dashboard data:', error);
        }
    }

    // Initialize charts
    function initializeCharts() {
        // Login Activity Chart
        const loginCtx = document.getElementById('loginChart').getContext('2d');
        window.loginChart = new Chart(loginCtx, {
            type: 'line',
            data: {
                labels: [],
                datasets: [{
                    label: 'การเข้าสู่ระบบ',
                    data: [],
                    borderColor: '#c70000',
                    backgroundColor: 'rgba(199, 0, 0, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });

        // Department Chart
        const deptCtx = document.getElementById('departmentChart').getContext('2d');
        window.departmentChart = new Chart(deptCtx, {
            type: 'doughnut',
            data: {
                labels: [],
                datasets: [{
                    data: [],
                    backgroundColor: [
                        '#c70000',
                        '#667eea',
                        '#56ab2f',
                        '#ff7b7b',
                        '#764ba2'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
    }

    // Update login chart
    function updateLoginChart(data) {
        if (window.loginChart && data) {
            window.loginChart.data.labels = data.labels || [];
            window.loginChart.data.datasets[0].data = data.values || [];
            window.loginChart.update();
        }
    }

    // Update department chart
    function updateDepartmentChart(data) {
        if (window.departmentChart && data) {
            window.departmentChart.data.labels = data.labels || [];
            window.departmentChart.data.datasets[0].data = data.values || [];
            window.departmentChart.update();
        }
    }

    // Load recent activities
    function loadRecentActivities(activities) {
        const container = $('#recent-activities');
        container.empty();
        
        if (activities && activities.length > 0) {
            activities.forEach(function(activity) {
                const icon = getActivityIcon(activity.log_type);
                const timeAgo = formatTimeAgo(activity.created_at);
                
                container.append(`
                    <div class="list-group-item border-0">
                        <div class="d-flex align-items-center">
                            <div class="me-3">
                                <i class="${icon} text-muted"></i>
                            </div>
                            <div class="flex-grow-1">
                                <div class="fw-semibold">${activity.user_name || 'ไม่ระบุ'}</div>
                                <div class="small text-muted">${activity.log_description}</div>
                                <div class="small text-muted">${timeAgo}</div>
                            </div>
                        </div>
                    </div>
                `);
            });
        } else {
            container.append('<div class="text-center p-3 text-muted">ไม่มีกิจกรรมล่าสุด</div>');
        }
    }

    // Get activity icon
    function getActivityIcon(logType) {
        const icons = {
            'login': 'fas fa-sign-in-alt text-success',
            'logout': 'fas fa-sign-out-alt text-warning',
            'view': 'fas fa-eye text-info',
            'create': 'fas fa-plus text-success',
            'update': 'fas fa-edit text-primary',
            'delete': 'fas fa-trash text-danger',
            'error': 'fas fa-exclamation-triangle text-danger'
        };
        return icons[logType] || 'fas fa-circle text-muted';
    }

    // Format time ago
    function formatTimeAgo(datetime) {
        const now = new Date();
        const past = new Date(datetime);
        const diffMs = now - past;
        const diffMins = Math.floor(diffMs / 60000);
        const diffHours = Math.floor(diffMins / 60);
        const diffDays = Math.floor(diffHours / 24);
        
        if (diffMins < 1) return 'เมื่อสักครู่';
        if (diffMins < 60) return `${diffMins} นาทีที่แล้ว`;
        if (diffHours < 24) return `${diffHours} ชั่วโมงที่แล้ว`;
        return `${diffDays} วันที่แล้ว`;
    }

    // Refresh active sessions with JWT
    async function refreshActiveSessions() {
        try {
            const response = await jwtManager.apiCall('../api/active_sessions.php', {
                method: 'GET'
            });
            
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            
            const data = await response.json();
            
            if (data.success) {
                updateActiveSessionsTable(data.sessions);
            } else {
                console.error('Failed to load active sessions:', data.message);
            }
        } catch (error) {
            console.error('Failed to load active sessions:', error);
        }
    }

    // Update active sessions table
    function updateActiveSessionsTable(sessions) {
        const tbody = $('#active-sessions-table tbody');
        tbody.empty();
        
        if (sessions && sessions.length > 0) {
            sessions.forEach(function(session) {
                const loginTime = new Date(session.login_time).toLocaleString('th-TH');
                const lastActivity = formatTimeAgo(session.last_activity);
                const isCurrentSession = session.is_current == 1;
                
                tbody.append(`
                    <tr ${isCurrentSession ? 'class="table-warning"' : ''}>
                        <td>
                            <div class="fw-semibold">${session.user_firstname} ${session.user_lastname}</div>
                            <div class="small text-muted">${session.user_email}</div>
                        </td>
                        <td>${session.user_department || '-'}</td>
                        <td><code>${session.ip_address}</code></td>
                        <td>
                            <i class="fab fa-${session.browser_name.toLowerCase()}"></i>
                            ${session.browser_name} / ${session.os_name}
                        </td>
                        <td>${loginTime}</td>
                        <td>${lastActivity}</td>
                        <td>
                            ${isCurrentSession ? 
                                '<span class="badge bg-warning">Session ปัจจุบัน</span>' : 
                                '<span class="badge bg-success">ออนไลน์</span>'
                            }
                        </td>
                        <td>
                            ${!isCurrentSession ? 
                                `<button class="btn btn-sm btn-outline-danger" onclick="terminateSession('${session.session_id}')">
                                    <i class="fas fa-sign-out-alt"></i> ตัดการเชื่อมต่อ
                                </button>` : 
                                '<span class="text-muted">-</span>'
                            }
                        </td>
                    </tr>
                `);
            });
        } else {
            tbody.append('<tr><td colspan="8" class="text-center">ไม่มีผู้ใช้ออนไลน์</td></tr>');
        }
    }

    // Terminate user session with JWT
    async function terminateSession(sessionId) {
        const result = await Swal.fire({
            title: 'ยืนยันการตัดการเชื่อมต่อ',
            text: 'คุณต้องการตัดการเชื่อมต่อของผู้ใช้นี้หรือไม่?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#c70000',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'ยืนยัน',
            cancelButtonText: 'ยกเลิก'
        });
        
        if (result.isConfirmed) {
            try {
                const response = await jwtManager.apiCall('../api/terminate_session.php', {
                    method: 'POST',
                    body: JSON.stringify({
                        session_id: sessionId
                    })
                });
                
                const data = await response.json();
                
                if (data.success) {
                    Swal.fire('สำเร็จ!', 'ตัดการเชื่อมต่อเรียบร้อยแล้ว', 'success');
                    refreshActiveSessions();
                } else {
                    Swal.fire('ผิดพลาด!', data.message, 'error');
                }
            } catch (error) {
                console.error('Terminate session error:', error);
                Swal.fire('ผิดพลาด!', 'เกิดข้อผิดพลาดในการตัดการเชื่อมต่อ', 'error');
            }
        }
    }

    // Logout function with JWT
    function logout() {
        Swal.fire({
            title: 'ออกจากระบบ',
            text: 'คุณต้องการออกจากระบบหรือไม่?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#c70000',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'ออกจากระบบ',
            cancelButtonText: 'ยกเลิก'
        }).then((result) => {
            if (result.isConfirmed) {
                // ลบ JWT token
                jwtManager.clearToken();
                window.location.href = '../function/logout.php';
            }
        });
    }
    </script>
</body>
</html>        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });

        // Department Chart
        const deptCtx = document.getElementById('departmentChart').getContext('2d');
        window.departmentChart = new Chart(deptCtx, {
            type: 'doughnut',
            data: {
                labels: [],
                datasets: [{
                    data: [],
                    backgroundColor: [
                        '#c70000',
                        '#667eea',
                        '#56ab2f',
                        '#ff7b7b',
                        '#764ba2'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
    }

    // Update login chart
    function updateLoginChart(data) {
        if (window.loginChart && data) {
            window.loginChart.data.labels = data.labels || [];
            window.loginChart.data.datasets[0].data = data.values || [];
            window.loginChart.update();
        }
    }

    // Update department chart
    function updateDepartmentChart(data) {
        if (window.departmentChart && data) {
            window.departmentChart.data.labels = data.labels || [];
            window.departmentChart.data.datasets[0].data = data.values || [];
            window.departmentChart.update();
        }
    }

    // Load recent activities
    function loadRecentActivities(activities) {
        const container = $('#recent-activities');
        container.empty();
        
        if (activities && activities.length > 0) {
            activities.forEach(function(activity) {
                const icon = getActivityIcon(activity.log_type);
                const timeAgo = formatTimeAgo(activity.created_at);
                
                container.append(`
                    <div class="list-group-item border-0">
                        <div class="d-flex align-items-center">
                            <div class="me-3">
                                <i class="${icon} text-muted"></i>
                            </div>
                            <div class="flex-grow-1">
                                <div class="fw-semibold">${activity.user_name || 'ไม่ระบุ'}</div>
                                <div class="small text-muted">${activity.log_description}</div>
                                <div class="small text-muted">${timeAgo}</div>
                            </div>
                        </div>
                    </div>
                `);
            });
        } else {
            container.append('<div class="text-center p-3 text-muted">ไม่มีกิจกรรมล่าสุด</div>');
        }
    }

    // Get activity icon
    function getActivityIcon(logType) {
        const icons = {
            'login': 'fas fa-sign-in-alt text-success',
            'logout': 'fas fa-sign-out-alt text-warning',
            'view': 'fas fa-eye text-info',
            'create': 'fas fa-plus text-success',
            'update': 'fas fa-edit text-primary',
            'delete': 'fas fa-trash text-danger',
            'error': 'fas fa-exclamation-triangle text-danger'
        };
        return icons[logType] || 'fas fa-circle text-muted';
    }

    // Format time ago
    function formatTimeAgo(datetime) {
        const now = new Date();
        const past = new Date(datetime);
        const diffMs = now - past;
        const diffMins = Math.floor(diffMs / 60000);
        const diffHours = Math.floor(diffMins / 60);
        const diffDays = Math.floor(diffHours / 24);
        
        if (diffMins < 1) return 'เมื่อสักครู่';
        if (diffMins < 60) return `${diffMins} นาทีที่แล้ว`;
        if (diffHours < 24) return `${diffHours} ชั่วโมงที่แล้ว`;
        return `${diffDays} วันที่แล้ว`;
    }

    // Refresh active sessions
    function refreshActiveSessions() {
        $.ajax({
            url: '../api/active_sessions.php',
            type: 'GET',
            dataType: 'json',
            success: function(data) {
                if (data.success) {
                    updateActiveSessionsTable(data.sessions);
                }
            },
            error: function() {
                console.error('Failed to load active sessions');
            }
        });
    }

    // Update active sessions table
    function updateActiveSessionsTable(sessions) {
        const tbody = $('#active-sessions-table tbody');
        tbody.empty();
        
        if (sessions && sessions.length > 0) {
            sessions.forEach(function(session) {
                const loginTime = new Date(session.login_time).toLocaleString('th-TH');
                const lastActivity = formatTimeAgo(session.last_activity);
                const isCurrentSession = session.is_current == 1;
                
                tbody.append(`
                    <tr ${isCurrentSession ? 'class="table-warning"' : ''}>
                        <td>
                            <div class="fw-semibold">${session.user_firstname} ${session.user_lastname}</div>
                            <div class="small text-muted">${session.user_email}</div>
                        </td>
                        <td>${session.user_department || '-'}</td>
                        <td><code>${session.ip_address}</code></td>
                        <td>
                            <i class="fab fa-${session.browser_name.toLowerCase()}"></i>
                            ${session.browser_name} / ${session.os_name}
                        </td>
                        <td>${loginTime}</td>
                        <td>${lastActivity}</td>
                        <td>
                            ${isCurrentSession ? 
                                '<span class="badge bg-warning">Session ปัจจุบัน</span>' : 
                                '<span class="badge bg-success">ออนไลน์</span>'
                            }
                        </td>
                        <td>
                            ${!isCurrentSession ? 
                                `<button class="btn btn-sm btn-outline-danger" onclick="terminateSession('${session.session_id}')">
                                    <i class="fas fa-sign-out-alt"></i> ตัดการเชื่อมต่อ
                                </button>` : 
                                '<span class="text-muted">-</span>'
                            }
                        </td>
                    </tr>
                `);
            });
        } else {
            tbody.append('<tr><td colspan="8" class="text-center">ไม่มีผู้ใช้ออนไลน์</td></tr>');
        }
    }

    // Terminate user session
    function terminateSession(sessionId) {
        Swal.fire({
            title: 'ยืนยันการตัดการเชื่อมต่อ',
            text: 'คุณต้องการตัดการเชื่อมต่อของผู้ใช้นี้หรือไม่?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#c70000',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'ยืนยัน',
            cancelButtonText: 'ยกเลิก'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: '../api/terminate_session.php',
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        session_id: sessionId
                    },
                    success: function(response) {
                        if (response.success) {
                            Swal.fire('สำเร็จ!', 'ตัดการเชื่อมต่อเรียบร้อยแล้ว', 'success');
                            refreshActiveSessions();
                        } else {
                            Swal.fire('ผิดพลาด!', response.message, 'error');
                        }
                    },
                    error: function() {
                        Swal.fire('ผิดพลาด!', 'เกิดข้อผิดพลาดในการตัดการเชื่อมต่อ', 'error');
                    }
                });
            }
        });
    }

    // Logout function
    function logout() {
        Swal.fire({
            title: 'ออกจากระบบ',
            text: 'คุณต้องการออกจากระบบหรือไม่?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#c70000',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'ออกจากระบบ',
            cancelButtonText: 'ยกเลิก'
        }).then((result) => {
            if (result.isConfirmed) {
                window.location.href = '../function/logout.php';
            }
        });
    }
    </script>
</body>
</html>